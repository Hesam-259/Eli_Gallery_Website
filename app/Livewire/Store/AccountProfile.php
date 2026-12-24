<?php

namespace App\Livewire\Store;

use App\Support\Persian;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.store')]
class AccountProfile extends Component
{
    public string $name = '';

    public string $email = '';

    public string $firstName = '';

    public string $lastName = '';

    public string $nationalCode = '';

    public string $birthDate = '';

    public string $gender = '';

    public bool $marketingOptIn = false;

    public function mount(): void
    {
        $user = auth()->user()->load('profile');
        $profile = $user->ensureProfile();
        $this->name = (string) $user->name;
        $this->email = (string) $user->email;
        $this->firstName = (string) $profile->first_name;
        $this->lastName = (string) $profile->last_name;
        $this->nationalCode = (string) $profile->national_code;
        $this->birthDate = $profile->birth_date?->format('Y-m-d') ?? '';
        $this->gender = (string) $profile->gender;
        $this->marketingOptIn = (bool) $profile->marketing_opt_in;
    }

    public function save(): void
    {
        $user = auth()->user();
        $data = $this->validate([
            'name' => ['required', 'string', 'min:3', 'max:100'],
            'email' => ['nullable', 'email', 'max:190', Rule::unique('users', 'email')->ignore($user->id)],
            'firstName' => ['nullable', 'string', 'max:80'],
            'lastName' => ['nullable', 'string', 'max:80'],
            'nationalCode' => ['nullable', 'string', 'max:10'],
            'birthDate' => ['nullable', 'date', 'before:today'],
            'gender' => ['nullable', Rule::in(['female', 'male', 'none'])],
            'marketingOptIn' => ['boolean'],
        ]);

        $user->update(['name' => $data['name'], 'email' => $data['email'] ?: null]);
        $profile = $user->ensureProfile();
        $profile->update([
            'first_name' => $data['firstName'] ?: null,
            'last_name' => $data['lastName'] ?: null,
            'national_code' => $data['nationalCode'] ? Persian::toLatinDigits($data['nationalCode']) : null,
            'birth_date' => $data['birthDate'] ?: null,
            'gender' => $data['gender'] ?: null,
            'marketing_opt_in' => (bool) ($data['marketingOptIn'] ?? false),
        ]);
        $this->dispatch('toast', message: 'اطلاعات حساب ذخیره شد.', type: 'success');
    }

    public function render()
    {
        return view('livewire.store.account-profile')->title('پروفایل | '.setting('store_name', 'الی گالری'));
    }
}
