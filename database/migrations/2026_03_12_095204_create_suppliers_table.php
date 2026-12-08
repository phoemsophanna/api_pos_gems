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
        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique()->nullable();
            $table->string('name')->nullable(false);
            $table->string('contactPerson')->nullable();
            $table->string('phone')->nullable();
            $table->string('phoneSecondary')->nullable();
            $table->string('email')->nullable()->unique();
            $table->text('address')->nullable();
            $table->string('city')->nullable();
            $table->string('country')->nullable()->default('Cambodia');
            $table->string('taxNumber')->nullable(); // VAT/Tax ID if registered (useful for Cambodia VAT filing)
            $table->integer('leadTimeDays')->nullable()->default(0);
            $table->decimal('minimumOrderAmount', 15, 2)->nullable()->default(0.00);
            $table->string('currency', 3)->nullable()->default('USD');
            $table->text('notes')->nullable();
            $table->tinyInteger('rating')->nullable();  // 1–5 stars
            $table->boolean("isActive")->default(false);
            $table->integer("ordering")->default(0);
            $table->string("image")->nullable();
            $table->softDeletes();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('suppliers');
    }
};
