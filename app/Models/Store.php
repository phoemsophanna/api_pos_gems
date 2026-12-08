<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Store extends Model
{
    use HasFactory, SoftDeletes;
    protected $fillable = [
        "name",
        "nameKm",
        "email",
        "phone",
        "address",
        "ordering",
        "isActive",
        "image",
        "isDefault",
        "warehouseId"
        // "storeOwnerId"
    ];

    public function warehouse() {
        return $this->belongsTo(Warehouse::class, "warehouseId", "id");
    }
}
