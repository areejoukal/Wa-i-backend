<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations: Create the ai_chat_histories table
     * Stores conversation history between users and the AI assistant
     * Includes user messages, AI responses, and conversation context
     */
    public function up(): void
    {
        Schema::create('ai_chat_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->text('user_message');
            $table->text('ai_response');
            $table->string('context')->nullable(); // mood, tasks, goals, etc.
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations: Drop the ai_chat_histories table
     */
    public function down(): void
    {
        Schema::dropIfExists('ai_chat_histories');
    }
};