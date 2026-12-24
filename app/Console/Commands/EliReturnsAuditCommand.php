<?php

namespace App\Console\Commands;

use App\Models\ReturnRequest;
use Illuminate\Console\Command;

/**
 * Read-only audit of legacy/approved return requests that do not match their
 * order's current status or payment state. It never changes any row.
 */
class EliReturnsAuditCommand extends Command
{
    protected $signature = 'eli:returns-audit {--json : Print machine-readable JSON}';

    protected $description = 'List approved/legacy return requests whose order status or payment state is inconsistent (read-only)';

    public function handle(): int
    {
        $issues = [];
        $returns = ReturnRequest::with('order')->whereIn('status', ['approved', 'completed'])->orderBy('id')->get();

        foreach ($returns as $return) {
            $order = $return->order;
            $reasons = [];
            if (! $order) {
                $reasons[] = 'order_missing';
            } else {
                if ($return->status === 'approved' && $order->status !== 'return_requested') {
                    $reasons[] = 'approved_but_order_status_is_'.$order->status;
                }
                if ($return->status === 'completed' && ! in_array($order->status, ['returned', 'refund_pending', 'refunded'], true)) {
                    $reasons[] = 'completed_but_order_status_is_'.$order->status;
                }
                if (! in_array($order->payment_status, ['paid', 'paid_test', 'refunded'], true)) {
                    $reasons[] = 'invalid_payment_status_'.$order->payment_status;
                }
                if (in_array($order->status, ['cancelled'], true)) {
                    $reasons[] = 'order_cancelled';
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
                    'reasons' => $reasons,
                ];
            }
        }

        if ($this->option('json')) {
            $this->line(json_encode(['inconsistent' => $issues, 'checked' => $returns->count()], JSON_UNESCAPED_UNICODE));
        } else {
            $this->info('Return audit (read-only): checked '.$returns->count().' approved/completed requests, found '.count($issues).' inconsistent.');
            if ($issues !== []) {
                $this->table(
                    ['Return', 'Order', 'Order number', 'Return status', 'Order status', 'Payment', 'Reasons'],
                    array_map(fn ($i) => [$i['return_id'], $i['order_id'], $i['order_number'], $i['return_status'], $i['order_status'], $i['payment_status'], implode(', ', $i['reasons'])], $issues)
                );
                $this->warn('No data was changed. Review each case manually and document the correction.');
            }
        }

        return self::SUCCESS;
    }
}
