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
        Schema::create('stores', function (Blueprint $table) {
            $table->id();
            $table->string("name")->nullable();
            $table->string("nameKm")->nullable();
            $table->string("email")->nullable();
            $table->string("phone")->nullable();
            $table->string("image")->nullable();
            $table->text("address")->nullable();
            $table->boolean("isActive")->default(false);
            $table->boolean("isDefault")->default(false);
            $table->integer("ordering")->default(0);
            // $table->bigInteger("storeOwnerId")->nullable();
            $table->softDeletes();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stores');
    }
};
