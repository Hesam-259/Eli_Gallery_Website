<?php

namespace App\Livewire\Store;

use App\Models\NewsletterSubscriber;
use Livewire\Component;

class NewsletterForm extends Component
{
    public string $email = '';

    public function subscribe(): void
    {
        $data = $this->validate(['email' => ['required', 'email', 'max:190']], ['email.required' => 'ایمیل خود را وارد کنید.', 'email.email' => 'ایمیل معتبر نیست.']);
        // Store only a SHA-256 hash of a high-entropy token. Plaintext tokens
        // are issued per campaign recipient, so the subscriber row never needs
        // to keep a recoverable secret.
        $token = bin2hex(random_bytes(32));
        NewsletterSubscriber::updateOrCreate(
            ['email' => mb_strtolower($data['email'])],
            ['is_active' => true, 'token' => null, 'token_hash' => hash('sha256', $token), 'subscribed_at' => now()]
        );
        $this->email = '';
        $this->dispatch('toast', message: 'عضویت شما در خبرنامه ثبت شد.', type: 'success');
    }

    public function render()
    {
        return view('livewire.store.newsletter-form');
    }
}
