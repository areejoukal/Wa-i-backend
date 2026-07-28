<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * 
     * This migration creates the 'user_challenges' pivot table to manage
     * the many-to-many relationship between users and challenges.
     * It tracks user progress and participation in challenges.
     * 
     * @return void
     */
    public function up(): void
    {
        Schema::create('user_challenges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->foreignId('challenge_id')->constrained()->onDelete('cascade');
            $table->integer('completed_days')->default(0);
            $table->boolean('is_added')->default(false);
            $table->string('scheduled_time')->nullable();
            $table->timestamps();
            
            $table->unique(['user_id', 'challenge_id']);
        });
    }

    /**
     * Reverse the migrations.
     * 
     * This migration drops the 'user_challenges' table completely.
     * 
     * @return void
     */
    public function down(): void
    {
        Schema::dropIfExists('user_challenges');
    }
};