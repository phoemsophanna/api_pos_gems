<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Menu extends Model
{
    use HasFactory;
    protected $fillable = [
        "parentId",
        "label",
        "icon",
        "submenuHdr",
        "link",
        "submenuOpen",
        "showSubRoute",
        "hasSubRoute",
        "ordering",
        "type",
        "model"
    ];

    public function submenuItems()
    {
        return $this->hasMany(Menu::class, "parentId", "id");
    }
}
