<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PaymentHistory extends Model
{
    use HasFactory;
    protected $fillable = [
        "paymentNumber",
        "orderId",
        "paymentMethod",
        "amount",
        "currencyType",
        "status",
        "paymentType",
        "processedBy",
        "notes"
    ];
}
