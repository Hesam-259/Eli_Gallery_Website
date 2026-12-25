<?php

namespace App\Http\Controllers;

use App\Models\CampaignRecipient;
use App\Models\NewsletterSubscriber;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class NewsletterController extends Controller
{
    /**
     * GET shows the confirmation form only. Link scanners and mail security
     * gateways pre-fetch GET links, so GET never changes subscription state.
     */
    public function confirmForm(string $token)
    {
        $subscriber = $this->findByConfirmationToken($token);
        $valid = $subscriber !== null && $subscriber->status === NewsletterSubscriber::STATUS_PENDING
            && $subscriber->confirmation_expires_at && $subscriber->confirmation_expires_at->isFuture();

        return $this->layout('store.newsletter-confirm', [
            'ok' => $valid,
            'expired' => $subscriber !== null && $subscriber->confirmation_expires_at && $subscriber->confirmation_expires_at->isPast(),
            'token' => $token,
        ], [
            'title' => 'تایید عضویت خبرنامه | '.setting('store_name', 'الی گالری'),
        ]);
    }

    /**
     * POST confirms the subscription with a single-use, expiring token.
     * The token is consumed on first successful use.
     */
    public function confirm(Request $request, string $token)
    {
        $subscriber = $this->findByConfirmationToken($token);
        $ok = false;

        if ($subscriber && $subscriber->status === NewsletterSubscriber::STATUS_PENDING) {
            if ($subscriber->confirmation_expires_at && $subscriber->confirmation_expires_at->isFuture()) {
                $subscriber->forceFill([
                    'status' => NewsletterSubscriber::STATUS_ACTIVE,
                    'is_active' => true,
                    'confirmed_at' => now(),
                    'confirmation_token_hash' => null,
                    'confirmation_expires_at' => null,
                    'unsubscribed_at' => null,
                ])->save();
                $ok = true;
                Log::info('Newsletter subscription confirmed.', ['subscriber_id' => $subscriber->id, 'ip' => substr((string) $request->ip(), 0, 45)]);
            } else {
                $subscriber->forceFill(['status' => NewsletterSubscriber::STATUS_EXPIRED, 'is_active' => false])->save();
                Log::info('Newsletter confirmation token expired.', ['subscriber_id' => $subscriber->id]);
            }
        }

        return $this->layout('store.newsletter-confirmed', compact('ok'), [
            'title' => 'تایید عضویت خبرنامه | '.setting('store_name', 'الی گالری'),
        ]);
    }

    /**
     * GET only shows the unsubscribe confirmation page.
     */
    public function unsubscribe(string $token)
    {
        $subscriber = $this->findUnsubscribeSubscriber($token);

        return $this->layout('store.newsletter-unsubscribe-confirm', [
            'ok' => (bool) $subscriber,
            'token' => $token,
        ], [
            'title' => 'لغو عضویت خبرنامه | '.setting('store_name', 'الی گالری'),
        ]);
    }

    /**
     * POST performs the idempotent unsubscribe. Supported both from the
     * confirmation form and RFC 8058 one-click List-Unsubscribe-Post.
     * Unsubscribe tokens can only deactivate; they can never confirm or
     * reactivate a subscription.
     */
    public function confirmUnsubscribe(Request $request, string $token)
    {
        $subscriber = $this->findUnsubscribeSubscriber($token);
        $ok = false;
        if ($subscriber) {
            if ($subscriber->is_active || $subscriber->status === NewsletterSubscriber::STATUS_ACTIVE || $subscriber->status === NewsletterSubscriber::STATUS_PENDING) {
                $subscriber->forceFill([
                    'is_active' => false,
                    'status' => NewsletterSubscriber::STATUS_UNSUBSCRIBED,
                    'unsubscribed_at' => now(),
                ])->save();
                Log::info('Newsletter unsubscribed.', ['subscriber_id' => $subscriber->id, 'ip' => substr((string) $request->ip(), 0, 45)]);
            }
            $ok = true;
        }

        return $this->layout('store.newsletter-unsubscribed', compact('ok'), [
            'title' => 'لغو عضویت خبرنامه | '.setting('store_name', 'الی گالری'),
        ]);
    }

    private function findByConfirmationToken(string $token): ?NewsletterSubscriber
    {
        if (! $this->validTokenShape($token)) {
            return null;
        }

        return NewsletterSubscriber::where('confirmation_token_hash', hash('sha256', $token))->first();
    }

    private function findUnsubscribeSubscriber(string $token): ?NewsletterSubscriber
    {
        if (! $this->validTokenShape($token)) {
            return null;
        }

        $hash = hash('sha256', $token);
        $subscriber = NewsletterSubscriber::where('token_hash', $hash)->first();

        if (! $subscriber) {
            // Legacy plaintext tokens issued by v1.0.3 and older releases.
            $subscriber = NewsletterSubscriber::where('token', $token)->first();
            if ($subscriber) {
                $subscriber->forceFill(['token_hash' => $hash, 'token' => null])->saveQuietly();
            }
        }

        if (! $subscriber) {
            // Per-recipient campaign tokens map back to the subscriber email.
            $recipient = CampaignRecipient::where('unsubscribe_token', $token)->first();
            if ($recipient && $recipient->email) {
                $subscriber = NewsletterSubscriber::whereRaw('LOWER(email) = ?', [mb_strtolower($recipient->email)])->first();
            }
        }

        return $subscriber;
    }

    private function validTokenShape(string $token): bool
    {
        return $token !== '' && strlen($token) <= 128 && preg_match('/^[A-Za-z0-9]+$/', $token) === 1;
    }
}
