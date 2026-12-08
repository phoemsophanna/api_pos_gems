<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PurchaseOrderItem extends Model
{
    use HasFactory;
    protected $fillable = [
        'purchaseOrderId',
        'productId',
        'variantId',
        'quantityOrdered',
        'quantityReceived',
        'quantityReturned',
        'purchaseCost',
        'unitCost',
        'subtotal',
        'taxRate',
        'taxAmount',
        'discountAmount',
        'notes'
    ];

    public function purchaseOrder()
    {
        return $this->belongsTo(PurchaseOrder::class, "purchaseOrderId", "id");
    }
}
