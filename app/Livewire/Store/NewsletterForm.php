<?php

namespace App\Livewire\Store;

use App\Models\NewsletterSubscriber;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Component;

class NewsletterForm extends Component
{
    public string $email = '';

    /** Honeypot: real users never fill this hidden field. */
    public string $website = '';

    public function subscribe(): void
    {
        // Bot trap: pretend success without storing anything or sending mail.
        if (trim($this->website) !== '') {
            $this->email = '';
            $this->website = '';
            $this->dispatch('toast', message: 'لطفا ایمیل خود را بررسی کنید.', type: 'info');

            return;
        }

        $data = $this->validate(['email' => ['required', 'email', 'max:190']], ['email.required' => 'ایمیل خود را وارد کنید.', 'email.email' => 'ایمیل معتبر نیست.']);
        $email = mb_strtolower(trim($data['email']));
        $ip = request()->ip() ?: 'unknown';

        $ipKey = 'newsletter-ip:'.sha1($ip);
        $emailKey = 'newsletter-email:'.sha1($email);
        if (RateLimiter::tooManyAttempts($ipKey, 10, 3600) || RateLimiter::tooManyAttempts($emailKey, 3, 3600)) {
            $this->addError('email', 'تعداد درخواست‌ها زیاد است؛ لطفا کمی بعد دوباره تلاش کنید.');

            return;
        }
        RateLimiter::hit($ipKey, 3600);
        RateLimiter::hit($emailKey, 3600);

        // Double opt-in: a form request never activates (or reactivates) a
        // subscription. Only the owner of the mailbox can confirm with the
        // single-use token that we send by email.
        $token = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $token);

        $existing = NewsletterSubscriber::whereRaw('LOWER(email) = ?', [$email])->first();
        if ($existing && $existing->isConfirmed()) {
            // Already confirmed: do not reveal status and do not resend tokens.
            $this->email = '';
            $this->website = '';
            $this->dispatch('toast', message: 'اگر این ایمیل عضو خبرنامه نباشد، لینک تایید برای آن ارسال می‌شود.', type: 'info');

            return;
        }

        $payload = [
            'email' => $email,
            'status' => NewsletterSubscriber::STATUS_PENDING,
            'is_active' => false,
            'token' => null,
            'confirmation_token_hash' => $tokenHash,
            'confirmation_expires_at' => now()->addDay(),
            'confirmed_at' => null,
            'unsubscribed_at' => null,
            'subscribed_at' => now(),
        ];

        try {
            if ($existing) {
                $existing->forceFill($payload)->save();
            } else {
                NewsletterSubscriber::create($payload + ['token_hash' => null]);
            }
        } catch (QueryException) {
            // Two concurrent requests for the same email: the unique index keeps
            // one row; update that row with the latest confirmation token.
            DB::transaction(function () use ($email, $payload) {
                $row = NewsletterSubscriber::whereRaw('LOWER(email) = ?', [$email])->lockForUpdate()->first();
                if ($row && ! $row->isConfirmed()) {
                    $row->forceFill($payload)->save();
                }
            });
        }

        $link = route('newsletter.confirm', ['token' => $token]);
        try {
            Mail::raw(
                "سلام،\n\nبرای تایید عضویت خود در خبرنامه الی گالری روی لینک زیر بزنید (اعتبار ۲۴ ساعت، یک بار مصرف):\n{$link}\n\nاگر شما این درخواست را نداده‌اید، این ایمیل را نادیده بگیرید.",
                function ($message) use ($email) {
                    $message->to($email)->subject('تایید عضویت در خبرنامه الی گالری');
                }
            );
        } catch (\Throwable) {
            // Do not expose transport details; the user can request again later.
            Log::warning('Newsletter confirmation email could not be handed to the mail transport.', ['email_hash' => sha1($email)]);
        }

        Log::info('Newsletter subscribe requested (pending confirmation).', ['email_hash' => sha1($email), 'ip' => substr($ip, 0, 45)]);

        $this->email = '';
        $this->website = '';
        $this->dispatch('toast', message: 'ایمیل تایید برای شما ارسال شد. برای فعال‌شدن عضویت، لینک داخل ایمیل را تایید کنید.', type: 'success');
    }

    public function render()
    {
        return view('livewire.store.newsletter-form');
    }
}
