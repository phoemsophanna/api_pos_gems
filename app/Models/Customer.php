<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Customer extends Model
{
    use HasFactory;
    protected $fillable = [
        "customerName",
        "phone",
        "email",
        "address",
        "dob",
        "gender",
        "storeId"
    ];

    public function orders()
    {
        return $this->hasMany(Order::class, 'customerId', 'id');
    }
}
