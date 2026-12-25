<?php

namespace App\Livewire\Admin;

use App\Livewire\Concerns\AuthorizesAdmin;
use App\Services\AuditService;
use App\Services\SettingsService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.admin')]
#[Title('ظاهر سایت')]
class Appearance extends Component
{
    use AuthorizesAdmin;

    public array $form = [];

    public function mount(SettingsService $settings): void
    {
        $this->authorizeAdmin('appearance.manage');
        foreach (SettingsService::APPEARANCE_KEYS as $key) {
            if ($key !== 'announcement_active') {
                $this->form[$key] = $settings->get($key, '');
            }
        }
        $this->form['announcement_active'] = (bool) $settings->get('announcement_active', true);
    }

    public function save(SettingsService $settings, AuditService $audit): void
    {
        $this->authorizeAdmin('appearance.manage');
        $this->resetErrorBag();
        $validated = $this->validate([
            'form.logo_text' => ['required', 'string', 'max:80'],
            'form.logo_english' => ['nullable', 'string', 'max:80'],
            'form.store_tagline' => ['nullable', 'string', 'max:190'],
            'form.theme_default' => ['required', 'in:light,dark,signature'],
            'form.color_light_primary' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'form.color_light_accent' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'form.color_light_bg' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'form.color_dark_primary' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'form.color_dark_bg' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'form.color_signature_primary' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'form.color_signature_bg' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'form.announcement_text' => ['nullable', 'string', 'max:255'],
            'form.announcement_active' => ['boolean'],
            'form.instagram' => ['nullable', 'url', 'max:255'],
            'form.telegram' => ['nullable', 'url', 'max:255'],
            'form.whatsapp' => ['nullable', 'url', 'max:255'],
            'form.pinterest' => ['nullable', 'url', 'max:255'],
            'form.seo_description' => ['nullable', 'string', 'max:500'],
        ], [
            'form.color_light_primary.regex' => 'کد رنگ باید به شکل #RRGGBB باشد.',
            'form.instagram.url' => 'نشانی شبکه اجتماعی باید با https:// شروع شود.',
        ]);

        $form = $validated['form'];
        $payload = [];
        foreach (SettingsService::APPEARANCE_KEYS as $key) {
            if (! array_key_exists($key, $form)) {
                continue;
            }
            $payload[$key] = $key === 'announcement_active' ? (bool) $form[$key] : $form[$key];
        }
        $settings->setMany($payload);
        $audit->log('appearance.update');
        $this->dispatch('toast', message: 'تنظیمات ظاهری ذخیره شد.', type: 'success');
        $this->redirect(request()->header('Referer') ?: route('admin.appearance'));
    }

    public function render()
    {
        $this->authorizeAdmin('appearance.manage');

        return view('livewire.admin.appearance');
    }
}
