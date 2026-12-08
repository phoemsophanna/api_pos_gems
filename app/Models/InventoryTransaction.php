<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class InventoryTransaction extends Model
{
    use HasFactory;
    protected $fillable = [
        "productId",
        "variantId",
        "warehouseId",
        "type",
        "quantity",
        "costSnapshot",
        "referenceId",
        "reasonCode",
        "notes",
        "createdById",
    ];

    public function product()
    {
        return $this->belongsTo(Product::class, 'productId', 'id');
    }

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class, 'warehouseId', 'id');
    }
}
