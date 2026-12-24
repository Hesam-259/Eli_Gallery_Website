<?php

namespace App\Livewire\Admin;

use App\Livewire\Concerns\AuthorizesAdmin;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\AuditService;
use App\Services\LoyaltyService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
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

    public string $points = '';

    public string $pointsReason = '';

    public function select(int $id): void
    {
        $this->selectedId = $id;
        $this->resetErrorBag();
        $this->points = '';
        $this->pointsReason = '';
    }

    public function adjustPoints(LoyaltyService $loyalty, AuditService $audit, \App\Services\NotificationService $notifications): void
    {
        $this->authorizeAdmin('customers.manage');
        if (! $this->selectedId) {
            return;
        }
        $this->resetErrorBag();
        $data = $this->validate([
            'points' => ['required', 'integer', 'not_in:0', 'min:-1000000', 'max:1000000'],
            'pointsReason' => ['required', 'string', 'min:3', 'max:200'],
        ], ['pointsReason.required' => 'دلیل تغییر امتیاز الزامی است.', 'points.not_in' => 'مقدار امتیاز نمی‌تواند صفر باشد.']);
        $user = User::findOrFail($this->selectedId);
        try {
            $loyalty->adjust($user, (int) $data['points'], 'تعدیل توسط مدیر: '.$data['pointsReason'], auth()->id());
            $audit->log('customer.loyalty_adjust', 'User', $user->id, ['points' => (int) $data['points'], 'reason' => $data['pointsReason']]);
            $notifications->notify($user, 'تغییر امتیاز باشگاه مشتریان', 'امتیاز حساب شما توسط پشتیبانی تغییر کرد: '.($data['points'] > 0 ? '+' : '').$data['points'].' امتیاز');
            $this->points = '';
            $this->pointsReason = '';
            $this->dispatch('toast', message: 'امتیاز مشتری به‌روزرسانی شد.', type: 'success');
        } catch (ValidationException $e) {
            $this->addError('points', collect($e->errors())->flatten()->first());
        }
    }

    public function toggleActive(AuditService $audit): void
    {
        $this->authorizeAdmin('customers.manage');
        if (! $this->selectedId) {
            return;
        }
        $user = User::findOrFail($this->selectedId);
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
        $user = User::findOrFail($this->selectedId);
        if ($user->id === auth()->id()) {
            $this->dispatch('toast', message: 'برای خروج از حساب خودتان از دکمه خروج استفاده کنید.', type: 'error');

            return;
        }
        DB::table('sessions')->where('user_id', $user->id)->delete();
        $audit->log('customer.revoke_sessions', 'User', $user->id);
        $this->dispatch('toast', message: 'همه نشست‌های این مشتری بسته شد.', type: 'success');
    }

    public function render(LoyaltyService $loyalty)
    {
        $customers = User::where('is_admin', false)
            ->when($this->search !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', '%'.$this->search.'%')->orWhere('mobile', 'like', '%'.$this->search.'%')->orWhere('email', 'like', '%'.$this->search.'%')))
            ->withCount('orders')->latest()->paginate(12);
        $selected = $this->selectedId ? User::with(['profile', 'addresses', 'loyaltyAccount', 'orders' => fn ($q) => $q->latest()->limit(8)])->find($this->selectedId) : null;
        $balance = $selected ? $loyalty->realBalance($selected) : 0;

        return view('livewire.admin.customers', compact('customers', 'selected', 'balance'));
    }
}
