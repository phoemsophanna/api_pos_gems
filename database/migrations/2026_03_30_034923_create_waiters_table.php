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
        Schema::create('waiters', function (Blueprint $table) {
            $table->id();
            $table->bigInteger("userId");
            $table->string("code")->nullable();
            $table->string("firstName")->nullable();
            $table->string("lastName")->nullable();
            $table->string("phone")->unique();
            $table->string("email")->nullable();
            $table->date("dob")->nullable();
            $table->string("gender")->nullable();
            $table->boolean("isActive")->default(false);
            $table->integer("ordering")->default(0);
            $table->string("image")->nullable();
            $table->text('notes')->nullable();
            $table->text('address')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('waiters');
    }
};
