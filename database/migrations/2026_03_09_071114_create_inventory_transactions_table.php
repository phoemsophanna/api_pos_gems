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
        Schema::create('inventory_transactions', function (Blueprint $table) {
            $table->id();
            $table->bigInteger("productId")->nullable();
            $table->bigInteger("variantId")->nullable();
            $table->bigInteger("warehouseId")->nullable();
            $table->enum('type', [
                'receive', // purchase receive
                'sale',
                'return',
                'adjustment',
                'transfer_out',
                'transfer_in',
                'damage',
                'waste'
            ]);
            $table->integer('quantity')->default(0);  // positive = add, negative = deduct
            $table->double('costSnapshot')->default(0);
            $table->bigInteger('referenceId')->nullable();  // sale_id, purchase_id, transfer_id, etc.
            $table->string('reasonCode', 100)->nullable();   // 'Theft', 'Damage', 'Miscount', etc.
            $table->text('notes')->nullable();
            $table->bigInteger('createdById')->nullable();  // user/staff id (foreign to users table?)
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('inventory_transactions');
    }
};
