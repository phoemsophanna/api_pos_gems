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
        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('supplierId');
            $table->bigInteger('warehouseId')->nullable();  // e.g., Warehouse to receive

            $table->string('poNumber', 50)->unique();      // e.g., PO-2026-001, auto-generated
            $table->date('orderDate');                     // Date PO was created
            $table->date('expectedDeliveryDate')->nullable();
            $table->date('actualDeliveryDate')->nullable();

            $table->enum('status', [
                'draft',            // being created/edited
                'sent',             // sent to supplier
                'confirmed',        // supplier confirmed
                'partial_received', // some items arrived
                'received',         // fully received
                'cancelled',
                'returned'          // partial/full return to supplier
            ])->default('draft');

            $table->decimal('totalAmount', 15, 2)->default(0.00);  // sum of line items
            $table->decimal('totalTax', 15, 2)->default(0.00)->nullable();
            $table->decimal('totalDiscount', 15, 2)->default(0.00)->nullable();
            $table->decimal('shippingCost', 15, 2)->default(0.00)->nullable();
            $table->decimal('grandTotal', 15, 2)->default(0.00);
            $table->decimal('payAmount', 15, 2)->default(0.00);
            $table->decimal('dueAmount', 15, 2)->default(0.00);
            $table->integer('totalQtyOrdered')->default(0);
            $table->integer('totalQtyReceived')->default(0);
            $table->integer('totalQtyReturned')->default(0);

            $table->text('notes')->nullable();              // supplier instructions, terms
            $table->text('internalNotes')->nullable();     // for your team

            $table->bigInteger('createdBy')->nullable();   // staff/user
            $table->bigInteger('updatedBy')->nullable();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('purchase_orders');
    }
};
