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
        Schema::create('adjustment_reasons', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique()->nullable(false);
            // 'THEFT', 'DAMAGE', 'MISC', 'FOUND_EXTRA', etc.
            $table->string('name', 150)->nullable(false);
            // 'Theft / Shoplifting', 'Damaged / Broken'
            $table->text('description')->nullable();
            $table->boolean('isNegative')->default(true);
            // TRUE = reduces stock (most cases), FALSE = increases stock
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('adjustment_reasons');
    }
};
