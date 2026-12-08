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
        Schema::create('product_variations', function (Blueprint $table) {
            $table->id();
            $table->bigInteger("productId");
            $table->bigInteger("colorId")->nullable();
            $table->bigInteger("shapeId")->nullable();
            $table->bigInteger("sizeId")->nullable();
            $table->bigInteger("caratId")->nullable();
            $table->string("sku")->nullable();
            $table->integer("qty")->default(0);
            $table->double("price")->default(0.0);
            $table->double("costPrice")->default(0);
            $table->string("image")->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('product_variations');
    }
};
