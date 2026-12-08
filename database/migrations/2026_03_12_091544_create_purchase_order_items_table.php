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
        Schema::create('purchase_order_items', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('purchaseOrderId');

            $table->bigInteger('productId');       // from product_variants
            $table->bigInteger('variantId')->nullable();       // from product_variants

            $table->integer('quantityOrdered')->default(0);
            $table->integer('quantityReceived')->default(0);   // track partial receives
            $table->integer('quantityReturned')->default(0)->nullable();

            $table->decimal('purchaseCost', 15, 2)->default(0.00);            // price per unit agreed
            $table->decimal('unitCost', 15, 2)->default(0.00);            // price per unit agreed
            $table->decimal('subtotal', 15, 2)->default(0.00); // or calculate in app

            $table->decimal('taxRate', 5, 2)->default(0.00)->nullable();   // e.g. 10%
            $table->decimal('taxAmount', 15, 2)->default(0.00)->nullable();

            $table->decimal('discountAmount', 15, 2)->default(0.00)->nullable();

            $table->string('notes')->nullable();            // e.g. "Gold 18K, check weight"

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('purchase_order_items');
    }
};
