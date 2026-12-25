<?php

namespace App\Http\Controllers;

use App\Models\CampaignRecipient;
use App\Models\NewsletterSubscriber;
use Illuminate\Http\Request;

class NewsletterController extends Controller
{
    /**
     * GET only shows the confirmation page. Link scanners and mail security
     * gateways pre-fetch GET links, so GET must never change subscription state.
     */
    public function unsubscribe(string $token)
    {
        $subscriber = $this->findSubscriber($token);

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
     */
    public function confirmUnsubscribe(Request $request, string $token)
    {
        $subscriber = $this->findSubscriber($token);
        $ok = false;
        if ($subscriber) {
            if ($subscriber->is_active) {
                $subscriber->update(['is_active' => false]);
            }
            $ok = true;
        }

        return $this->layout('store.newsletter-unsubscribed', compact('ok'), [
            'title' => 'لغو عضویت خبرنامه | '.setting('store_name', 'الی گالری'),
        ]);
    }

    private function findSubscriber(string $token): ?NewsletterSubscriber
    {
        if ($token === '' || strlen($token) > 128 || ! preg_match('/^[A-Za-z0-9]+$/', $token)) {
            return null;
        }

        $hash = hash('sha256', $token);
        $subscriber = NewsletterSubscriber::where('token_hash', $hash)->first();

        if (! $subscriber) {
            // Legacy plaintext tokens issued by v1.0.3 and older releases.
            $subscriber = NewsletterSubscriber::where('token', $token)->first();
            if ($subscriber && blank($subscriber->token_hash)) {
                $subscriber->forceFill(['token_hash' => $hash])->saveQuietly();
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
}
