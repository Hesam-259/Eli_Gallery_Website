<?php

namespace App\Livewire\Admin;

use App\Livewire\Concerns\AuthorizesAdmin;
use App\Models\InventoryMovement;
use App\Models\ProductVariant;
use App\Models\StockReservation;
use App\Services\AuditService;
use App\Services\InventoryService;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.admin')]
#[Title('موجودی و انبار')]
class Inventory extends Component
{
    use AuthorizesAdmin, WithPagination;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: false)]
    public bool $lowOnly = false;

    public ?int $adjustId = null;

    public int $newQuantity = 0;

    public string $reason = 'admin_adjust';

    public string $note = '';

    public function startAdjust(int $variantId): void
    {
        $this->authorizeAdmin('inventory.manage');
        $variant = ProductVariant::findOrFail($variantId);
        $this->adjustId = $variant->id;
        $this->newQuantity = $variant->stock_quantity;
        $this->reason = 'admin_adjust';
        $this->note = '';
        $this->resetErrorBag();
    }

    public function applyAdjust(InventoryService $inventory, AuditService $audit): void
    {
        $this->authorizeAdmin('inventory.manage');
        $this->resetErrorBag();
        $data = $this->validate([
            'newQuantity' => ['required', 'integer', 'min:0', 'max:1000000'],
            'reason' => ['required', 'in:admin_adjust,restock,damaged,return,correction'],
            'note' => ['nullable', 'string', 'max:255'],
        ], ['newQuantity.min' => 'موجودی نمی‌تواند منفی باشد.']);
        if (! $this->adjustId) {
            $this->addError('newQuantity', 'ابتدا یک تنوع را برای تعدیل انتخاب کنید.');

            return;
        }
        try {
            $movement = $inventory->adjust($this->adjustId, $data['newQuantity'], $data['reason'], auth()->id(), null, $data['note'] ?: null);
            $audit->log('inventory.adjust', 'ProductVariant', $this->adjustId, ['before' => $movement->quantity_before, 'after' => $movement->quantity_after, 'reason' => $data['reason']]);
            $this->adjustId = null;
            $this->dispatch('toast', message: 'موجودی به‌روزرسانی شد و در تاریخچه ثبت گردید.', type: 'success');
        } catch (ValidationException $e) {
            $this->addError('newQuantity', collect($e->errors())->flatten()->first());
        }
    }

    public function render()
    {
        $this->authorizeAdmin('inventory.view');
        $threshold = (int) setting('low_stock_threshold', 3);
        $variants = ProductVariant::with('product')
            ->when($this->search !== '', fn ($q) => $q->where(fn ($w) => $w->where('sku', 'like', '%'.$this->search.'%')->orWhereHas('product', fn ($p) => $p->where('name', 'like', '%'.$this->search.'%'))))
            ->when($this->lowOnly, fn ($q) => $q->where('stock_quantity', '<=', $threshold))
            ->orderBy('stock_quantity')->paginate(15);
        $movements = InventoryMovement::with('variant.product')->latest('id')->limit(25)->get();
        $reservations = StockReservation::with('variant.product')->whereNull('released_at')->whereNull('committed_at')->latest('id')->limit(15)->get();
        $adjusting = $this->adjustId ? ProductVariant::with('product')->find($this->adjustId) : null;

        return view('livewire.admin.inventory', compact('variants', 'movements', 'reservations', 'adjusting', 'threshold'));
    }
}
