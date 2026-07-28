<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations: Create the brain_dumps table
     * Stores user brain dump entries for capturing thoughts, ideas, and feelings
     * Can be marked as cleared when processed or addressed
     */
    public function up(): void
    {
        Schema::create('brain_dumps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->text('content');
            $table->boolean('is_cleared')->default(false);
            $table->timestamps();
        });
    }

     /**
     * Reverse the migrations: Drop the brain_dumps table
     */
    public function down(): void
    {
        Schema::dropIfExists('brain_dumps');
    }
};