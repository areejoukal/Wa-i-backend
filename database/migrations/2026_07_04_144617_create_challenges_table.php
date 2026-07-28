<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * 
     * This migration creates the 'challenges' table to store challenge data.
     * Challenges are activities or goals that users can participate in
     * and track their progress over a period of time.
     * 
     * @return void
     */
    public function up(): void
    {
        Schema::create('challenges', function (Blueprint $table) {
            $table->id();
            $table->string('category');
            $table->string('tag');
            $table->string('title');
            $table->timestamps();
        });
    }

     /**
     * Reverse the migrations.
     * 
     * This migration drops the 'challenges' table when rolling back.
     * Using dropIfExists prevents errors if the table doesn't exist.
     * 
     * @return void
     */
    public function down(): void
    {
        Schema::dropIfExists('challenges');
    }
};