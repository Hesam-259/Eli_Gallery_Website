<?php

namespace Tests\Feature;

use App\Jobs\ProcessCampaignRecipients;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\LoyaltyAccount;
use App\Models\LoyaltyLot;
use App\Models\LoyaltyTransaction;
use App\Models\Order;
use App\Models\User;
use App\Services\LoyaltyService;
use App\Services\OrderService;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Support\ConcurrentTestSmsManager;

/**
 * True multi-process concurrency tests. They only run against MySQL 8 in CI
 * (SQLite in-memory cannot be shared between processes).
 *
 * DatabaseMigrations is used instead of RefreshDatabase because forked worker
 * connections must see committed rows; a wrapping test transaction would hide
 * the seeded fixtures from the child processes.
 */
class ConcurrencyMysqlTest extends BaseTestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('Concurrency integration tests require MySQL.');
        }
        if (! function_exists('pcntl_fork') || ! function_exists('posix_kill')) {
            $this->markTestSkipped('pcntl/posix extensions are required for multi-process tests.');
        }
        $this->seed();
    }

    /**
     * Run callbacks in forked child processes behind a shared start barrier and
     * return their JSON-encoded results.
     */
    private function runConcurrent(array $callbacks): array
    {
        $dir = sys_get_temp_dir().'/eli-conc-'.bin2hex(random_bytes(6));
        mkdir($dir, 0777, true);
        $pids = [];
        foreach ($callbacks as $i => $callback) {
            $pid = pcntl_fork();
            if ($pid === 0) {
                try {
                    DB::purge();
                    file_put_contents($dir.'/ready'.$i, '1');
                    $deadline = microtime(true) + 10;
                    while (! file_exists($dir.'/go') && microtime(true) < $deadline) {
                        usleep(5000);
                    }
                    $result = $callback();
                    file_put_contents($dir.'/result'.$i, json_encode(['ok' => true, 'result' => $result]));
                } catch (\Throwable $e) {
                    file_put_contents($dir.'/result'.$i, json_encode([
                        'ok' => false, 'class' => get_class($e), 'message' => mb_substr($e->getMessage(), 0, 200),
                    ]));
                }
                posix_kill(getmypid(), SIGKILL);
            }
            $pids[] = $pid;
        }

        $deadline = microtime(true) + 15;
        while (microtime(true) < $deadline) {
            $ready = true;
            foreach (array_keys($callbacks) as $i) {
                if (! file_exists($dir.'/ready'.$i)) {
                    $ready = false;
                }
            }
            if ($ready) {
                break;
            }
            usleep(5000);
        }
        file_put_contents($dir.'/go', '1');
        foreach ($pids as $pid) {
            pcntl_waitpid($pid, $status);
        }

        $results = [];
        foreach (array_keys($callbacks) as $i) {
            $raw = @file_get_contents($dir.'/result'.$i);
            $results[$i] = $raw ? json_decode($raw, true) : ['ok' => false, 'class' => 'none', 'message' => 'no result'];
            @unlink($dir.'/result'.$i);
            @unlink($dir.'/ready'.$i);
        }
        @unlink($dir.'/go');
        @rmdir($dir);

        return $results;
    }

    public function test_concurrent_loyalty_redeem_cannot_overdraw_the_same_account(): void
    {
        $user = User::where('mobile', '09120000000')->firstOrFail();
        app(LoyaltyService::class)->adjust($user, 500, 'موجودی اولیه تست همزمانی');
        $userId = $user->id;

        $results = $this->runConcurrent([
            fn () => app(LoyaltyService::class)->redeem(User::findOrFail($userId), 300, 150000, null, false),
            fn () => app(LoyaltyService::class)->redeem(User::findOrFail($userId), 300, 150000, null, false),
        ]);

        $successes = count(array_filter($results, fn ($r) => $r['ok'] === true));
        $validationFailures = count(array_filter($results, fn ($r) => $r['ok'] === false && ($r['class'] ?? '') === ValidationException::class));
        $this->assertSame(1, $successes, 'Only one concurrent redemption may succeed: '.json_encode($results));
        $this->assertSame(1, $validationFailures, 'The other redemption must fail validation: '.json_encode($results));

        $this->assertSame(200, app(LoyaltyService::class)->realBalance($user));
        $account = LoyaltyAccount::where('user_id', $user->id)->firstOrFail();
        $this->assertSame(200, (int) $account->points_balance);
        $this->assertSame(1, LoyaltyTransaction::where('loyalty_account_id', $account->id)->where('type', 'redeem')->count());
        $this->assertGreaterThanOrEqual(1, (int) LoyaltyTransaction::where('loyalty_account_id', $account->id)->where('type', 'redeem')->sum('points'));
    }

    public function test_two_workers_cannot_claim_the_same_campaign_recipient(): void
    {
        $user = User::where('mobile', '09120000000')->firstOrFail();
        $campaign = Campaign::create([
            'name' => 'همزمانی کمپین', 'channel' => 'in_app', 'segment' => 'all',
            'subject' => 'تست', 'body' => 'تست', 'status' => 'queued',
        ]);
        $recipient = CampaignRecipient::create([
            'campaign_id' => $campaign->id, 'user_id' => $user->id,
            'recipient_key' => 'user:'.$user->id, 'channel' => 'in_app', 'status' => 'pending',
        ]);
        $campaignId = $campaign->id;
        $recipientId = $recipient->id;

        $results = $this->runConcurrent([
            fn () => (new ProcessCampaignRecipients($campaignId))->claim($recipientId, 'worker-a'),
            fn () => (new ProcessCampaignRecipients($campaignId))->claim($recipientId, 'worker-b'),
        ]);

        $claimed = count(array_filter($results, fn ($r) => $r['ok'] === true && $r['result'] === true));
        $this->assertSame(1, $claimed, 'Exactly one worker may claim the recipient: '.json_encode($results));
        $fresh = $recipient->fresh();
        $this->assertSame('processing', $fresh->status);
        $this->assertSame(1, (int) $fresh->attempts);
        $this->assertContains($fresh->claimed_by, ['worker-a', 'worker-b']);
    }

    public function test_overlapping_full_campaign_jobs_do_not_finalize_early_or_send_twice(): void
    {
        config(['eli.sms.driver' => 'custom-concurrent', 'queue.default' => 'database']);
        $log = sys_get_temp_dir().'/eli-sms-overlap-'.bin2hex(random_bytes(5));
        @unlink($log);
        $user = User::where('mobile', '09120000000')->firstOrFail();
        $campaign = Campaign::create([
            'name' => 'هم‌زمانی کامل کمپین', 'channel' => 'sms', 'segment' => 'all',
            'subject' => 'تست', 'body' => 'تست', 'status' => 'queued',
        ]);
        CampaignRecipient::create([
            'campaign_id' => $campaign->id, 'user_id' => $user->id,
            'recipient_key' => 'sms:09120000000', 'mobile' => '09120000000', 'channel' => 'sms', 'status' => 'pending',
        ]);
        $campaignId = $campaign->id;

        $results = $this->runConcurrent([
            function () use ($campaignId, $log) {
                (new ProcessCampaignRecipients($campaignId))->handle(new ConcurrentTestSmsManager($log, 1800));

                return Campaign::find($campaignId)?->status;
            },
            function () use ($campaignId, $log) {
                $deadline = microtime(true) + 8;
                while (! file_exists($log) && microtime(true) < $deadline) {
                    usleep(10000);
                }
                // Worker A is now inside send(); worker B runs a full second job.
                (new ProcessCampaignRecipients($campaignId))->handle(new ConcurrentTestSmsManager($log, 0));

                return Campaign::find($campaignId)?->status;
            },
        ]);

        $this->assertTrue($results[0]['ok'], json_encode($results[0]));
        $this->assertTrue($results[1]['ok'], json_encode($results[1]));
        $this->assertSame('sent', $results[0]['result']);
        $this->assertSame('processing', $results[1]['result'], 'Worker B must not finalize while A owns the claim');

        $fresh = $campaign->fresh();
        $this->assertSame('sent', $fresh->status);
        $this->assertSame(1, (int) $fresh->sent_count);
        $this->assertSame(0, (int) $fresh->failed_count);
        $this->assertSame(1, (int) $fresh->recipients_count);
        $this->assertSame(1, count(array_filter(explode("\n", trim((string) file_get_contents($log))))), 'Exactly one SMS must be sent');

        // Duplicate job after completion has no effect.
        (new ProcessCampaignRecipients($campaignId))->handle(new ConcurrentTestSmsManager($log, 0));
        $this->assertSame('sent', $campaign->fresh()->status);
        $this->assertSame(1, count(array_filter(explode("\n", trim((string) file_get_contents($log))))));
        @unlink($log);
    }

    public function test_expiration_and_refund_racing_on_same_lot_never_double_counts(): void
    {
        app(SettingsService::class)->set('loyalty_min_redeem_points', 10);
        app(SettingsService::class)->set('loyalty_points_expiry_days', 30);
        $user = User::where('mobile', '09120000000')->firstOrFail();
        $loyalty = app(LoyaltyService::class);
        $order = Order::create([
            'order_number' => Order::generateNumber(), 'user_id' => $user->id,
            'status' => 'payment_confirmed', 'payment_status' => 'paid',
            'subtotal' => 10000000, 'total' => 10000000, 'is_test_transaction' => false, 'paid_at' => now(),
        ]);
        $this->assertSame(100, $loyalty->earnForOrder($order, false));
        $spend = Order::create([
            'order_number' => Order::generateNumber(), 'user_id' => $user->id,
            'status' => 'payment_confirmed', 'payment_status' => 'paid',
            'subtotal' => 20000000, 'total' => 20000000, 'is_test_transaction' => false, 'paid_at' => now(),
        ]);
        $loyalty->redeem($user, 60, 100000, $spend->id, false);
        $earnTxn = LoyaltyTransaction::where('idempotency_key', 'earn:order:'.$order->id)->firstOrFail();
        LoyaltyLot::where('source_transaction_id', $earnTxn->id)->update(['expires_at' => now()->subDay()]);
        $orderId = $order->id;

        $results = $this->runConcurrent([
            fn () => app(OrderService::class)->processRefund(Order::findOrFail($orderId), 'admin', 1, 'بازگشت هم‌زمان'),
            fn () => app(LoyaltyService::class)->expirePoints(),
        ]);
        $this->assertTrue($results[0]['ok'], json_encode($results[0]));
        $this->assertTrue($results[1]['ok'], json_encode($results[1]));

        // Ledger starts +100 -60 = 40; full refund/reversal of the unexpired
        // obligation leaves -60 regardless of which worker wins the race.
        $this->assertSame(60, $loyalty->debt($user), json_encode($results));
        $this->assertSame(0, $loyalty->realBalance($user));
        $signed = LoyaltyTransaction::where('loyalty_account_id', LoyaltyLot::where('source_transaction_id', $earnTxn->id)->value('loyalty_account_id'))
            ->where('is_test', false)->get()
            ->sum(fn ($t) => in_array($t->type, ['redeem', 'expire'], true) ? -(int) $t->points : (int) $t->points);
        $this->assertSame(-60, (int) $signed);
        $this->assertSame(0, (int) LoyaltyLot::where('is_test', false)->sum('points_remaining'));
        $this->assertSame(1, LoyaltyTransaction::where('type', 'reversal')->count());
    }
}
