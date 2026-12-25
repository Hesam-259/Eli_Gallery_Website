<?php

namespace App\Services;

use App\Jobs\ProcessCampaignRecipients;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Durable campaign queueing.
 *
 * 1. Claim: one short transaction moves draft/failed/partial -> preparing.
 * 2. Build: recipients are created from a chunked audience stream in small
 *    transactions (no long transaction, no full audience in memory).
 * 3. Queue: campaign -> queued, then dispatch the job. If the process dies
 *    between the commit and the dispatch, eli:campaign-recover finds the
 *    queued campaign without a job and dispatches exactly one replacement.
 *    If the process dies while building, the campaign stays in preparing and
 *    recovery resumes building the missing recipients idempotently.
 */
class CampaignQueueService
{
    public const CHUNK = 500;

    public function __construct(private CampaignAudience $audience) {}

    /**
     * @return array{state:string, message:string, count:int}
     */
    public function start(Campaign $campaign): array
    {
        $claimed = DB::transaction(function () use ($campaign): ?Campaign {
            $locked = Campaign::whereKey($campaign->id)->lockForUpdate()->firstOrFail();
            if (in_array($locked->status, ['sent', 'queued', 'processing', 'preparing'], true)) {
                return null;
            }
            $locked->update([
                'status' => 'preparing',
                'recipients_count' => 0, 'sent_count' => 0, 'failed_count' => 0,
                'logged_count' => 0, 'uncertain_count' => 0, 'suppressed_count' => 0, 'sent_at' => null,
            ]);

            return $locked->fresh();
        });

        if (! $claimed) {
            $fresh = $campaign->fresh();
            $message = $fresh && $fresh->status === 'sent'
                ? 'این کمپین قبلا ارسال شده است.'
                : 'این کمپین در حال ارسال است؛ لطفا منتظر بمانید.';

            return ['state' => 'already', 'message' => $message, 'count' => (int) ($fresh->recipients_count ?? 0)];
        }

        return $this->buildAndQueue($claimed);
    }

    /**
     * Resume a campaign left in preparing after a crash during recipient build.
     *
     * @return array{state:string, message:string, count:int}
     */
    public function resumePreparing(Campaign $campaign): array
    {
        return Cache::lock('eli:campaign-build:'.$campaign->id, 300)->block(5, function () use ($campaign) {
            $fresh = Campaign::find($campaign->id);
            if (! $fresh || $fresh->status !== 'preparing') {
                return ['state' => 'skipped', 'message' => '', 'count' => 0];
            }

            return $this->buildAndQueue($fresh);
        });
    }

    private function buildAndQueue(Campaign $campaign): array
    {
        $campaignId = $campaign->id;

        $channel = $campaign->channel;
        $this->audience->eachChunk($campaign, self::CHUNK, function (array $rows) use ($campaignId, $channel) {
            DB::transaction(function () use ($rows, $campaignId, $channel) {
                foreach ($rows as $r) {
                    try {
                        $row = CampaignRecipient::firstOrCreate(
                            ['campaign_id' => $campaignId, 'recipient_key' => $r['key']],
                            [
                                'user_id' => $r['user_id'] ?? null,
                                'name' => $r['name'] ?? null,
                                'mobile' => $r['mobile'] ?? null,
                                'email' => $r['email'] ?? null,
                                'unsubscribe_token' => Str::random(48),
                                'channel' => $channel,
                                'status' => 'pending',
                            ]
                        );
                    } catch (QueryException) {
                        $row = CampaignRecipient::where('campaign_id', $campaignId)->where('recipient_key', $r['key'])->first();
                    }
                    // Retry only permanent failures; delivered/logged/uncertain rows are never resent.
                    if ($row && $row->wasRecentlyCreated === false && $row->status === 'failed') {
                        $row->update([
                            'status' => 'pending', 'error' => null, 'attempts' => 0,
                            'claimed_at' => null, 'claimed_by' => null,
                        ]);
                    }
                }
            });
        });

        $total = CampaignRecipient::where('campaign_id', $campaignId)->count();
        if ($total === 0) {
            Campaign::whereKey($campaignId)->update([
                'status' => 'failed', 'recipients_count' => 0, 'sent_count' => 0,
                'logged_count' => 0, 'failed_count' => 0, 'uncertain_count' => 0,
                'suppressed_count' => 0, 'sent_at' => now(),
            ]);

            return ['state' => 'no_recipients', 'message' => 'هیچ گیرنده واجد شرایطی (با رضایت بازاریابی) برای این کمپین یافت نشد.', 'count' => 0];
        }

        Campaign::whereKey($campaignId)->where('status', 'preparing')->update([
            'status' => 'queued', 'recipients_count' => $total,
        ]);

        // Durable dispatch: recovery re-dispatches when this line never runs.
        ProcessCampaignRecipients::dispatch($campaignId);

        return ['state' => 'queued', 'message' => '', 'count' => $total];
    }
}
