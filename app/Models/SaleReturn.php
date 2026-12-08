<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SaleReturn extends Model
{
    use HasFactory;
    protected $fillable = [
        "customerId",
        "orderId",
        "returnDate",
        "notes",
        "status"
    ];

    public function order() {
        return $this->belongsTo(Order::class, "orderId", "id");
    }
}
