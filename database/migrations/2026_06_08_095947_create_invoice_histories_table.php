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
        Schema::create('invoice_histories', function (Blueprint $table) {
            $table->id();
            $table->bigInteger("orderId");
            $table->string("invoiceNumber")->nullable();
            $table->string("shopName")->nullable();
            $table->text("shopAddress")->nullable();
            $table->string("shopPhone")->nullable();
            $table->timestamp("date")->nullable();
            $table->string("cashier")->nullable();
            $table->string("billToName")->nullable();
            $table->text("billToAddress")->nullable();
            $table->string("billToPhone")->nullable();
            $table->json("items");
            $table->double("subtotal")->default(0.0);
            $table->double("shippingFee")->default(0.0);
            $table->double("discount")->default(0.0);
            $table->double("tax")->default(0.0);
            $table->double("taxPer")->default(0.0);
            $table->double("total")->default(0.0);
            $table->double("remainDue")->default(0.0);
            $table->string("paymentMethod")->nullable();
            $table->double("amountPaid")->default(0.0);
            $table->double("amountPaidKhr")->default(0.0);
            $table->double("change")->default(0.0);
            $table->double("changeKhr")->default(0.0);
            $table->string("discountType")->nullable();
            $table->boolean("isPrintInvoice")->default(false);
            $table->boolean("isPrintReceipt")->default(false);
            $table->bigInteger("issueById");
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('invoice_histories');
    }
};
