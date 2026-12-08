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
        Schema::create('extra_products', function (Blueprint $table) {
            $table->id();
            $table->bigInteger("orderId")->nullable();
            $table->bigInteger("billerId")->nullable();
            $table->string("name")->nullable();
            $table->string("imagePreview")->nullable();
            $table->string("sku")->nullable();
            $table->double("unitPrice")->default(0);
            $table->double("discount")->default(0);
            $table->integer("qty")->default(0);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('extra_products');
    }
};
