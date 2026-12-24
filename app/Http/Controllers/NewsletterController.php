<?php

namespace App\Http\Controllers;

use App\Models\NewsletterSubscriber;

class NewsletterController extends Controller
{
    public function unsubscribe(string $token)
    {
        $subscriber = NewsletterSubscriber::where('token', $token)->first();
        $ok = false;
        if ($subscriber && $token !== '') {
            $subscriber->update(['is_active' => false]);
            $ok = true;
        }

        return $this->layout('store.newsletter-unsubscribed', compact('ok'), [
            'title' => 'لغو عضویت خبرنامه | '.setting('store_name', 'الی گالری'),
        ]);
    }
}
