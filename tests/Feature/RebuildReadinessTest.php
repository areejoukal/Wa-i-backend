<?php

namespace Tests\Feature;

use App\Models\Achievement;
use App\Models\AIChatHistory;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * اختبارات جاهزية إعادة البناء (المرحلة الخامسة).
 *
 * بنفس أسلوب AuthSecurityTest وOwnershipSecurityTest: مخطط SQLite
 * مصغر in-memory لأن migrations المشروع الكاملة لا تعمل على SQLite.
 */
class RebuildReadinessTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.key' => 'base64:' . base64_encode(random_bytes(32)),
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'cache.default' => 'array',
        ]);
        DB::purge('sqlite');
        DB::reconnect('sqlite');

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('profile_image')->nullable();
            $table->text('bio')->nullable();
            $table->string('role')->default('user');
            $table->boolean('is_active')->default(true);
            $table->string('remember_token', 100)->nullable();
            $table->timestamp('remember_token_expires_at')->nullable();
            $table->timestamps();
        });

        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->morphs('tokenable');
            $table->string('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('type')->nullable();
            $table->text('message')->nullable();
            $table->string('link')->nullable();
            $table->boolean('is_read')->default(false);
            $table->timestamp('read_at')->nullable();
            $table->json('data')->nullable();
            $table->timestamps();
        });

        Schema::create('achievements', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->date('date');
            $table->integer('percentage')->default(0);
            $table->string('category')->nullable();
            $table->timestamps();
        });

        Schema::create('ai_chat_histories', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->text('user_message');
            $table->text('ai_response');
            $table->string('context')->nullable();
            $table->timestamps();
        });
    }

    private function createUser(string $email): User
    {
        return User::forceCreate([
            'name' => 'مستخدمة اختبار',
            'email' => $email,
            'email_verified_at' => now(),
            'password' => Hash::make('password123'),
            'role' => 'user',
            'is_active' => true,
        ]);
    }

    public function test_unread_count_route_is_not_captured_as_notification_id(): void
    {
        $owner = $this->createUser('owner@example.com');
        $other = $this->createUser('other@example.com');
        Notification::forceCreate(['user_id' => $owner->id, 'message' => 'أ', 'is_read' => false]);
        Notification::forceCreate(['user_id' => $owner->id, 'message' => 'ب', 'is_read' => false]);
        Notification::forceCreate(['user_id' => $owner->id, 'message' => 'ج', 'is_read' => true]);
        Notification::forceCreate(['user_id' => $other->id, 'message' => 'د', 'is_read' => false]);
        Sanctum::actingAs($owner);

        $response = $this->getJson('/api/notifications/unread-count');

        $response->assertOk();
        $this->assertSame(2, $response->json('count'));
    }

    public function test_achievement_destroy_is_owner_only(): void
    {
        $owner = $this->createUser('owner@example.com');
        $other = $this->createUser('other@example.com');
        $achievement = Achievement::forceCreate([
            'user_id' => $owner->id,
            'date' => now()->toDateString(),
            'percentage' => 80,
        ]);

        Sanctum::actingAs($other);
        $this->deleteJson('/api/achievements/' . $achievement->id)->assertStatus(404);
        $this->assertDatabaseHas('achievements', ['id' => $achievement->id]);

        Sanctum::actingAs($owner);
        $this->deleteJson('/api/achievements/' . $achievement->id)->assertOk();
        $this->assertDatabaseMissing('achievements', ['id' => $achievement->id]);
    }

    public function test_ai_history_returns_only_own_conversations(): void
    {
        $owner = $this->createUser('owner@example.com');
        $other = $this->createUser('other@example.com');
        AIChatHistory::forceCreate([
            'user_id' => $owner->id,
            'user_message' => 'رسالتي',
            'ai_response' => 'ردي',
            'context' => 'general',
        ]);
        $foreign = AIChatHistory::forceCreate([
            'user_id' => $other->id,
            'user_message' => 'رسالة غيري',
            'ai_response' => 'رد غيري',
            'context' => 'general',
        ]);
        Sanctum::actingAs($owner);

        $response = $this->getJson('/api/ai/history');

        $response->assertOk();
        $history = $response->json('data.history');
        $this->assertCount(1, $history);
        $this->assertSame('رسالتي', $history[0]['user_message']);

        // حذف محادثة الغير يفشل، وحذف محادثتي ينجح
        $this->deleteJson('/api/ai/history/' . $foreign->id)->assertStatus(404);
        $this->deleteJson('/api/ai/history/' . $history[0]['id'])->assertOk();
    }

    public function test_validation_errors_return_422_not_500(): void
    {
        $owner = $this->createUser('owner@example.com');
        Sanctum::actingAs($owner);

        // limit أكبر من الحد الأقصى يجب أن يرجع 422 بصيغة موحدة
        $response = $this->getJson('/api/ai/history?limit=500');

        $response->assertStatus(422);
        $this->assertFalse($response->json('success'));
    }
}
