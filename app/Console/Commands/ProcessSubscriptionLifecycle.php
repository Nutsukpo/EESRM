<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\Subscription;
use App\Models\SubscriptionEvent;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionInvoiceItem;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ProcessSubscriptionLifecycle extends Command
{
    protected $signature = 'subscriptions:process-lifecycle';

    protected $description = 'Process subscription expiry, grace periods and scheduled cancellations';

    public function handle(): int
    {
        $now = now();
        $processed = [
            'grace_period_started' => 0,
            'expired' => 0,
            'cancelled' => 0,
            'renewal_invoices_created' => 0,
        ];


        // Generate renewal invoices seven days before the paid period ends.
        // The invoice notes marker makes this operation idempotent.
        Subscription::query()
            ->where('status', 'active')
            ->where('cancel_at_period_end', false)
            ->whereNotNull('current_period_end')
            ->where('current_period_end', '>', $now)
            ->where('current_period_end', '<=', $now->copy()->addDays(7))
            ->orderBy('id')
            ->chunkById(100, function ($subscriptions) use (&$processed, $now) {
                foreach ($subscriptions as $subscription) {
                    $created = DB::transaction(function () use ($subscription, $now) {
                        $locked = Subscription::query()
                            ->whereKey($subscription->id)
                            ->lockForUpdate()
                            ->first();

                        if (
                            ! $locked
                            || $locked->status !== 'active'
                            || $locked->cancel_at_period_end
                            || ! $locked->current_period_end
                            || $locked->current_period_end->lte($now)
                            || $locked->current_period_end->gt($now->copy()->addDays(7))
                            || ! in_array($locked->billing_interval, ['monthly', 'annual', 'yearly'], true)
                            || (float) $locked->amount <= 0
                            || ! $locked->currency
                        ) {
                            return false;
                        }

                        $periodEnd = $locked->current_period_end->toDateTimeString();
                        $marker = 'RENEWAL_PERIOD_END:' . $periodEnd;

                        $alreadyExists = SubscriptionInvoice::query()
                            ->where('subscription_id', $locked->id)
                            ->where('notes', 'like', '%' . $marker . '%')
                            ->exists();

                        if ($alreadyExists) {
                            return false;
                        }

                        do {
                            $invoiceNumber = 'EES-SUB-' . now()->format('Ymd') . '-' . strtoupper(bin2hex(random_bytes(4)));
                        } while (
                            SubscriptionInvoice::query()
                                ->where('invoice_number', $invoiceNumber)
                                ->exists()
                        );

                        $invoice = SubscriptionInvoice::create([
                            'business_id' => $locked->business_id,
                            'subscription_id' => $locked->id,
                            'invoice_number' => $invoiceNumber,
                            'currency' => strtoupper($locked->currency),
                            'subtotal' => $locked->amount,
                            'discount' => 0,
                            'total' => $locked->amount,
                            'issued_at' => $now,
                            'due_at' => $locked->current_period_end,
                            'status' => 'unpaid',
                            'notes' => "Subscription renewal invoice. {$marker}",
                        ]);

                        SubscriptionInvoiceItem::create([
                            'invoice_id' => $invoice->id,
                            'description' => 'Subscription renewal - ' . ($locked->billing_interval === 'monthly' ? 'Monthly' : 'Annual') . ' billing',
                            'quantity' => 1,
                            'unit_amount' => $locked->amount,
                            'line_total' => $locked->amount,
                        ]);

                        SubscriptionEvent::create([
                            'subscription_id' => $locked->id,
                            'business_id' => $locked->business_id,
                            'user_id' => null,
                            'action' => 'renewal_invoice_created',
                            'description' => 'A renewal invoice was generated seven days before the paid subscription period ends.',
                            'new_values' => [
                                'invoice_id' => $invoice->id,
                                'invoice_number' => $invoice->invoice_number,
                                'amount' => $invoice->total,
                                'currency' => $invoice->currency,
                                'period_end' => $periodEnd,
                            ],
                        ]);

                        AuditLog::record(
                            'renewal_invoice_created',
                            'Generated subscription renewal invoice ' . $invoice->invoice_number,
                            $locked,
                            null,
                            [
                                'invoice_id' => $invoice->id,
                                'invoice_number' => $invoice->invoice_number,
                                'amount' => $invoice->total,
                                'currency' => $invoice->currency,
                                'period_end' => $periodEnd,
                            ],
                            null
                        );

                        return true;
                    });

                    if ($created) {
                        $processed['renewal_invoices_created']++;
                    }
                }
            });

        Subscription::query()
            ->where('status', 'active')
            ->whereNotNull('current_period_end')
            ->where('current_period_end', '<=', $now)
            ->orderBy('id')
            ->chunkById(100, function ($subscriptions) use (&$processed, $now) {
                foreach ($subscriptions as $subscription) {
                    $result = DB::transaction(function () use ($subscription, $now) {
                        $locked = Subscription::query()
                            ->whereKey($subscription->id)
                            ->lockForUpdate()
                            ->first();

                        if (
                            ! $locked
                            || $locked->status !== 'active'
                            || ! $locked->current_period_end
                            || $locked->current_period_end->gt($now)
                        ) {
                            return null;
                        }

                        $oldValues = [
                            'status' => $locked->status,
                            'current_period_end' => $locked->current_period_end?->toDateTimeString(),
                            'grace_ends_at' => $locked->grace_ends_at?->toDateTimeString(),
                            'cancel_at_period_end' => $locked->cancel_at_period_end,
                        ];

                        if ($locked->cancel_at_period_end) {
                            $effectiveCancellation = $locked->current_period_end;

                            $locked->update([
                                'status' => 'cancelled',
                                'cancelled_at' => $effectiveCancellation,
                                'grace_ends_at' => null,
                            ]);

                            $action = 'subscription_cancelled';
                            $description = 'Subscription cancelled at the end of its paid period.';
                            $newValues = [
                                'status' => 'cancelled',
                                'cancelled_at' => $effectiveCancellation->toDateTimeString(),
                            ];

                            $count = 'cancelled';
                        } else {
                            // Grace always runs from the actual paid-period end.
                            $graceEndsAt = $locked->current_period_end->copy()->addDays(7);

                            $locked->update([
                                'status' => 'grace_period',
                                'grace_ends_at' => $graceEndsAt,
                            ]);

                            $action = 'subscription_grace_period_started';
                            $description = 'Paid subscription period ended. The seven-day grace period has started.';
                            $newValues = [
                                'status' => 'grace_period',
                                'grace_ends_at' => $graceEndsAt->toDateTimeString(),
                            ];

                            $count = 'grace_period_started';
                        }

                        SubscriptionEvent::create([
                            'subscription_id' => $locked->id,
                            'business_id' => $locked->business_id,
                            'user_id' => null,
                            'action' => $action,
                            'description' => $description,
                            'old_values' => $oldValues,
                            'new_values' => $newValues,
                        ]);

                        AuditLog::record(
                            $action,
                            $description,
                            $locked,
                            $oldValues,
                            $newValues,
                            null
                        );

                        return $count;
                    });

                    if ($result) {
                        $processed[$result]++;
                    }
                }
            });

        Subscription::query()
            ->where('status', 'grace_period')
            ->whereNotNull('grace_ends_at')
            ->where('grace_ends_at', '<=', $now)
            ->orderBy('id')
            ->chunkById(100, function ($subscriptions) use (&$processed, $now) {
                foreach ($subscriptions as $subscription) {
                    $changed = DB::transaction(function () use ($subscription, $now) {
                        $locked = Subscription::query()
                            ->whereKey($subscription->id)
                            ->lockForUpdate()
                            ->first();

                        if (
                            ! $locked
                            || $locked->status !== 'grace_period'
                            || ! $locked->grace_ends_at
                            || $locked->grace_ends_at->gt($now)
                        ) {
                            return false;
                        }

                        $oldValues = [
                            'status' => $locked->status,
                            'grace_ends_at' => $locked->grace_ends_at->toDateTimeString(),
                        ];

                        $locked->update([
                            'status' => 'expired',
                        ]);

                        $newValues = [
                            'status' => 'expired',
                            'expired_at' => $now->toDateTimeString(),
                        ];

                        $description = 'Subscription grace period ended without a verified renewal payment.';

                        SubscriptionEvent::create([
                            'subscription_id' => $locked->id,
                            'business_id' => $locked->business_id,
                            'user_id' => null,
                            'action' => 'subscription_expired',
                            'description' => $description,
                            'old_values' => $oldValues,
                            'new_values' => $newValues,
                        ]);

                        AuditLog::record(
                            'subscription_expired',
                            $description,
                            $locked,
                            $oldValues,
                            $newValues,
                            null
                        );

                        return true;
                    });

                    if ($changed) {
                        $processed['expired']++;
                    }
                }
            });

        $this->info('Subscription lifecycle processing completed.');
        $this->table(
            ['Transition', 'Processed'],
            [
                ['Grace periods started', $processed['grace_period_started']],
                ['Subscriptions expired', $processed['expired']],
                ['Subscriptions cancelled', $processed['cancelled']],
                ['Renewal invoices created', $processed['renewal_invoices_created']],
            ]
        );

        return self::SUCCESS;
    }
}
