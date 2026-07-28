<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations: Create the settings table
     * Stores user-specific settings and preferences in key-value format
     * Organized by groups for better categorization
     */
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('group')->default('general');
            $table->string('key');
            $table->text('value')->nullable();
            $table->timestamps();
            
            $table->unique(['user_id', 'key']);
            $table->index(['user_id', 'group']);
        });
    }

    /**
     * Reverse the migrations: Drop the settings table
     */
    public function down(): void
    {
        Schema::dropIfExists('settings');
    }
};