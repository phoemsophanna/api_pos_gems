<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ProductVariation extends Model
{
    use HasFactory;
    protected $fillable = [
        "productId",
        "colorId",
        "shapeId",
        "sizeId",
        "caratId",
        "sku",
        "qty",
        "price",
        "costPrice",
        "image"
    ];

    public function product()
    {
        return $this->belongsTo(Product::class, 'productId');
    }

    public function color()
    {
        return $this->belongsTo(Color::class, "colorId", "id");
    }

    public function shape()
    {
        return $this->belongsTo(Shape::class, "shapeId", "id");
    }

    public function size()
    {
        return $this->belongsTo(Size::class, "sizeId", "id");
    }

    public function carat()
    {
        return $this->belongsTo(Carat::class, "caratId", "id");
    }

    public function stocks()
    {
        return $this->hasMany(Stock::class, 'variantId', 'id')->whereColumn('stocks.productId', 'product_variations.productId');
    }

    public function inventory_transactions()
    {
        return $this->hasMany(InventoryTransaction::class, 'variantId', 'id')->whereColumn('inventory_transactions.productId', 'product_variations.productId');
    }
}
