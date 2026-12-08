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
        Schema::create('warranties', function (Blueprint $table) {
            $table->id();
            $table->string("name");
            $table->string("nameKm")->nullable();
            $table->text("desc")->nullable();
            $table->text("descKm")->nullable();
            $table->integer("duration")->default(0);
            $table->string("period")->nullable();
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
        Schema::dropIfExists('warranties');
    }
};
