<?php

namespace Tests\Feature;

use App\Jobs\ProcessCampaignRecipients;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\CustomerProfile;
use App\Models\Order;
use App\Models\OrderRefund;
use App\Models\OtpCode;
use App\Models\ReturnRequest;
use App\Models\User;
use App\Services\OrderService;
use App\Services\OtpService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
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
        // Send-time consent is enforced for real SMS campaigns; the concurrency
        // delivery fixture needs an explicitly opted-in customer.
        CustomerProfile::updateOrCreate(
            ['user_id' => User::where('mobile', '09120000000')->value('id')],
            ['marketing_opt_in' => true]
        );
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

    public function test_otp_wrong_codes_concurrently_never_exceed_max_attempts(): void
    {
        $mobile = '09121112222';
        OtpCode::create([
            'mobile' => $mobile, 'purpose' => 'login', 'code_hash' => Hash::make('123456'),
            'expires_at' => now()->addMinutes(2), 'created_at' => now(),
        ]);

        $results = $this->runConcurrent(array_fill(0, 8, function () use ($mobile) {
            return app(OtpService::class)->verify($mobile, '000000', 'login');
        }));

        foreach ($results as $r) {
            $this->assertTrue($r['ok'], json_encode($r));
            $this->assertFalse($r['result']['ok']);
        }
        $this->assertSame(5, (int) OtpCode::where('mobile', $mobile)->value('attempts'));

        // Correct code is now blocked too.
        $this->assertFalse(app(OtpService::class)->verify($mobile, '123456', 'login')['ok']);
    }

    public function test_otp_correct_code_can_only_be_consumed_once_concurrently(): void
    {
        $mobile = '09121112223';
        OtpCode::create([
            'mobile' => $mobile, 'purpose' => 'login', 'code_hash' => Hash::make('123456'),
            'expires_at' => now()->addMinutes(2), 'created_at' => now(),
        ]);

        $results = $this->runConcurrent([
            fn () => app(OtpService::class)->verify($mobile, '123456', 'login'),
            fn () => app(OtpService::class)->verify($mobile, '123456', 'login'),
        ]);

        $success = count(array_filter($results, fn ($r) => $r['ok'] && ($r['result']['ok'] ?? false) === true));
        $this->assertSame(1, $success, json_encode($results));
        $this->assertNotNull(OtpCode::where('mobile', $mobile)->value('used_at'));
    }

    public function test_concurrent_otp_requests_without_existing_record_create_only_one_code(): void
    {
        config(['eli.sms.driver' => 'array', 'eli.otp.test_code' => null]);
        $mobile = '09121112224';
        $this->assertSame(0, OtpCode::where('mobile', $mobile)->count());

        $results = $this->runConcurrent([
            fn () => app(OtpService::class)->request($mobile, 'login', '10.0.0.1'),
            fn () => app(OtpService::class)->request($mobile, 'login', '10.0.0.2'),
        ]);

        foreach ($results as $r) {
            $this->assertTrue($r['ok'], json_encode($r));
        }
        $okCount = count(array_filter($results, fn ($r) => ($r['result']['ok'] ?? false) === true));
        $this->assertSame(1, $okCount, json_encode($results));
        $this->assertSame(1, OtpCode::where('mobile', $mobile)->count());
        $this->assertSame(1, OtpCode::where('mobile', $mobile)->whereNull('used_at')->count());
    }

    public function test_two_admins_completing_same_return_refund_and_restock_exactly_once(): void
    {
        $user = User::where('mobile', '09120000000')->firstOrFail();
        $order = Order::create([
            'order_number' => Order::generateNumber(), 'user_id' => $user->id,
            'status' => 'return_requested', 'payment_status' => 'paid',
            'subtotal' => 100000, 'discount_total' => 0, 'shipping_cost' => 0,
            'gift_card_amount' => 0, 'total' => 100000, 'is_test_transaction' => false,
        ]);
        $return = ReturnRequest::create([
            'order_id' => $order->id, 'user_id' => $user->id, 'reason' => 'تست همزمانی',
            'status' => 'approved', 'order_status_before' => 'delivered',
        ]);
        $orderId = $order->id;
        $returnId = $return->id;

        $results = $this->runConcurrent([
            fn () => app(OrderService::class)->completeReturn(ReturnRequest::findOrFail($returnId), 1)->status,
            fn () => app(OrderService::class)->completeReturn(ReturnRequest::findOrFail($returnId), 2)->status,
        ]);

        foreach ($results as $r) {
            $this->assertTrue($r['ok'], json_encode($r));
            $this->assertSame('completed', $r['result']);
        }
        $this->assertSame('completed', $return->fresh()->status);
        $this->assertSame('refunded', $order->fresh()->status);
        $this->assertSame('refunded', $order->fresh()->payment_status);
        $this->assertSame(1, OrderRefund::where('order_id', $orderId)->count());
        $this->assertSame(1, Order::findOrFail($orderId)->events()->where('to_status', 'returned')->count());
    }
}
