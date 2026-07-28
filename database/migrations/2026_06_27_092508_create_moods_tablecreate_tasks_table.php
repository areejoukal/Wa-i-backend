<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations: Create the tasks table
     * Stores user tasks with categories, dates, times, and completion status
     */
    public function up(): void
    {
        Schema::create('tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('title');
            $table->string('category')->default('العقل'); 
            $table->time('time')->nullable();
            $table->date('date');
            $table->boolean('is_completed')->default(false);
            $table->text('note')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations: Drop the tasks table
     */
    public function down(): void
    {
        Schema::dropIfExists('tasks');
    }
};