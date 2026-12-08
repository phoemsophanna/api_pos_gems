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
        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->bigInteger("orderId");
            $table->bigInteger("productId");
            $table->bigInteger("variationId")->nullable();
            $table->integer("qty")->default(0);
            $table->double("discount")->default(0.0);
            $table->double("taxAmount")->default(0.0);
            $table->double("taxPercentage")->default(0.0);
            $table->double("unitCost")->default(0.0);
            $table->double("totalCost")->default(0.0);
            $table->text("note")->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('order_items');
    }
};
