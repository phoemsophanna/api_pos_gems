<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Supplier extends Model
{
    use HasFactory, SoftDeletes;
    protected $fillable = [
        'code',
        'name',
        'contactPerson',
        'phone',
        'phoneSecondary',
        'email',
        'address',
        'city',
        'country',
        'taxNumber',
        'leadTimeDays',
        'minimumOrderAmount',
        'currency',
        'notes',
        'rating',
        "isActive",
        "ordering",
        "image"
    ];

    public function purchaseOrders() {
        return $this->hasMany(PurchaseOrder::class, "supplierId", "id");
    }
}
