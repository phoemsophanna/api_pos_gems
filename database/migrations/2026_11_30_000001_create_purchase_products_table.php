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
        Schema::create('purchase_products', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('productId')->index();
            $table->bigInteger('variantId')->nullable()->index();
            $table->bigInteger('supplierId')->nullable();
            $table->bigInteger('storeId')->nullable();
            $table->bigInteger('warehouseId')->nullable();
            $table->integer('quantityOrdered')->default(1);
            $table->decimal('purchaseCost', 15, 2)->default(0.00);
            $table->decimal('unitCost', 15, 2)->default(0.00);
            $table->decimal('discountAmount', 15, 2)->default(0.00)->nullable();
            $table->decimal('taxRate', 5, 2)->default(0.00)->nullable();
            $table->decimal('shippingCost', 15, 2)->default(0.00)->nullable();
            $table->text('notes')->nullable();
            $table->text('internalNotes')->nullable();
            $table->bigInteger('createdBy')->nullable();
            $table->bigInteger('updatedBy')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('purchase_products');
    }
};
