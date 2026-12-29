<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * اختبارات أمان الحسابات (المرحلة الثانية).
 *
 * ملاحظة: migrations المشروع الكاملة لا تعمل على SQLite
 * (فيها أوامر MySQL مثل SET FOREIGN_KEY_CHECKS)، لذلك يبنى هنا
 * مخطط مصغر للجداول التي تحتاجها مسارات المصادقة فقط،
 * على SQLite in-memory، دون لمس قاعدة البيانات الحقيقية.
 */
class AuthSecurityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.key' => 'base64:' . base64_encode(random_bytes(32)),
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'cache.default' => 'array',
            'mail.default' => 'array',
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

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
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

        Mail::fake();
    }

    private function createUser(array $overrides = []): User
    {
        return User::forceCreate(array_merge([
            'name' => 'مستخدمة اختبار',
            'email' => 'test@example.com',
            'email_verified_at' => now(),
            'password' => Hash::make('password123'),
            'is_active' => true,
        ], $overrides));
    }

    public function test_forgot_password_never_returns_reset_link_and_is_uniform(): void
    {
        $this->createUser();

        $known = $this->postJson('/api/forgot-password', ['email' => 'test@example.com']);
        $unknown = $this->postJson('/api/forgot-password', ['email' => 'nobody@example.com']);

        $known->assertOk()->assertJsonMissing(['reset_link' => true]);
        $this->assertArrayNotHasKey('reset_link', $known->json());
        $this->assertArrayNotHasKey('reset_link', $unknown->json());
        $this->assertSame($known->json('message'), $unknown->json('message'));
        $this->assertSame($known->status(), $unknown->status());

        // التوكن المحفوظ hash بصيغة sha256 وليس النص الصريح
        $stored = DB::table('password_reset_tokens')->where('email', 'test@example.com')->value('token');
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $stored);
    }

    public function test_login_error_is_uniform_for_unknown_email_and_wrong_password(): void
    {
        $this->createUser();

        $unknown = $this->postJson('/api/login', [
            'email' => 'nobody@example.com',
            'password' => 'password123',
        ]);
        $wrong = $this->postJson('/api/login', [
            'email' => 'test@example.com',
            'password' => 'wrong-password',
        ]);

        $unknown->assertStatus(401);
        $wrong->assertStatus(401);
        $this->assertSame($unknown->json('message'), $wrong->json('message'));
    }

    public function test_register_issues_no_usable_token_before_verification(): void
    {
        $response = $this->postJson('/api/register', [
            'name' => 'جديدة',
            'email' => 'new@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $response->assertCreated();
        $this->assertNull($response->json('token'));
        $this->assertDatabaseHas('users', ['email' => 'new@example.com', 'email_verified_at' => null]);
        $this->assertSame(0, DB::table('personal_access_tokens')->count());
    }

    public function test_remember_token_is_hashed_rotated_and_old_one_invalidated(): void
    {
        $user = $this->createUser();

        $login = $this->postJson('/api/login', [
            'email' => 'test@example.com',
            'password' => 'password123',
            'remember_me' => true,
        ]);
        $login->assertOk();
        $firstToken = $login->json('remember_token');
        $this->assertNotEmpty($firstToken);

        // المحفوظ hash فقط، مع تاريخ انتهاء
        $user->refresh();
        $this->assertNotSame($firstToken, $user->remember_token);
        $this->assertSame(hash('sha256', $firstToken), $user->remember_token);
        $this->assertNotNull($user->remember_token_expires_at);

        $auto = $this->postJson('/api/auto-login', ['remember_token' => $firstToken]);
        $auto->assertOk();
        $secondToken = $auto->json('remember_token');
        $this->assertNotEmpty($secondToken);
        $this->assertNotSame($firstToken, $secondToken);

        // القديم أبطل بعد التدوير، والجديد يعمل
        $this->postJson('/api/auto-login', ['remember_token' => $firstToken])->assertStatus(401);
        $this->postJson('/api/auto-login', ['remember_token' => $secondToken])->assertOk();
    }

    public function test_password_reset_revokes_all_sessions(): void
    {
        $user = $this->createUser();
        $user->createToken('auth_token');
        $user->forceFill([
            'remember_token' => hash('sha256', 'remember-plain'),
            'remember_token_expires_at' => now()->addDays(30),
        ])->save();

        $plainResetToken = 'reset-token-plain-value';
        DB::table('password_reset_tokens')->insert([
            'email' => 'test@example.com',
            'token' => hash('sha256', $plainResetToken),
            'created_at' => now(),
        ]);

        $this->postJson('/api/reset-password', [
            'email' => 'test@example.com',
            'token' => $plainResetToken,
            'password' => 'newpassword123',
            'password_confirmation' => 'newpassword123',
        ])->assertOk();

        $user->refresh();
        $this->assertSame(0, $user->tokens()->count());
        $this->assertNull($user->remember_token);
        $this->assertNull($user->remember_token_expires_at);
        $this->assertTrue(Hash::check('newpassword123', $user->password));
    }
}
