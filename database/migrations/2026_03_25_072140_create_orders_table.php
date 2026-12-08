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
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->bigInteger("storeId")->nullable();
            $table->bigInteger("waiterId")->nullable();
            $table->bigInteger("customerId")->nullable();
            $table->string("orderNumber");
            $table->string("orderRef");
            $table->enum('status', [
                'draft',        
                'pending',
                'confirmed',
                'completed',
                'cancelled',
                'returned'
            ])->default('draft');
            $table->double("orderTaxAmount")->default(0.0);
            $table->double("discount")->default(0.0);
            $table->double("grandTotal")->default(0.0);
            $table->double("paidAmount")->default(0.0);
            $table->double("dueAmount")->default(0.0);
            $table->enum("paymentStatus", [
                "unpaid",
                "partial_paid",
                "paid"
            ])->default("unpaid");
            $table->text("note")->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
