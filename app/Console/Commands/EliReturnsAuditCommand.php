<?php

namespace App\Console\Commands;

use App\Models\OrderRefund;
use App\Models\ReturnRequest;
use Illuminate\Console\Command;

/**
 * Read-only audit of return requests that do not match their order's current
 * status, ownership or payment/refund state. It never changes any row.
 */
class EliReturnsAuditCommand extends Command
{
    protected $signature = 'eli:returns-audit {--json : Print machine-readable JSON}';

    protected $description = 'List return requests whose order, payment or refund state is inconsistent (read-only)';

    private const RETURNABLE_ORDER_STATUSES = ['delivered', 'shipped', 'return_requested', 'returned', 'refund_pending', 'refunded'];

    public function handle(): int
    {
        $issues = [];
        $returns = ReturnRequest::with('order')->orderBy('id')->get();
        $activeByOrder = $returns->whereIn('status', ['pending', 'approved'])->groupBy('order_id');

        foreach ($returns as $return) {
            $order = $return->order;
            $severity = 'medium';
            $reasons = [];
            if (! $order) {
                $reasons[] = 'order_missing';
                $severity = 'high';
            } else {
                if ((int) $order->user_id !== (int) $return->user_id) {
                    $reasons[] = 'return_customer_mismatch';
                    $severity = 'high';
                }
                if (in_array($order->status, ['cancelled'], true)) {
                    $reasons[] = 'order_cancelled';
                    $severity = 'high';
                }
                if (! in_array($order->payment_status, ['paid', 'paid_test', 'refunded'], true)) {
                    $reasons[] = 'invalid_payment_status_'.$order->payment_status;
                    $severity = 'high';
                }

                if ($return->status === 'pending' && ! in_array($order->status, self::RETURNABLE_ORDER_STATUSES, true)) {
                    $reasons[] = 'pending_on_non_returnable_order_'.$order->status;
                }
                if ($return->status === 'pending' && in_array($order->status, ['refunded', 'returned'], true)) {
                    $reasons[] = 'pending_on_final_order_'.$order->status;
                    $severity = 'high';
                }

                if ($return->status === 'approved' && $order->status !== 'return_requested') {
                    // An already refunded order is a historical completion, not necessarily a fault,
                    // but it still needs a human to confirm that the refund matches this request.
                    $reasons[] = 'approved_but_order_status_is_'.$order->status;
                }
                if ($return->status === 'approved' && $order->payment_status === 'refunded') {
                    $reasons[] = 'approved_with_refunded_payment';
                    $severity = 'high';
                }

                if ($return->status === 'rejected' && $order->status === 'return_requested') {
                    $reasons[] = 'rejected_but_order_still_return_requested';
                }

                if ($return->status === 'completed') {
                    if (! in_array($order->status, ['returned', 'refund_pending', 'refunded'], true)) {
                        $reasons[] = 'completed_but_order_status_is_'.$order->status;
                    }
                    $hasRefund = OrderRefund::where('order_id', $order->id)->exists()
                        || in_array($order->payment_status, ['refunded'], true);
                    if (! $hasRefund) {
                        $reasons[] = 'completed_without_refund_record';
                        $severity = 'high';
                    }
                }

                if (($activeByOrder->get($return->order_id)?->count() ?? 0) > 1) {
                    $reasons[] = 'multiple_active_returns_for_order';
                    $severity = 'high';
                }
            }

            if ($reasons !== []) {
                $issues[] = [
                    'return_id' => $return->id,
                    'order_id' => $return->order_id,
                    'order_number' => $order?->order_number,
                    'return_status' => $return->status,
                    'order_status' => $order?->status,
                    'payment_status' => $order?->payment_status,
                    'severity' => $severity,
                    'reasons' => $reasons,
                    'recommendation' => 'بررسی انسانی لازم است؛ هیچ تغییری به‌صورت خودکار اعمال نشد.',
                ];
            }
        }

        if ($this->option('json')) {
            $this->line(json_encode(['inconsistent' => $issues, 'checked' => $returns->count()], JSON_UNESCAPED_UNICODE));
        } else {
            $this->info('Return audit (read-only): checked '.$returns->count().' return requests, found '.count($issues).' inconsistent.');
            if ($issues !== []) {
                $this->table(
                    ['Return', 'Order', 'Order number', 'Return status', 'Order status', 'Payment', 'Severity', 'Reasons'],
                    array_map(fn ($i) => [$i['return_id'], $i['order_id'], $i['order_number'], $i['return_status'], $i['order_status'], $i['payment_status'], $i['severity'], implode(', ', $i['reasons'])], $issues)
                );
                $this->warn('No data was changed. Review each case manually and document the correction.');
            }
        }

        return self::SUCCESS;
    }
}
