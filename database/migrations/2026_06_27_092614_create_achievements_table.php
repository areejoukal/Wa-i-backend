<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations: Create the achievements table
     * Stores daily achievement percentages for users
     * Each user can have only one achievement record per day
     */
    public function up(): void
    {
        Schema::create('achievements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->date('date');
            $table->integer('percentage')->default(0); // 0-100
            $table->string('category')->default('daily');
            $table->timestamps();
            
            $table->unique(['user_id', 'date']);
        });
    }

    /**
     * Reverse the migrations: Drop the achievements table
     */
    public function down(): void
    {
        Schema::dropIfExists('achievements');
    }
};