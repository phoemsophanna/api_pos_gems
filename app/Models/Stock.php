<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Stock extends Model
{
    use HasFactory;
    protected $fillable = [
        "createById",
        "storeId",
        "warehouseId",
        "productId",
        "variantId",
        "quantity",
        'costSnapshot'
    ];

    public function product()
    {
        return $this->belongsTo(Product::class, 'productId');
    }

    public function variation()
    {
        return $this->belongsTo(Variation::class, 'variantId');
    }
}
