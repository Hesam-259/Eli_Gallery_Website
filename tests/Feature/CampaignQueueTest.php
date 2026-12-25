<?php

namespace Tests\Feature;

use App\Jobs\ProcessCampaignRecipients;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\CustomerProfile;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\Sms\SmsManager;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Support\FakeSmsManager;
use Tests\Support\FlakySmsSender;
use Tests\TestCase;

/**
 * End-to-end database queue tests: real dispatch into the `jobs` table and the
 * real `queue:work` worker command, plus recovery after a dead worker.
 */
class CampaignQueueTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        CustomerProfile::updateOrCreate(
            ['user_id' => User::where('mobile', '09120000000')->value('id')],
            ['marketing_opt_in' => true]
        );
        config(['queue.default' => 'database', 'cache.default' => 'array']);
        DB::table('jobs')->delete();
    }

    private function customer(string $mobile = '09120000000'): User
    {
        return User::where('mobile', $mobile)->firstOrFail();
    }

    private function campaign(string $channel = 'in_app', string $status = 'queued'): Campaign
    {
        return Campaign::create([
            'name' => 'کمپین صف واقعی', 'channel' => $channel, 'segment' => 'all',
            'subject' => 'موضوع صف', 'body' => 'متن صف', 'status' => $status,
        ]);
    }

    private function recipient(Campaign $campaign, string $key, array $extra = []): CampaignRecipient
    {
        return CampaignRecipient::create(array_merge([
            'campaign_id' => $campaign->id, 'user_id' => $this->customer()->id,
            'recipient_key' => $key, 'channel' => $campaign->channel, 'status' => 'pending',
        ], $extra));
    }

    private function workOnce(): void
    {
        $exit = Artisan::call('queue:work', [
            'connection' => 'database', '--stop-when-empty' => true,
            '--tries' => 3, '--timeout' => 120, '--sleep' => 0,
        ]);
        $this->assertSame(0, $exit, Artisan::output());
    }

    public function test_campaign_dispatch_creates_database_job_and_worker_finalizes_campaign(): void
    {
        $campaign = $this->campaign();
        $this->recipient($campaign, 'user:a');
        $this->recipient($campaign, 'user:b', ['user_id' => User::create(['mobile' => '09120000101', 'is_active' => true])->id]);

        ProcessCampaignRecipients::dispatch($campaign->id);

        $this->assertSame(1, (int) DB::table('jobs')->count());
        $payload = (string) DB::table('jobs')->value('payload');
        $this->assertStringContainsString('ProcessCampaignRecipients', $payload);
        $this->assertStringContainsString('campaignId', $payload);
        $this->assertStringContainsString('i:'.$campaign->id.';', $payload);
        $this->assertSame('queued', $campaign->fresh()->status);

        $this->workOnce();

        $this->assertSame(0, (int) DB::table('jobs')->count());
        $this->assertSame(2, CampaignRecipient::where('campaign_id', $campaign->id)->where('status', 'sent')->count());
        $this->assertSame(2, UserNotification::where('title', 'موضوع صف')->count());
        $fresh = $campaign->fresh();
        $this->assertSame('sent', $fresh->status);
        $this->assertSame(2, (int) $fresh->sent_count);
        $this->assertSame(2, (int) $fresh->recipients_count);
    }

    public function test_more_than_one_chunk_is_processed_through_real_queue(): void
    {
        $campaign = $this->campaign();
        $total = ProcessCampaignRecipients::CHUNK + 2;
        $user = $this->customer();
        for ($i = 0; $i < $total; $i++) {
            $this->recipient($campaign, 'user:chunk-'.$i, ['user_id' => $user->id]);
        }

        ProcessCampaignRecipients::dispatch($campaign->id);
        $this->workOnce();

        $this->assertSame($total, CampaignRecipient::where('campaign_id', $campaign->id)->where('status', 'sent')->count());
        $this->assertSame($total, UserNotification::where('title', 'موضوع صف')->count());
        $this->assertSame('sent', $campaign->fresh()->status);
        $this->assertSame(0, (int) DB::table('jobs')->count(), 'No next-chunk job may be left behind');
    }

    public function test_recovery_marks_stale_claim_uncertain_and_dispatches_remaining_work(): void
    {
        $campaign = $this->campaign('in_app', 'processing');
        $staleUser = $this->customer();
        $stale = $this->recipient($campaign, 'user:stale', [
            'status' => 'processing', 'claimed_at' => now()->subMinutes(ProcessCampaignRecipients::LEASE_MINUTES + 5),
            'claimed_by' => 'dead-worker', 'attempts' => 1,
        ]);
        $pending = $this->recipient($campaign, 'user:pending', [
            'user_id' => User::create(['mobile' => '09120000102', 'is_active' => true])->id,
        ]);

        Artisan::call('eli:campaign-recover', ['--json' => true]);
        $report = json_decode(trim(Artisan::output()), true);
        $this->assertSame(1, $report['expired_claims_marked_uncertain']);
        $this->assertContains($campaign->id, $report['jobs_dispatched']);
        $this->assertSame('uncertain', $stale->fresh()->status);
        $this->assertSame(1, (int) DB::table('jobs')->count());

        $this->workOnce();

        $this->assertSame('uncertain', $stale->fresh()->status);
        $this->assertSame('sent', $pending->fresh()->status);
        $this->assertSame(0, UserNotification::where('user_id', $staleUser->id)->where('title', 'موضوع صف')->count());
        $this->assertSame(1, UserNotification::where('title', 'موضوع صف')->count());
        $this->assertSame('partial', $campaign->fresh()->status);
        $this->assertSame(1, (int) $campaign->fresh()->uncertain_count);

        // Running recovery again after finalization changes nothing and sends nothing.
        Artisan::call('eli:campaign-recover', ['--json' => true]);
        $this->assertSame(0, (int) DB::table('jobs')->count());
        $this->assertSame(1, UserNotification::where('title', 'موضوع صف')->count());
    }

    public function test_campaign_stuck_with_only_expired_claim_is_finalized_by_recovery(): void
    {
        $campaign = $this->campaign('in_app', 'processing');
        $stale = $this->recipient($campaign, 'user:only-stale', [
            'status' => 'processing', 'claimed_at' => now()->subHour(),
            'claimed_by' => 'dead-worker', 'attempts' => 1,
        ]);

        Artisan::call('eli:campaign-recover', ['--json' => true]);
        $this->assertSame('uncertain', $stale->fresh()->status);
        $this->workOnce();

        $fresh = $campaign->fresh();
        $this->assertContains($fresh->status, ['failed', 'partial']);
        $this->assertSame(1, (int) $fresh->uncertain_count);
        $this->assertSame(0, (int) $fresh->sent_count);
        $this->assertNotSame('processing', $fresh->status);
    }

    public function test_queue_work_command_processes_jobs_under_flock(): void
    {
        $campaign = $this->campaign();
        $this->recipient($campaign, 'user:cli');
        ProcessCampaignRecipients::dispatch($campaign->id);

        $this->artisan('eli:queue-work', ['--max-jobs' => 1])->assertSuccessful();
        $this->assertSame('sent', $campaign->fresh()->status);
        $this->assertSame(1, UserNotification::where('title', 'موضوع صف')->count());

        // Hold the lock file to prove a second worker refuses to overlap.
        $path = storage_path('framework/queue-worker.lock');
        $handle = fopen($path, 'c');
        $this->assertTrue(flock($handle, LOCK_EX | LOCK_NB));
        try {
            $this->artisan('eli:queue-work')->expectsOutputToContain('Another queue worker is already running')->assertSuccessful();
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    public function test_uncertain_sms_is_never_resent_and_duplicate_jobs_do_not_change_final_state(): void
    {
        config(['eli.sms.driver' => 'custom-test']);
        FlakySmsSender::reset('uncertain');
        $this->app->instance(SmsManager::class, new FakeSmsManager);

        $campaign = $this->campaign('sms');
        $recipient = $this->recipient($campaign, 'sms:09120000000', ['mobile' => '09120000000']);
        ProcessCampaignRecipients::dispatch($campaign->id);
        ProcessCampaignRecipients::dispatch($campaign->id);
        $this->assertSame(2, (int) DB::table('jobs')->count());

        $this->workOnce();

        $this->assertSame('uncertain', $recipient->fresh()->status);
        $this->assertSame(1, FlakySmsSender::$calls, 'Uncertain SMS must not be resent by duplicate job');
        $campaign->refresh();
        $this->assertContains($campaign->status, ['failed', 'partial']);
        $this->assertSame(1, (int) $campaign->uncertain_count);
        $sentAt = $campaign->sent_at?->toDateTimeString();

        // A later duplicate job cannot alter the final aggregate state.
        ProcessCampaignRecipients::dispatch($campaign->id);
        $this->workOnce();
        $this->assertSame($sentAt, $campaign->fresh()->sent_at?->toDateTimeString());
        $this->assertSame(1, FlakySmsSender::$calls);
        $this->assertSame('uncertain', $recipient->fresh()->status);
    }
}
