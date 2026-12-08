<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class RoleMenuPermission extends Model
{
    use HasFactory;
    protected $fillable = [
        "roleId",
        "menuId",
        "permissionId"
    ];
}
