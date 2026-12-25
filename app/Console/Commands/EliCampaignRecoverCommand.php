<?php

namespace App\Console\Commands;

use App\Jobs\ProcessCampaignRecipients;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Services\CampaignQueueService;
use Illuminate\Console\Command;

/**
 * Scheduled recovery for campaign jobs on shared hosting.
 *
 * - Expired worker claims (processing older than the lease) become uncertain and
 *   are never resent automatically.
 * - Campaigns still in queued/processing with work left get a fresh queue job.
 * - Final campaign states are never modified.
 */
class EliCampaignRecoverCommand extends Command
{
    protected $signature = 'eli:campaign-recover {--json : Print machine-readable JSON}';

    protected $description = 'Recover campaigns stuck after a crashed/timed-out worker and finalize completed ones';

    public function handle(): int
    {
        $leaseCutoff = now()->subMinutes(ProcessCampaignRecipients::LEASE_MINUTES);
        $expired = CampaignRecipient::where('status', 'processing')
            ->where('claimed_at', '<', $leaseCutoff)
            ->update([
                'status' => 'uncertain',
                'error' => 'پردازش کارگر قطع شد و نتیجه ارسال نامشخص است؛ برای جلوگیری از ارسال تکراری دوباره ارسال نشد.',
                'sent_at' => now(),
                'updated_at' => now(),
            ]);

        $campaigns = Campaign::whereIn('status', ['preparing', 'queued', 'processing'])->orderBy('id')->get();
        $dispatched = [];
        $resumed = [];
        /** @var CampaignQueueService $queue */
        $queue = app(CampaignQueueService::class);
        foreach ($campaigns as $campaign) {
            if ($campaign->status === 'preparing') {
                // Crash happened while building recipients: rebuild idempotently
                // (firstOrCreate) and queue the campaign once complete.
                $result = $queue->resumePreparing($campaign);
                if ($result['state'] === 'queued') {
                    $resumed[] = $campaign->id;
                    $dispatched[] = $campaign->id;
                }

                continue;
            }
            if (! ProcessCampaignRecipients::hasQueuedJob($campaign->id)) {
                ProcessCampaignRecipients::dispatch($campaign->id);
                $dispatched[] = $campaign->id;
            }
            // With the sync driver dispatch() has already executed and finalized
            // the campaign; with the database driver the worker will handle it.
        }

        $report = [
            'expired_claims_marked_uncertain' => $expired,
            'campaigns_checked' => $campaigns->count(),
            'campaigns_resumed' => $resumed,
            'jobs_dispatched' => $dispatched,
        ];

        if ($this->option('json')) {
            $this->line(json_encode($report, JSON_UNESCAPED_UNICODE));
        } else {
            $this->info("Expired claims marked uncertain: {$expired}; campaigns checked: {$campaigns->count()}; jobs dispatched: ".count($dispatched));
        }

        return self::SUCCESS;
    }
}
