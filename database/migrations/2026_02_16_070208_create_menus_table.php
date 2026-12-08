<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('menus', function (Blueprint $table) {
            $table->id();
            $table->bigInteger("parentId")->nullable();
            $table->string("label")->nullable();
            $table->string("icon")->nullable();
            $table->string("submenuHdr")->nullable();
            $table->string("link")->nullable();
            $table->boolean("submenuOpen")->default(false);
            $table->boolean("showSubRoute")->default(false);
            $table->boolean("hasSubRoute")->default(false);
            $table->integer("ordering")->default(0);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('menus');
    }
};
