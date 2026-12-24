<?php

namespace App\Jobs;

use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\UserNotification;
use App\Services\Sms\SmsManager;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;

/**
 * Sends campaign messages in small chunks so shared hosting execution limits
 * are respected. Uses the configured queue (database queue on production) and
 * tracks recipient-level delivery states honestly:
 *   sent     = in-app notification stored
 *   accepted = handed to a real SMTP transport
 *   logged   = mail/SMS driver only wrote to logs (NOT delivered)
 *   failed   = delivery attempt failed
 */
class ProcessCampaignRecipients implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public const CHUNK = 50;

    public function __construct(public int $campaignId)
    {
    }

    public function handle(SmsManager $sms): void
    {
        $campaign = Campaign::find($this->campaignId);
        if (! $campaign) {
            return;
        }
        if (in_array($campaign->status, ['sent'], true)) {
            return;
        }

        $isSync = config('queue.default') === 'sync';

        do {
            $batch = CampaignRecipient::where('campaign_id', $campaign->id)
                ->where('status', 'pending')->orderBy('id')->limit(self::CHUNK)->get();
            if ($batch->isEmpty()) {
                break;
            }
            foreach ($batch as $recipient) {
                $this->deliver($campaign, $recipient, $sms);
            }
            $this->refreshCounts($campaign);

            $remaining = CampaignRecipient::where('campaign_id', $campaign->id)->where('status', 'pending')->exists();
            if ($remaining && ! $isSync) {
                // Let the database queue worker continue with the next chunk.
                self::dispatch($campaign->id);

                return;
            }
        } while ($remaining && $isSync);

        $this->refreshCounts($campaign);
        $fresh = $campaign->fresh();
        $delivered = (int) $fresh->sent_count;
        $logged = (int) $fresh->logged_count;
        $failed = (int) $fresh->failed_count;

        $status = $delivered > 0 ? 'sent' : ($logged > 0 ? 'logged' : ($failed > 0 ? 'failed' : 'failed'));
        $campaign->update([
            'status' => $status,
            'recipients_count' => CampaignRecipient::where('campaign_id', $campaign->id)->count(),
            'sent_count' => $delivered,
            'logged_count' => $logged,
            'failed_count' => $failed,
            'sent_at' => now(),
        ]);
    }

    private function deliver(Campaign $campaign, CampaignRecipient $recipient, SmsManager $sms): void
    {
        $status = 'failed';
        $error = null;
        try {
            if ($campaign->channel === 'in_app') {
                if (! $recipient->user_id) {
                    $error = 'کاربر یافت نشد.';
                } else {
                    UserNotification::create([
                        'user_id' => $recipient->user_id,
                        'title' => $campaign->subject ?: $campaign->name,
                        'body' => $campaign->body,
                        'channel' => 'in_app',
                        'status' => 'sent',
                    ]);
                    $status = 'sent';
                }
            } elseif ($campaign->channel === 'sms') {
                $driver = config('eli.sms.driver');
                if (blank($recipient->mobile)) {
                    $error = 'شماره موبایل ثبت نشده است.';
                } elseif (in_array($driver, ['log', 'array'], true)) {
                    // Report honestly: the log driver did not deliver anything.
                    $status = 'logged';
                    $error = 'درایور پیامک آزمایشی است و پیامک واقعی ارسال نشد.';
                } else {
                    $ok = $sms->driver()->send($recipient->mobile, ($campaign->subject ? $campaign->subject.' - ' : '').$campaign->body);
                    $status = $ok ? 'sent' : 'failed';
                    if (! $ok) {
                        $error = 'ارسال پیامک ناموفق بود.';
                    }
                }
            } elseif ($campaign->channel === 'email') {
                if (blank($recipient->email)) {
                    $error = 'ایمیل ثبت نشده است.';
                } elseif (config('mail.default') === 'log') {
                    $status = 'logged';
                    $error = 'درایور ایمیل log است و ایمیل واقعا تحویل داده نشد.';
                } else {
                    $body = $campaign->body;
                    if ($recipient->unsubscribe_token) {
                        $body .= "\n\n---\nلغو عضویت از خبرنامه: ".route('newsletter.unsubscribe', $recipient->unsubscribe_token);
                    }
                    Mail::raw($body, function ($message) use ($recipient, $campaign) {
                        $message->to($recipient->email)->subject($campaign->subject ?: $campaign->name);
                    });
                    // Accepted by the configured transport; final inbox delivery is not guaranteed.
                    $status = 'accepted';
                }
            }
        } catch (\Throwable $e) {
            $status = 'failed';
            $error = mb_substr($e->getMessage(), 0, 250);
        }

        $recipient->update([
            'status' => $status,
            'error' => $error,
            'sent_at' => now(),
        ]);
    }

    private function refreshCounts(Campaign $campaign): void
    {
        $counts = CampaignRecipient::where('campaign_id', $campaign->id)
            ->selectRaw("SUM(CASE WHEN status IN ('sent','accepted') THEN 1 ELSE 0 END) as delivered, SUM(CASE WHEN status = 'logged' THEN 1 ELSE 0 END) as logged, SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed")
            ->first();
        $campaign->update([
            'recipients_count' => CampaignRecipient::where('campaign_id', $campaign->id)->count(),
            'sent_count' => (int) ($counts->delivered ?? 0),
            'logged_count' => (int) ($counts->logged ?? 0),
            'failed_count' => (int) ($counts->failed ?? 0),
        ]);
    }
}
