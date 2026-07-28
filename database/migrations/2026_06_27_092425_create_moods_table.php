<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations: Create the moods table
     * Stores user mood entries with levels, labels, dates, and notes
     * Each user can have only one mood entry per day (unique constraint)
     */
    public function up(): void
    {
        Schema::create('moods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->enum('mood_level', ['great', 'good', 'okay', 'bad', 'awful']);
            $table->string('mood_label'); 
            $table->date('date');
            $table->text('note')->nullable();
            $table->timestamps();
            
            $table->unique(['user_id', 'date']);
        });
    }

    /**
     * Reverse the migrations: Drop the moods table
     */
    public function down(): void
    {
        Schema::dropIfExists('moods');
    }
};