<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PurchaseOrder extends Model
{
    use HasFactory;
    protected $fillable = [
        'storeId',
        'supplierId',
        'warehouseId',
        'poNumber',
        'orderDate',
        'expectedDeliveryDate',
        'actualDeliveryDate',
        'status',
        'totalAmount',
        'totalTax',
        'totalDiscount',
        'shippingCost',
        'grandTotal',
        'notes',
        'internalNotes',
        'createdBy',
        'updatedBy',
        'payAmount',
        'dueAmount',
        'totalQtyOrdered',
        'totalQtyReceived',
        'totalQtyReturned',
    ];
}
