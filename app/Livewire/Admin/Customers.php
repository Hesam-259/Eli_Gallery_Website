<?php

namespace App\Livewire\Admin;

use App\Livewire\Concerns\AuthorizesAdmin;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.admin')]
#[Title('مدیریت مشتریان')]
class Customers extends Component
{
    use AuthorizesAdmin, WithPagination;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: null)]
    public ?int $selectedId = null;

    public function select(int $id): void
    {
        $this->authorizeAdmin('customers.view');
        $this->selectedId = User::where('is_admin', false)->findOrFail($id)->id;
        $this->resetErrorBag();
    }

    public function toggleActive(AuditService $audit): void
    {
        $this->authorizeAdmin('customers.manage');
        if (! $this->selectedId) {
            return;
        }
        $user = User::where('is_admin', false)->findOrFail($this->selectedId);
        if ($user->id === auth()->id()) {
            $this->dispatch('toast', message: 'نمی‌توانید حساب خودتان را غیرفعال کنید.', type: 'error');

            return;
        }
        $user->update(['is_active' => ! $user->is_active]);
        $audit->log('customer.toggle_active', 'User', $user->id, ['is_active' => $user->is_active]);
        $this->dispatch('toast', message: $user->is_active ? 'حساب فعال شد.' : 'حساب غیرفعال شد.');
    }

    public function revokeSessions(AuditService $audit): void
    {
        $this->authorizeAdmin('customers.manage');
        if (! $this->selectedId) {
            return;
        }
        $user = User::where('is_admin', false)->findOrFail($this->selectedId);
        if ($user->id === auth()->id()) {
            $this->dispatch('toast', message: 'برای خروج از حساب خودتان از دکمه خروج استفاده کنید.', type: 'error');

            return;
        }
        DB::table('sessions')->where('user_id', $user->id)->delete();
        $audit->log('customer.revoke_sessions', 'User', $user->id);
        $this->dispatch('toast', message: 'همه نشست‌های این مشتری بسته شد.', type: 'success');
    }

    public function render()
    {
        $this->authorizeAdmin('customers.view');
        $customers = User::where('is_admin', false)
            ->when($this->search !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', '%'.$this->search.'%')->orWhere('mobile', 'like', '%'.$this->search.'%')->orWhere('email', 'like', '%'.$this->search.'%')))
            ->withCount('orders')->latest()->paginate(12);
        $selected = $this->selectedId
            ? User::where('is_admin', false)->with(['profile', 'addresses', 'orders' => fn ($q) => $q->latest()->limit(8)])->find($this->selectedId)
            : null;

        return view('livewire.admin.customers', compact('customers', 'selected'));
    }
}
