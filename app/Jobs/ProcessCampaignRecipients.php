<?php

namespace App\Jobs;

use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\NewsletterSubscriber;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\Sms\SmsManager;
use App\Support\Persian;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * Sends campaign messages in small chunks so shared hosting execution limits
 * are respected. Recipients are claimed atomically (pending -> processing) with
 * a lease, attempt counter and worker id before any external delivery.
 *
 * Honest recipient states:
 *   pending    = not attempted yet
 *   processing = claimed by a worker (lease LEASE_MINUTES)
 *   sent       = in-app notification stored / SMS accepted by a real provider
 *   accepted   = handed to a real SMTP transport (final inbox delivery not guaranteed)
 *   logged     = log/array driver only wrote to logs (NOT delivered)
 *   failed     = permanent delivery failure (admin may retry)
 *   uncertain  = worker died or output unknown; never resent automatically because
 *                the current SMS/SMTP providers do not support idempotency keys.
 */
class ProcessCampaignRecipients implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 120;

    public int $backoff = 60;

    public const CHUNK = 10;

    public const LEASE_MINUTES = 15;

    public const MAX_ATTEMPTS = 3;

    public function __construct(public int $campaignId) {}

    public function handle(SmsManager $sms): void
    {
        $campaign = Campaign::find($this->campaignId);
        if (! $campaign || in_array($campaign->status, ['draft', 'preparing', 'sent', 'partial', 'failed', 'logged'], true)) {
            return;
        }
        $worker = $this->workerId();
        $isSync = config('queue.default') === 'sync';
        $currentJobId = $this->job ? (int) $this->job->getJobId() : null;

        // Lease recovery: a worker crash leaves a recipient in processing. The
        // delivery outcome is unknown and providers have no idempotency key, so
        // move it to uncertain and never blindly resend it.
        CampaignRecipient::where('campaign_id', $campaign->id)
            ->where('status', 'processing')
            ->where('claimed_at', '<', now()->subMinutes(self::LEASE_MINUTES))
            ->update([
                'status' => 'uncertain',
                'error' => 'پردازش کارگر قطع شد و نتیجه ارسال نامشخص است؛ برای جلوگیری از ارسال تکراری دوباره ارسال نشد.',
                'sent_at' => now(),
                'updated_at' => now(),
            ]);

        if ($campaign->status === 'queued') {
            $campaign->update(['status' => 'processing']);
        }

        do {
            $batch = CampaignRecipient::where('campaign_id', $campaign->id)
                ->where('status', 'pending')->orderBy('id')->limit(self::CHUNK)->get();
            if ($batch->isEmpty()) {
                break;
            }
            foreach ($batch as $recipient) {
                if (! $this->claim($recipient->id, $worker)) {
                    // Another worker claimed it first: skip, never double-send.
                    continue;
                }
                $recipient = CampaignRecipient::find($recipient->id);
                if (! $recipient) {
                    continue;
                }
                try {
                    $this->deliver($campaign, $recipient, $sms, $worker);
                } catch (\Throwable $e) {
                    if (! $isSync && $this->isTransient($e) && (int) $recipient->attempts < self::MAX_ATTEMPTS) {
                        // Transient failure: release the claim and let the queue
                        // worker retry this job up to tries/MAX_ATTEMPTS.
                        CampaignRecipient::whereKey($recipient->id)->where('status', 'processing')
                            ->where('claimed_by', $worker)
                            ->update([
                                'status' => 'pending', 'claimed_at' => null, 'claimed_by' => null,
                                'error' => mb_substr($e->getMessage(), 0, 250), 'updated_at' => now(),
                            ]);
                        $this->refreshCounts($campaign);
                        throw $e;
                    }
                    // Permanent failure (or sync run): mark failed, admin can retry later.
                    CampaignRecipient::whereKey($recipient->id)->where('status', 'processing')
                        ->where('claimed_by', $worker)
                        ->update([
                            'status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 250),
                            'sent_at' => now(), 'updated_at' => now(),
                        ]);
                }
            }
            $this->refreshCounts($campaign);

            $remaining = CampaignRecipient::where('campaign_id', $campaign->id)->where('status', 'pending')->exists();
            if ($remaining && ! $isSync) {
                // Let the database queue worker continue with the next chunk.
                // Avoid piling duplicate jobs while one is already waiting.
                if (! self::hasQueuedJob($campaign->id, $currentJobId)) {
                    Cache::lock('campaign-next-chunk:'.$campaign->id, 10)->get(function () use ($campaign, $currentJobId) {
                        if (! self::hasQueuedJob($campaign->id, $currentJobId)) {
                            self::dispatch($campaign->id);
                        }
                    });
                }

                return;
            }
        } while ($remaining && $isSync);

        $this->refreshCounts($campaign);
        $this->finalize($campaign);
    }

    /**
     * Atomically claim one pending recipient. Returns true only for the single
     * worker whose conditional UPDATE changed the row.
     */
    public function claim(int $recipientId, string $worker): bool
    {
        $affected = CampaignRecipient::whereKey($recipientId)->where('status', 'pending')->update([
            'status' => 'processing',
            'claimed_at' => now(),
            'claimed_by' => $worker,
            'attempts' => DB::raw('attempts + 1'),
            'updated_at' => now(),
        ]);

        return $affected === 1;
    }

    /**
     * True when a database queue job for this campaign is already waiting OR
     * reserved by a worker. The currently executing job can be excluded so the
     * worker still dispatches the next chunk after finishing its own batch.
     */
    public static function hasQueuedJob(int $campaignId, ?int $exceptJobId = null): bool
    {
        if (config('queue.default') !== 'database') {
            return false;
        }
        $table = config('queue.connections.database.table', 'jobs');
        if (! DB::getSchemaBuilder()->hasTable($table)) {
            return false;
        }

        return DB::table($table)
            ->when($exceptJobId, fn ($q) => $q->where('id', '!=', $exceptJobId))
            ->where('payload', 'like', '%campaignId%i:'.$campaignId.';%')
            ->exists();
    }

    protected function isTransient(\Throwable $e): bool
    {
        return $e instanceof ConnectionException || $e instanceof TransportExceptionInterface;
    }

    private function workerId(): string
    {
        return (gethostname() ?: 'worker').':'.getmypid().':'.substr(md5((string) microtime(true)), 0, 6);
    }

    /**
     * Re-check consent from the database immediately before delivery. Consent
     * may have been revoked after the recipient list was built.
     */
    private function suppressionReason(Campaign $campaign, CampaignRecipient $recipient): ?string
    {
        if ($campaign->channel === 'sms') {
            $mobile = Persian::mobile($recipient->mobile);
            if (! $mobile) {
                return 'شماره موبایل معتبر نیست.';
            }
            // Fail closed: an SMS recipient without a linked customer record
            // has no provable marketing consent and must never be sent to.
            if (! $recipient->user_id) {
                return 'رضایت بازاریابی برای این گیرنده قابل اثبات نیست.';
            }
            $user = User::with('profile')->find($recipient->user_id);
            if (! $user || ! $user->is_active) {
                return 'حساب مشتری فعال نیست.';
            }
            if (! $user->profile || ! $user->profile->marketing_opt_in) {
                return 'رضایت بازاریابی پیش از ارسال لغو شده است.';
            }

            return null;
        }

        if ($campaign->channel === 'email') {
            if (blank($recipient->email) || ! filter_var($recipient->email, FILTER_VALIDATE_EMAIL)) {
                return 'ایمیل معتبر نیست.';
            }
            $subscriber = NewsletterSubscriber::whereRaw('LOWER(email) = ?', [mb_strtolower($recipient->email)])->first();
            if (! $subscriber || ! $subscriber->isConfirmed()) {
                return 'عضویت خبرنامه پیش از ارسال لغو یا تاییدنشده است.';
            }

            return null;
        }

        return null;
    }

    /**
     * Transport failures that happen before the server accepts the message
     * (connect/DNS/auth) are safe to retry. Anything ambiguous after DATA
     * (timeouts, broken pipe, unexpected response) must not be resent blindly.
     */
    private function isPreAcceptTransportFailure(\Throwable $e): bool
    {
        $message = $e->getMessage();
        foreach (['Connection could not be established', 'Connection refused', 'Failed to authenticate', 'Could not connect', 'No route to host', 'getaddrinfo', 'php_network_getaddresses', 'Unknown host'] as $needle) {
            if (stripos($message, $needle) !== false) {
                return true;
            }
        }

        return false;
    }

    private function deliver(Campaign $campaign, CampaignRecipient $recipient, SmsManager $sms, string $worker): void
    {
        $status = 'failed';
        $error = null;

        $suppressed = $this->suppressionReason($campaign, $recipient);
        if ($suppressed !== null) {
            $status = 'suppressed';
            $error = mb_substr($suppressed, 0, 250);
            CampaignRecipient::whereKey($recipient->id)->where('status', 'processing')
                ->where('claimed_by', $worker)
                ->update([
                    'status' => $status,
                    'error' => $error,
                    'sent_at' => null,
                    'updated_at' => now(),
                ]);

            return;
        }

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
                $result = $sms->driver()->send($recipient->mobile, ($campaign->subject ? $campaign->subject.' - ' : '').$campaign->body);
                if ($result->isAccepted()) {
                    $status = 'sent';
                } elseif ($result->isUncertain()) {
                    // The provider may have delivered the message. Never resend automatically.
                    $status = 'uncertain';
                    $error = 'نتیجه ارسال نامشخص است: '.mb_substr((string) $result->reason, 0, 200);
                } else {
                    $status = 'failed';
                    $error = 'ارسال پیامک رد شد: '.mb_substr((string) $result->reason, 0, 200);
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
                $unsubscribe = $recipient->unsubscribe_token
                    ? route('newsletter.unsubscribe', $recipient->unsubscribe_token)
                    : null;
                if ($unsubscribe) {
                    $body .= "\n\n---\nلغو عضویت از خبرنامه: ".$unsubscribe;
                }
                try {
                    Mail::raw($body, function ($message) use ($recipient, $campaign, $unsubscribe) {
                        $message->to($recipient->email)->subject($campaign->subject ?: $campaign->name);
                        if ($unsubscribe) {
                            $message->getHeaders()->addTextHeader('List-Unsubscribe', '<'.$unsubscribe.'>');
                            $message->getHeaders()->addTextHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
                        }
                    });
                    // Accepted by the configured transport; final inbox delivery is not guaranteed.
                    $status = 'accepted';
                } catch (TransportExceptionInterface $e) {
                    if ($this->isPreAcceptTransportFailure($e)) {
                        // Definite pre-send failure: nothing was accepted by the server.
                        throw $e;
                    }
                    // SMTP/Socket timeout or broken connection after DATA: the server
                    // may have accepted the message. Never resend automatically.
                    $status = 'uncertain';
                    $error = 'نتیجه ارسال ایمیل نامشخص است و برای جلوگیری از ارسال تکراری دوباره ارسال نشد.';
                }
            }
        }

        // Only update the row if this worker still owns the claim. A stale worker
        // must never overwrite a newer lease recovery state.
        CampaignRecipient::whereKey($recipient->id)->where('status', 'processing')
            ->where('claimed_by', $worker)
            ->update([
                'status' => $status,
                'error' => $error,
                'sent_at' => now(),
                'updated_at' => now(),
            ]);
    }

    private function refreshCounts(Campaign $campaign): void
    {
        $counts = CampaignRecipient::where('campaign_id', $campaign->id)
            ->selectRaw("SUM(CASE WHEN status IN ('sent','accepted') THEN 1 ELSE 0 END) as delivered, SUM(CASE WHEN status = 'logged' THEN 1 ELSE 0 END) as logged, SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed, SUM(CASE WHEN status = 'uncertain' THEN 1 ELSE 0 END) as uncertain, SUM(CASE WHEN status = 'suppressed' THEN 1 ELSE 0 END) as suppressed")
            ->first();
        $campaign->update([
            'recipients_count' => CampaignRecipient::where('campaign_id', $campaign->id)->count(),
            'sent_count' => (int) ($counts->delivered ?? 0),
            'logged_count' => (int) ($counts->logged ?? 0),
            'failed_count' => (int) ($counts->failed ?? 0),
            'uncertain_count' => (int) ($counts->uncertain ?? 0),
            'suppressed_count' => (int) ($counts->suppressed ?? 0),
        ]);
    }

    /**
     * Aggregate status is never "sent" when any recipient failed, was only
     * logged, or has an uncertain outcome.
     */
    private function finalize(Campaign $campaign): void
    {
        DB::transaction(function () use ($campaign) {
            $fresh = Campaign::whereKey($campaign->id)->lockForUpdate()->first();
            if (! $fresh || in_array($fresh->status, ['draft', 'sent', 'partial', 'failed', 'logged'], true)) {
                return;
            }

            // Recover expired leases inside the same lock so a dead worker
            // cannot leave a campaign stuck in processing forever.
            CampaignRecipient::where('campaign_id', $fresh->id)
                ->where('status', 'processing')
                ->where('claimed_at', '<', now()->subMinutes(self::LEASE_MINUTES))
                ->update([
                    'status' => 'uncertain',
                    'error' => 'پردازش کارگر قطع شد و نتیجه ارسال نامشخص است؛ برای جلوگیری از ارسال تکراری دوباره ارسال نشد.',
                    'sent_at' => now(),
                    'updated_at' => now(),
                ]);

            // Never finalize while another worker still owns an active claim or
            // pending work remains. Keep the campaign in processing.
            $active = CampaignRecipient::where('campaign_id', $fresh->id)
                ->whereIn('status', ['pending', 'processing'])->exists();
            if ($active) {
                if ($fresh->status === 'queued') {
                    $fresh->update(['status' => 'processing']);
                }

                return;
            }

            $counts = CampaignRecipient::where('campaign_id', $fresh->id)
                ->selectRaw("SUM(CASE WHEN status IN ('sent','accepted') THEN 1 ELSE 0 END) as delivered, SUM(CASE WHEN status = 'logged' THEN 1 ELSE 0 END) as logged, SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed, SUM(CASE WHEN status = 'uncertain' THEN 1 ELSE 0 END) as uncertain, SUM(CASE WHEN status = 'suppressed' THEN 1 ELSE 0 END) as suppressed, COUNT(*) as total")
                ->first();
            $delivered = (int) ($counts->delivered ?? 0);
            $logged = (int) ($counts->logged ?? 0);
            $failed = (int) ($counts->failed ?? 0);
            $uncertain = (int) ($counts->uncertain ?? 0);
            $suppressed = (int) ($counts->suppressed ?? 0);
            $total = (int) ($counts->total ?? 0);

            $status = match (true) {
                $total === 0 => 'failed',
                $delivered > 0 && ($failed + $uncertain + $logged + $suppressed) === 0 => 'sent',
                $delivered === 0 && $logged > 0 && ($failed + $uncertain + $suppressed) === 0 => 'logged',
                $delivered > 0 || $logged > 0 => 'partial',
                default => 'failed',
            };

            $fresh->update([
                'recipients_count' => $total,
                'sent_count' => $delivered,
                'logged_count' => $logged,
                'failed_count' => $failed,
                'uncertain_count' => $uncertain,
                'suppressed_count' => $suppressed,
                'status' => $status,
                'sent_at' => now(),
            ]);
        });
    }
}
