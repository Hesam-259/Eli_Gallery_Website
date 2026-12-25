<?php

namespace App\Livewire\Admin;

use App\Livewire\Concerns\AuthorizesAdmin;
use App\Models\Product;
use App\Models\Review;
use App\Services\AuditService;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.admin')]
#[Title('مدیریت نظرات')]
class Reviews extends Component
{
    use AuthorizesAdmin, WithPagination;

    #[Url(except: '')]
    public string $status = 'pending';

    #[Url(except: false)]
    public bool $reportedOnly = false;

    #[Url(except: '')]
    public string $search = '';

    /**
     * Recompute product rating aggregate under a row lock so two concurrent
     * moderations can never persist a stale count/average.
     */
    private function recalculateRating(int $productId): void
    {
        $product = Product::whereKey($productId)->lockForUpdate()->first();
        if (! $product) {
            return;
        }
        $stats = Review::where('product_id', $productId)->where('status', 'approved');
        $product->update([
            'rating_count' => (clone $stats)->count(),
            'rating_avg' => (float) ((clone $stats)->avg('rating') ?? 0),
        ]);
    }

    public function moderate(int $id, string $decision, AuditService $audit): void
    {
        $this->authorizeAdmin('reviews.manage');
        if (! in_array($decision, ['approved', 'rejected', 'pending'], true)) {
            return;
        }
        DB::transaction(function () use ($id, $decision, $audit) {
            $review = Review::lockForUpdate()->findOrFail($id);
            $productId = (int) $review->product_id;
            // Lock the product before writing the review status so the aggregate is serialised.
            if ($productId) {
                Product::whereKey($productId)->lockForUpdate()->first();
            }
            $review->update(['status' => $decision, 'is_reported' => false]);
            if ($productId) {
                $this->recalculateRating($productId);
            }
            $audit->log('review.'.$decision, 'Review', $review->id);
        });
        $this->dispatch('toast', message: 'وضعیت نظر به‌روزرسانی شد.', type: 'success');
    }

    public function delete(int $id, AuditService $audit): void
    {
        $this->authorizeAdmin('reviews.manage');
        DB::transaction(function () use ($id, $audit) {
            $review = Review::lockForUpdate()->find($id);
            if (! $review) {
                return;
            }
            $productId = (int) $review->product_id;
            if ($productId) {
                Product::whereKey($productId)->lockForUpdate()->first();
            }
            $review->delete();
            if ($productId) {
                $this->recalculateRating($productId);
            }
            $audit->log('review.delete', 'Review', $id);
        });
        $this->dispatch('toast', message: 'نظر حذف شد.');
    }

    public function render()
    {
        $this->authorizeAdmin('reviews.manage');
        $reviews = Review::with('user', 'product')
            ->when($this->status !== '' && $this->status !== 'all', fn ($q) => $q->where('status', $this->status))
            ->when($this->reportedOnly, fn ($q) => $q->where('is_reported', true))
            ->when($this->search !== '', fn ($q) => $q->where(fn ($w) => $w->where('body', 'like', '%'.$this->search.'%')->orWhereHas('product', fn ($p) => $p->where('name', 'like', '%'.$this->search.'%'))->orWhereHas('user', fn ($u) => $u->where('name', 'like', '%'.$this->search.'%'))))
            ->latest()->paginate(12);
        $counts = [
            'pending' => Review::where('status', 'pending')->count(),
            'approved' => Review::where('status', 'approved')->count(),
            'rejected' => Review::where('status', 'rejected')->count(),
            'reported' => Review::where('is_reported', true)->count(),
        ];

        return view('livewire.admin.reviews', compact('reviews', 'counts'));
    }
}
