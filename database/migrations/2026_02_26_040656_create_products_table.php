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
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->bigInteger("createById")->nullable();
            $table->bigInteger("storeId")->nullable();
            $table->bigInteger("warehouseId")->nullable();
            $table->string("name")->nullable();
            $table->string("nameKm")->nullable();
            $table->string("slug")->nullable();
            $table->string("sku")->nullable();
            $table->string("sellingType")->nullable(); // TRANSACTION_SELLING, SOLUTION_SELLING 
            $table->string("productType")->nullable(); // SINGLE_PRODUCT, VARIANT_PRODUCT 
            $table->bigInteger("categoryId")->nullable();
            $table->bigInteger("subcategoryId")->nullable();
            $table->bigInteger("brandId")->nullable();
            $table->bigInteger("unitId")->nullable();
            $table->string("barcodeSymbology")->nullable();
            $table->string("itemCode")->nullable();
            $table->text("description")->nullable();
            $table->text("descriptionKm")->nullable();
            $table->integer("qty")->default(0);
            $table->double("costPrice")->default(0);
            $table->double("price")->default(0);
            $table->string("discountType")->nullable(); // PERCENTAGE, PRICE
            $table->double("discountValue")->default(0);
            $table->integer("qtyAlert")->default(0);
            $table->json("images");
            $table->boolean("isWarranties")->default(false);
            $table->boolean("isManufacturer")->default(false);
            $table->boolean("isExpiry")->default(false);
            $table->bigInteger("warrantyId")->nullable();
            $table->string("manufacturer")->nullable();
            $table->date("manufacturerDate")->nullable();
            $table->date("expiryOn")->nullable();
            $table->boolean("isActive")->default(false);
            $table->integer("ordering")->default(0);
            $table->softDeletes();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};