<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Waiter extends Model
{
    use HasFactory, SoftDeletes;
    protected $fillable = [
        "userId",
        "code",
        "firstName",
        "lastName",
        "phone",
        "email",
        "dob",
        "gender",
        "notes",
        "address",
        "image",
        "isActive",
        "ordering",
        // Add By Phanna
        "commission_plan_id",
    ];

    function commission_plan() {
        return $this->belongsTo(CommissionPlan::class, "commission_plan_id", "id");
    }

    function orders() {
        return $this->hasMany(Order::class, "waiterId", "id");
    }
}
