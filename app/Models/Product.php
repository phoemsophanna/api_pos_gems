<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use HasFactory, SoftDeletes;
    protected $fillable = [
        "createById",
        "storeId",
        "warehouseId",
        "name",
        "nameKm",
        "slug",
        "sku",
        "sellingType",
        "categoryId",
        "subcategoryId",
        "brandId",
        "unitId",
        "barcodeSymbology",
        "itemCode",
        "description",
        "descriptionKm",
        "qty",
        "costPrice",
        "price",
        "discountType",
        "discountValue",
        "qtyAlert",
        "images",
        "isWarranties",
        "isManufacturer",
        "isExpiry",
        "warrantyId",
        "manufacturer",
        "manufacturerDate",
        "expiryOn",
        "isActive",
        "ordering",
        "productType",
        "colorId",
        "shapeId",
        "sizeId",
        "caratId"
    ];

    public function inventoryTransaction()
    {
        return $this->hasMany(InventoryTransaction::class, "productId", "id");
    }

    public function variations()
    {
        return $this->hasMany(ProductVariation::class, "productId", "id");
    }

    public function orderItems()
    {
        return $this->hasMany(OrderItem::class, "productId", "id");
    }

    public function category() {
        return $this->belongsTo(Category::class, "categoryId", "id");
    }

    public function stocks()
    {
        return $this->hasMany(Stock::class, "productId", "id");
    }

    public function inventory_transactions() {
        return $this->hasMany(InventoryTransaction::class, "productId", "id");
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
}
