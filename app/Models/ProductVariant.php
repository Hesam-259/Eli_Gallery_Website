<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductVariant extends Model
{
    protected $fillable = ['product_id', 'sku', 'color', 'color_hex', 'size', 'price_adjustment', 'stock_quantity', 'reserved_quantity', 'barcode', 'image', 'is_active'];

    protected function casts(): array
    {
        return ['price_adjustment' => 'integer', 'stock_quantity' => 'integer', 'reserved_quantity' => 'integer', 'is_active' => 'boolean'];
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function orderItems()
    {
        return $this->hasMany(OrderItem::class, 'variant_id');
    }

    public function availableQuantity(): int
    {
        return max(0, $this->stock_quantity - $this->reserved_quantity);
    }

    public function isInStock(): bool
    {
        return $this->is_active && $this->availableQuantity() > 0;
    }

    public function label(): string
    {
        return trim(implode(' / ', array_filter([$this->color, $this->size]))) ?: $this->sku;
    }
}
