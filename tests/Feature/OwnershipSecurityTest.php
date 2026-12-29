<?php

namespace Tests\Feature;

use App\Models\Challenge;
use App\Models\Task;
use App\Models\User;
use App\Models\UserChallenge;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * اختبارات الملكية والتفويض (المرحلة الثالثة).
 *
 * بنفس أسلوب AuthSecurityTest: مخطط SQLite مصغر in-memory
 * لأن migrations المشروع الكاملة لا تعمل على SQLite.
 */
class OwnershipSecurityTest extends TestCase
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

        Schema::create('challenges', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('category')->nullable();
            $table->string('tag')->nullable();
            $table->timestamps();
        });

        Schema::create('tasks', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('challenge_id')->nullable();
            $table->string('title');
            $table->string('category')->nullable();
            $table->date('date')->nullable();
            $table->string('time')->nullable();
            $table->boolean('is_completed')->default(false);
            $table->string('note')->nullable();
            $table->timestamps();
        });

        Schema::create('user_challenges', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('challenge_id');
            $table->date('date')->nullable();
            $table->unsignedBigInteger('task_id')->nullable();
            $table->integer('completed_days')->default(0);
            $table->boolean('is_added')->default(true);
            $table->string('scheduled_time')->nullable();
            $table->boolean('is_active')->default(true);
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

        Schema::create('moods', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->timestamps();
        });
    }

    private function createUser(string $email, string $role = 'user'): User
    {
        return User::forceCreate([
            'name' => 'مستخدمة اختبار',
            'email' => $email,
            'email_verified_at' => now(),
            'password' => Hash::make('password123'),
            'role' => $role,
            'is_active' => true,
        ]);
    }

    public function test_user_cannot_create_task_for_another_user(): void
    {
        $owner = $this->createUser('owner@example.com');
        $victim = $this->createUser('victim@example.com');
        Sanctum::actingAs($owner);

        $response = $this->postJson('/api/tasks/store', [
            'title' => 'مهمة مزروعة',
            'date' => now()->toDateString(),
            'user_id' => $victim->id,
        ]);

        $response->assertCreated();
        $this->assertSame($owner->id, $response->json('data.user_id'));
        $this->assertDatabaseMissing('tasks', ['user_id' => $victim->id]);
    }

    public function test_user_cannot_read_another_users_challenges(): void
    {
        $owner = $this->createUser('owner@example.com');
        $victim = $this->createUser('victim@example.com');
        $challenge = Challenge::forceCreate(['title' => 'تحدي الضحية', 'category' => 'العقل']);
        UserChallenge::forceCreate([
            'user_id' => $victim->id,
            'challenge_id' => $challenge->id,
            'is_active' => true,
        ]);
        Sanctum::actingAs($owner);

        $response = $this->getJson('/api/challenges/user/' . $victim->id);

        $response->assertOk();
        // يرجع تحديات صاحب التوكن (فارغة) لا تحديات الضحية
        $this->assertSame([], $response->json('data'));
    }

    public function test_user_cannot_move_own_task_to_another_user_via_update(): void
    {
        $owner = $this->createUser('owner@example.com');
        $victim = $this->createUser('victim@example.com');
        $task = Task::forceCreate([
            'user_id' => $owner->id,
            'title' => 'مهمتي',
            'date' => now()->toDateString(),
        ]);
        Sanctum::actingAs($owner);

        $response = $this->putJson('/api/tasks/' . $task->id, [
            'title' => 'مهمتي المعدلة',
            'user_id' => $victim->id,
        ]);

        $response->assertOk();
        $this->assertSame($owner->id, $task->refresh()->user_id);
        $this->assertSame('مهمتي المعدلة', $task->title);
    }

    public function test_admin_dashboard_is_admin_only(): void
    {
        $regular = $this->createUser('regular@example.com');
        Sanctum::actingAs($regular);
        $this->getJson('/api/dashboard')->assertStatus(403);
        $this->getJson('/api/dashboard/statistics')->assertStatus(403);

        $admin = $this->createUser('admin@example.com', 'admin');
        Sanctum::actingAs($admin);
        $this->getJson('/api/dashboard')->assertOk();
        $this->getJson('/api/dashboard/statistics')->assertOk();
    }
}
