<?php

namespace Tests\Feature;

use App\Jobs\ProcessCampaignRecipients;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\CustomerProfile;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\Sms\SmsManager;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\ConnectionException;
use Tests\Support\FakeSmsManager;
use Tests\Support\FlakySmsSender;
use Tests\TestCase;

class CampaignConcurrencyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        // Real SMS campaigns only target customers with explicit marketing consent.
        CustomerProfile::updateOrCreate(
            ['user_id' => User::where('mobile', '09120000000')->value('id')],
            ['marketing_opt_in' => true]
        );
    }

    private function customer(): User
    {
        return User::where('mobile', '09120000000')->firstOrFail();
    }

    private function campaign(string $channel = 'in_app', string $status = 'queued'): Campaign
    {
        return Campaign::create([
            'name' => 'کمپین تست همزمانی', 'channel' => $channel, 'segment' => 'all',
            'subject' => 'موضوع تست', 'body' => 'متن پیام تست', 'status' => $status,
        ]);
    }

    public function test_atomic_claim_allows_only_one_worker_to_own_a_recipient(): void
    {
        $campaign = $this->campaign();
        $recipient = CampaignRecipient::create([
            'campaign_id' => $campaign->id, 'user_id' => $this->customer()->id,
            'recipient_key' => 'user:1', 'channel' => 'in_app', 'status' => 'pending',
        ]);
        $job = new ProcessCampaignRecipients($campaign->id);

        $this->assertTrue($job->claim($recipient->id, 'worker-a'));
        $this->assertFalse($job->claim($recipient->id, 'worker-b'));
        $this->assertFalse($job->claim($recipient->id, 'worker-c'));

        $recipient->refresh();
        $this->assertSame('processing', $recipient->status);
        $this->assertSame(1, (int) $recipient->attempts);
        $this->assertSame('worker-a', $recipient->claimed_by);
        $this->assertNotNull($recipient->claimed_at);
    }

    public function test_duplicate_campaign_recipient_records_are_blocked_by_db_constraint(): void
    {
        $campaign = $this->campaign();
        CampaignRecipient::create(['campaign_id' => $campaign->id, 'recipient_key' => 'user:9', 'channel' => 'in_app', 'status' => 'pending']);

        $this->expectException(QueryException::class);
        CampaignRecipient::create(['campaign_id' => $campaign->id, 'recipient_key' => 'user:9', 'channel' => 'in_app', 'status' => 'pending']);
    }

    public function test_worker_interruption_marks_recipient_uncertain_and_never_resends(): void
    {
        $customer = $this->customer();
        $campaign = $this->campaign('in_app', 'processing');
        $stale = CampaignRecipient::create([
            'campaign_id' => $campaign->id, 'user_id' => $customer->id,
            'recipient_key' => 'user:'.$customer->id, 'channel' => 'in_app',
            'status' => 'processing', 'claimed_at' => now()->subMinutes(30), 'claimed_by' => 'dead-worker', 'attempts' => 1,
        ]);
        $fresh = User::create(['mobile' => '09120000777', 'name' => 'کاربر دوم', 'is_active' => true]);
        $pending = CampaignRecipient::create([
            'campaign_id' => $campaign->id, 'user_id' => $fresh->id,
            'recipient_key' => 'user:'.$fresh->id, 'channel' => 'in_app', 'status' => 'pending',
        ]);

        $job = new ProcessCampaignRecipients($campaign->id);
        $job->handle(app(SmsManager::class));

        $this->assertSame('uncertain', $stale->fresh()->status);
        $this->assertSame('sent', $pending->fresh()->status);
        $this->assertSame(0, UserNotification::where('user_id', $customer->id)->count(), 'Interrupted recipient must not be resent');
        $this->assertSame(1, UserNotification::where('user_id', $fresh->id)->count());

        $campaign->refresh();
        $this->assertSame('partial', $campaign->status);
        $this->assertSame(1, (int) $campaign->sent_count);
        $this->assertSame(1, (int) $campaign->uncertain_count);
        $this->assertSame(2, (int) $campaign->recipients_count);

        // Running the job again (duplicate job / retry) must not resend uncertain.
        $job->handle(app(SmsManager::class));
        $this->assertSame(0, UserNotification::where('user_id', $customer->id)->count());
        $this->assertSame('uncertain', $stale->fresh()->status);
        $this->assertSame(1, UserNotification::where('user_id', $fresh->id)->count());
    }

    public function test_partial_failure_is_not_labelled_as_fully_sent(): void
    {
        $customer = $this->customer();
        $campaign = $this->campaign('in_app', 'queued');
        CampaignRecipient::create([
            'campaign_id' => $campaign->id, 'user_id' => $customer->id,
            'recipient_key' => 'user:'.$customer->id, 'channel' => 'in_app', 'status' => 'pending',
        ]);
        CampaignRecipient::create([
            'campaign_id' => $campaign->id, 'user_id' => null,
            'recipient_key' => 'user:missing', 'channel' => 'in_app', 'status' => 'pending',
        ]);

        (new ProcessCampaignRecipients($campaign->id))->handle(app(SmsManager::class));

        $campaign->refresh();
        $this->assertSame('partial', $campaign->status);
        $this->assertSame(1, (int) $campaign->sent_count);
        $this->assertSame(1, (int) $campaign->failed_count);
        $this->assertSame(2, (int) $campaign->recipients_count);
        $this->assertNotSame('sent', $campaign->status);
        $this->assertSame(1, CampaignRecipient::where('campaign_id', $campaign->id)->where('status', 'failed')->count());
    }

    public function test_transient_sms_failure_is_released_for_retry_and_then_succeeds(): void
    {
        config(['queue.default' => 'database', 'eli.sms.driver' => 'custom-test']);
        FlakySmsSender::reset('transient');
        $campaign = $this->campaign('sms', 'queued');
        $recipient = CampaignRecipient::create([
            'campaign_id' => $campaign->id, 'user_id' => $this->customer()->id,
            'recipient_key' => 'sms:09120000000', 'mobile' => '09120000000', 'channel' => 'sms', 'status' => 'pending',
        ]);

        $job = new ProcessCampaignRecipients($campaign->id);
        try {
            $job->handle(new FakeSmsManager);
            $this->fail('Transient failure must be rethrown for queue retry');
        } catch (ConnectionException $e) {
            $this->assertSame('timeout', $e->getMessage());
        }
        $recipient->refresh();
        $this->assertSame('pending', $recipient->status);
        $this->assertNull($recipient->claimed_at);
        $this->assertSame(1, (int) $recipient->attempts);
        $this->assertSame(1, FlakySmsSender::$calls);

        $job->handle(new FakeSmsManager);
        $recipient->refresh();
        $this->assertSame('sent', $recipient->status);
        $this->assertSame(2, (int) $recipient->attempts);
        $this->assertSame(2, FlakySmsSender::$calls);
        $this->assertSame('sent', $campaign->fresh()->status);
    }

    public function test_permanent_sms_failure_marks_failed_without_queue_exception(): void
    {
        config(['queue.default' => 'database', 'eli.sms.driver' => 'custom-test']);
        FlakySmsSender::reset('permanent');
        $campaign = $this->campaign('sms', 'queued');
        $recipient = CampaignRecipient::create([
            'campaign_id' => $campaign->id, 'user_id' => $this->customer()->id,
            'recipient_key' => 'sms:09120000000', 'mobile' => '09120000000', 'channel' => 'sms', 'status' => 'pending',
        ]);

        (new ProcessCampaignRecipients($campaign->id))->handle(new FakeSmsManager);
        $recipient->refresh();
        $this->assertSame('failed', $recipient->status);
        $this->assertStringContainsString('provider rejected', (string) $recipient->error);
        $campaign->refresh();
        $this->assertSame('failed', $campaign->status);
        $this->assertSame(0, (int) $campaign->sent_count);
        $this->assertSame(1, (int) $campaign->failed_count);
        $this->assertSame(1, FlakySmsSender::$calls);
    }

    public function test_duplicate_job_after_completion_sends_nothing(): void
    {
        $campaign = $this->campaign('in_app', 'queued');
        CampaignRecipient::create([
            'campaign_id' => $campaign->id, 'user_id' => $this->customer()->id,
            'recipient_key' => 'user:'.$this->customer()->id, 'channel' => 'in_app', 'status' => 'pending',
        ]);
        $job = new ProcessCampaignRecipients($campaign->id);
        $job->handle(app(SmsManager::class));
        $job->handle(app(SmsManager::class));
        $this->assertSame('sent', $campaign->fresh()->status);
        $this->assertSame(1, UserNotification::where('title', 'موضوع تست')->count());
    }

    public function test_fresh_processing_claim_blocks_finalization_until_worker_finishes(): void
    {
        $campaign = $this->campaign('in_app', 'processing');
        $recipient = CampaignRecipient::create([
            'campaign_id' => $campaign->id, 'user_id' => $this->customer()->id,
            'recipient_key' => 'user:processing', 'channel' => 'in_app', 'status' => 'processing',
            'claimed_at' => now(), 'claimed_by' => 'worker-a', 'attempts' => 1,
        ]);

        // Worker B runs a full job while worker A still owns a fresh claim.
        (new ProcessCampaignRecipients($campaign->id))->handle(app(SmsManager::class));
        $this->assertSame('processing', $campaign->fresh()->status);
        $this->assertSame('processing', $recipient->fresh()->status);

        // Worker A finishes; a subsequent job can finalize exactly once.
        $recipient->update(['status' => 'sent', 'sent_at' => now(), 'error' => null]);
        (new ProcessCampaignRecipients($campaign->id))->handle(app(SmsManager::class));
        $campaign->refresh();
        $this->assertSame('sent', $campaign->status);
        $this->assertSame(1, (int) $campaign->sent_count);
        $this->assertSame(1, (int) $campaign->recipients_count);
    }

    public function test_duplicate_job_never_regresses_a_final_aggregate_status(): void
    {
        foreach (['sent', 'partial', 'failed', 'logged'] as $final) {
            $campaign = $this->campaign('in_app', $final);
            $campaign->update(['sent_count' => 1, 'recipients_count' => 1, 'sent_at' => now()->subHour()]);
            $before = $campaign->fresh()->sent_at;
            CampaignRecipient::create([
                'campaign_id' => $campaign->id, 'user_id' => $this->customer()->id,
                'recipient_key' => 'user:final-'.$final, 'channel' => 'in_app', 'status' => 'pending',
            ]);
            (new ProcessCampaignRecipients($campaign->id))->handle(app(SmsManager::class));
            $fresh = $campaign->fresh();
            $this->assertSame($final, $fresh->status);
            $this->assertTrue($before->equalTo($fresh->sent_at));
            $this->assertSame('pending', CampaignRecipient::where('campaign_id', $campaign->id)->value('status'));
        }
    }
}
