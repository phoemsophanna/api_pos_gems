<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PurchaseProduct extends Model
{
    use HasFactory;

    protected $table = 'purchase_products';

    protected $fillable = [
        'productId',
        'variantId',
        'supplierId',
        'storeId',
        'warehouseId',
        'quantityOrdered',
        'purchaseCost',
        'unitCost',
        'discountAmount',
        'taxRate',
        'shippingCost',
        'notes',
        'internalNotes',
        'createdBy',
        'updatedBy',
    ];

    public function product()
    {
        return $this->belongsTo(Product::class, 'productId', 'id');
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class, 'supplierId', 'id');
    }

    public function store()
    {
        return $this->belongsTo(Store::class, 'storeId', 'id');
    }

    public function warehouse()
    {
        return $this->belongsTo(Warehouse::class, 'warehouseId', 'id');
    }
}
