<?php

namespace App\Livewire\Store;

use App\Models\Address;
use App\Support\Persian;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.store')]
class AccountAddresses extends Component
{
    public ?int $editingId = null;

    public bool $showForm = false;

    public array $form = [
        'title' => 'خانه', 'receiver_name' => '', 'receiver_mobile' => '', 'province' => 'تهران',
        'city' => '', 'postal_code' => '', 'address' => '', 'plate' => '', 'unit' => '',
    ];

    public static function provinces(): array
    {
        return Checkout::provinces();
    }

    public function create(): void
    {
        $this->resetErrorBag();
        $this->editingId = null;
        $user = auth()->user();
        $this->form = [
            'title' => 'خانه', 'receiver_name' => $user->displayName(), 'receiver_mobile' => (string) $user->mobile, 'province' => 'تهران',
            'city' => '', 'postal_code' => '', 'address' => '', 'plate' => '', 'unit' => '',
        ];
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $address = Address::where('user_id', auth()->id())->findOrFail($id);
        $this->editingId = $address->id;
        $this->form = $address->only(array_keys($this->form));
        $this->showForm = true;
        $this->resetErrorBag();
    }

    public function save(): void
    {
        $data = $this->validate([
            'form.title' => ['required', 'string', 'max:60'],
            'form.receiver_name' => ['required', 'string', 'max:100'],
            'form.receiver_mobile' => ['required', 'string', 'max:20'],
            'form.province' => ['required', 'string', 'max:80'],
            'form.city' => ['required', 'string', 'max:80'],
            'form.postal_code' => ['nullable', 'string', 'max:12'],
            'form.address' => ['required', 'string', 'min:10', 'max:500'],
            'form.plate' => ['nullable', 'string', 'max:20'],
            'form.unit' => ['nullable', 'string', 'max:20'],
        ]);
        $mobile = Persian::mobile($data['form']['receiver_mobile']);
        if (! $mobile) {
            $this->addError('form.receiver_mobile', 'شماره موبایل گیرنده معتبر نیست.');

            return;
        }
        $data['form']['receiver_mobile'] = $mobile;

        if ($this->editingId) {
            $address = Address::where('user_id', auth()->id())->findOrFail($this->editingId);
            $address->update($data['form']);
        } else {
            auth()->user()->addresses()->create($data['form'] + ['is_default' => auth()->user()->addresses()->count() === 0]);
        }
        $this->showForm = false;
        $this->resetErrorBag();
        $this->dispatch('toast', message: 'نشانی ذخیره شد.', type: 'success');
    }

    public function makeDefault(int $id): void
    {
        $user = auth()->user();
        Address::where('user_id', $user->id)->update(['is_default' => false]);
        Address::where('user_id', $user->id)->findOrFail($id)->update(['is_default' => true]);
        $this->dispatch('toast', message: 'نشانی پیش‌فرض تغییر کرد.', type: 'success');
    }

    public function delete(int $id): void
    {
        Address::where('user_id', auth()->id())->findOrFail($id)->delete();
        $this->dispatch('toast', message: 'نشانی حذف شد.');
    }

    public function render()
    {
        $addresses = auth()->user()->addresses()->orderByDesc('is_default')->get();
        $provinces = self::provinces();

        return view('livewire.store.account-addresses', compact('addresses', 'provinces'))->title('نشانی‌ها | '.setting('store_name', 'الی گالری'));
    }
}
