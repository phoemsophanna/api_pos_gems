<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AdjustmentReason extends Model
{
    use HasFactory;
    protected $fillable = ['code', 'name', 'nameKm', 'description', 'descriptionKm', 'isNegative'];
}
