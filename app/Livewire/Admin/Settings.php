<?php

namespace App\Livewire\Admin;

use App\Livewire\Concerns\AuthorizesAdmin;
use App\Services\AuditService;
use App\Services\SettingsService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.admin')]
#[Title('تنظیمات فروشگاه')]
class Settings extends Component
{
    use AuthorizesAdmin;

    public array $form = [];

    private const NUMERIC_KEYS = [
        'low_stock_threshold', 'loyalty_points_per_toman', 'loyalty_point_value_toman',
        'loyalty_min_redeem_points', 'loyalty_points_expiry_days', 'referral_reward_points',
        'referral_referee_points', 'review_edit_days', 'return_window_days',
    ];

    public function mount(SettingsService $settings): void
    {
        foreach (SettingsService::STORE_KEYS as $key) {
            if (! in_array($key, ['loyalty_enabled', 'store_closed'], true)) {
                $this->form[$key] = $settings->get($key, '');
            }
        }
        $this->form['loyalty_enabled'] = (bool) $settings->get('loyalty_enabled', true);
        $this->form['store_closed'] = (bool) $settings->get('store_closed', false);
    }

    public function save(SettingsService $settings, AuditService $audit): void
    {
        $this->authorizeAdmin('settings.manage');
        $this->resetErrorBag();
        $validated = $this->validate([
            'form.store_name' => ['required', 'string', 'max:80'],
            'form.support_phone' => ['nullable', 'string', 'max:30'],
            'form.support_email' => ['nullable', 'email', 'max:190'],
            'form.support_hours' => ['nullable', 'string', 'max:100'],
            'form.store_address' => ['nullable', 'string', 'max:255'],
            'form.currency_label' => ['required', 'string', 'max:20'],
            'form.digit_style' => ['required', 'in:fa,en'],
            'form.low_stock_threshold' => ['required', 'integer', 'min:0', 'max:1000'],
            'form.loyalty_points_per_toman' => ['required', 'integer', 'min:1000', 'max:100000000'],
            'form.loyalty_point_value_toman' => ['required', 'integer', 'min:1', 'max:1000000'],
            'form.loyalty_min_redeem_points' => ['required', 'integer', 'min:1', 'max:1000000'],
            'form.loyalty_points_expiry_days' => ['required', 'integer', 'min:0', 'max:3650'],
            'form.referral_reward_points' => ['required', 'integer', 'min:0', 'max:1000000'],
            'form.referral_referee_points' => ['required', 'integer', 'min:0', 'max:1000000'],
            'form.review_edit_days' => ['required', 'integer', 'min:0', 'max:365'],
            'form.return_window_days' => ['required', 'integer', 'min:0', 'max:365'],
            'form.maintenance_message' => ['nullable', 'string', 'max:500'],
            'form.google_verification' => ['nullable', 'string', 'max:100'],
            'form.loyalty_enabled' => ['boolean'],
            'form.store_closed' => ['boolean'],
        ]);

        $form = $validated['form'];
        $payload = [];
        foreach (SettingsService::STORE_KEYS as $key) {
            if (! array_key_exists($key, $form)) {
                continue;
            }
            $value = $form[$key];
            if (in_array($key, ['loyalty_enabled', 'store_closed'], true)) {
                $value = (bool) $value;
            } elseif (in_array($key, self::NUMERIC_KEYS, true)) {
                $value = (int) $value;
            }
            $payload[$key] = $value;
        }
        $settings->setMany($payload);
        $audit->log('settings.update');
        $this->dispatch('toast', message: 'تنظیمات ذخیره شد.', type: 'success');
    }

    public function render(SettingsService $settings)
    {
        $status = [
            'sms_driver' => config('eli.sms.driver'),
            'sms_ready' => ! in_array(config('eli.sms.driver'), ['log', 'array'], true) && (config('eli.sms.kavenegar.api_key') || config('eli.sms.farazsms.api_key')),
            'mail_driver' => config('mail.default'),
            'payment_driver' => config('eli.payment.driver'),
            'payment_test_mode' => (bool) config('eli.payment.test_mode'),
            'session_driver' => config('session.driver'),
            'cache_store' => config('cache.default'),
            'queue' => config('queue.default'),
            'app_env' => app()->environment(),
            'app_debug' => (bool) config('app.debug'),
            'https' => str_starts_with((string) config('app.url'), 'https://'),
            'php' => PHP_VERSION,
            'installed' => file_exists(storage_path('app/installed.lock')),
        ];

        return view('livewire.admin.settings', compact('status'));
    }
}
