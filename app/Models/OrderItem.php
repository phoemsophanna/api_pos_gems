<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class OrderItem extends Model
{
    use HasFactory;
    protected $fillable = [
        "orderId",
        "productId",
        "productName",
        "productImage",
        "productCode",
        "variationId",
        "qty",
        "discount",
        "taxAmount",
        "taxPercentage",
        "unitCost",
        "totalCost",
        "note"
    ];

    public function order()
    {
        return $this->belongsTo(Order::class, "orderId", "id");
    }

    public function product()
    {
        return $this->belongsTo(Product::class, "productId", "id");
    }

    public function variation()
    {
        return $this->belongsTo(ProductVariation::class, "variationId", "id");
    }
}
