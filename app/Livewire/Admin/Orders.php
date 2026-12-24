<?php

namespace App\Livewire\Admin;

use App\Models\Order;
use App\Models\ReturnRequest;
use App\Services\AuditService;
use App\Services\InventoryService;
use App\Services\NotificationService;
use App\Services\OrderService;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.admin')]
#[Title('مدیریت سفارش‌ها')]
class Orders extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $status = '';

    #[Url(except: null)]
    public ?int $show = null;

    public string $newStatus = '';

    public string $note = '';

    public string $trackingCode = '';

    public function viewOrder(int $id): void
    {
        $this->show = $id;
        $this->resetErrorBag();
        $order = Order::findOrFail($id);
        $this->newStatus = '';
        $this->note = '';
        $this->trackingCode = (string) $order->tracking_code;
        $order->events()->where('is_customer_visible', false)->update(['is_customer_visible' => true]);
    }

    public function closeOrder(): void
    {
        $this->show = null;
    }

    public function changeStatus(OrderService $orders, NotificationService $notifications, AuditService $audit): void
    {
        $this->resetErrorBag();
        $order = Order::findOrFail($this->show);
        $this->validate(['newStatus' => ['required', 'string']], ['newStatus.required' => 'وضعیت جدید را انتخاب کنید.']);
        try {
            $orders->transition($order, $this->newStatus, 'admin', auth()->id(), $this->note ?: null, $this->trackingCode ?: null);
            $order->refresh();
            $notifications->notify(
                $order->user,
                'وضعیت سفارش '.$order->order_number.' تغییر کرد',
                'وضعیت جدید: '.$order->statusLabel(),
                route('account.orders.show', $order->id)
            );
            $audit->log('order.status', 'Order', $order->id, ['to' => $this->newStatus, 'note' => $this->note]);
            $this->dispatch('toast', message: 'وضعیت سفارش به «'.$order->statusLabel().'» تغییر کرد.', type: 'success');
            $this->newStatus = '';
            $this->note = '';
        } catch (ValidationException $e) {
            $this->addError('newStatus', collect($e->errors())->flatten()->first());
        }
    }

    public function updateShipping(int $id, AuditService $audit, NotificationService $notifications): void
    {
        $order = Order::findOrFail($id);
        $data = $this->validate([
            'trackingCode' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $order->update(['tracking_code' => $data['trackingCode'] ?: $order->tracking_code, 'shipping_note' => $data['note'] ?: $order->shipping_note]);
        $audit->log('order.shipping_update', 'Order', $order->id, ['tracking' => $order->tracking_code]);
        $this->dispatch('toast', message: 'اطلاعات ارسال ذخیره شد.', type: 'success');
    }

    public function handleReturn(int $returnId, string $decision, AuditService $audit, NotificationService $notifications): void
    {
        $return = ReturnRequest::with('order')->findOrFail($returnId);
        if (! in_array($decision, ['approved', 'rejected', 'completed'], true)) {
            return;
        }
        $return->update(['status' => $decision]);
        $order = $return->order;
        if ($decision === 'approved' && $order) {
            app(OrderService::class)->transition($order, 'return_requested', 'admin', auth()->id(), 'درخواست مرجوعی تایید شد.');
        }
        if ($decision === 'completed' && $order) {
            $order->refresh();
            $to = $order->status === 'return_requested' || $order->status === 'delivered' ? 'returned' : null;
            if ($to && $order->canTransitionTo($to)) {
                app(OrderService::class)->transition($order, $to, 'admin', auth()->id(), 'کالای مرجوعی دریافت شد.');
            }
        }
        $audit->log('order.return_'.$decision, 'ReturnRequest', $return->id);
        if ($order) {
            $notifications->notify($order->user, 'به‌روزرسانی درخواست مرجوعی', 'وضعیت درخواست مرجوعی سفارش '.$order->order_number.' تغییر کرد.', route('account.orders.show', $order->id));
        }
        $this->dispatch('toast', message: 'درخواست مرجوعی به‌روزرسانی شد.', type: 'success');
    }

    public function render()
    {
        $orders = Order::with(['user', 'items'])
            ->when($this->search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('order_number', 'like', '%'.$this->search.'%')
                ->orWhereHas('user', fn ($u) => $u->where('name', 'like', '%'.$this->search.'%')->orWhere('mobile', 'like', '%'.$this->search.'%'))))
            ->when($this->status !== '', fn ($q) => $q->where('status', $this->status))
            ->latest()->paginate(12);
        $selected = $this->show ? Order::with(['user', 'items', 'events', 'paymentAttempts', 'returnRequests', 'shippingMethod'])->find($this->show) : null;
        $allowedTransitions = $selected ? (Order::TRANSITIONS[$selected->status] ?? []) : [];

        return view('livewire.admin.orders', compact('orders', 'selected', 'allowedTransitions'));
    }
}
