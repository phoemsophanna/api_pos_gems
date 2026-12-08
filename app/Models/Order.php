<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    use HasFactory;
    protected $fillable = [
        "storeId",
        "waiterId",
        "customerId",
        "orderNumber",
        "orderRef",
        'status',
        "orderTaxAmount",
        "taxPercentage",
        "shippingFee",
        "discount",
        "subtotal",
        "grandTotal",
        "paidAmount",
        "dueAmount",
        "paymentStatus",
        "note",
        "receive",
        "receiveKhr",
        "change",
        "changeKhr",
        "remainDue",
        "remainDueKhr",
        "paymentNote",
        "saleNote",
        "staffNote",
        "discountType",
        // Add By Phanna
        "is_print",
        "commission_type",
        "commission_value",
        "commission_amount"
    ];

    public function orderItems()
    {
        return $this->hasMany(OrderItem::class, "orderId", "id");
    }

    public function waiter()
    {
        return $this->belongsTo(Waiter::class, "waiterId", "id");
    }

    public function paymentHistories()
    {
        return $this->hasMany(
            PaymentHistory::class,
            'orderId',
            'id'
        );
    }
}
