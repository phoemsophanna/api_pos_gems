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
        Schema::create('payment_histories', function (Blueprint $table) {
            $table->id();
            $table->string("paymentNumber")->unique(); // PAY-20250521-000045
            $table->bigInteger("orderId");
            $table->string("paymentMethod")->default("cash");
            $table->decimal("amount", 15, 2)->default(0.00);
            $table->string("status")->default("success");
            $table->string("paymentType")->default("sale"); // 'sale', 'refund', 'void', 'tip'
            $table->string("currencyType")->default("usd");
            $table->bigInteger("processedBy")->nullable(); // Staff who processed (can differ from order user)
            $table->text("notes")->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payment_histories');
    }
};
