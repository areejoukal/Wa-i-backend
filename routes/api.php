<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\API\AuthController;
use App\Http\Controllers\API\ForgotPasswordController;
use App\Http\Controllers\API\RememberMeController;
use App\Http\Controllers\API\SocialLoginController;
use App\Http\Controllers\API\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\API\MoodController;
use App\Http\Controllers\API\TaskController;
use App\Http\Controllers\API\CalendarController;
use App\Http\Controllers\API\AchievementController;
use App\Http\Controllers\API\BrainDumpController;
use App\Http\Controllers\API\AIChatController;
use App\Http\Controllers\API\NotificationController;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\Request;
use App\Http\Controllers\API\ChallengeController;
use App\Http\Controllers\API\UserController; 
use App\Http\Controllers\API\ReminderController;



// General (without documentation)

Route::post('/check-email', [AuthController::class, 'checkEmail'])->middleware('throttle:10,1');
Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:5,1');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1');

Route::post('/auto-login', [RememberMeController::class, 'autoLogin'])->middleware('throttle:10,1');
Route::get('/email/verify', [AuthController::class, 'verifyEmail']);
Route::post('/email/verification-notification', [AuthController::class, 'resendVerification'])->middleware('throttle:5,1');
Route::post('/forgot-password', [ForgotPasswordController::class, 'sendResetLink'])->middleware('throttle:5,1');
Route::post('/reset-password', [ForgotPasswordController::class, 'resetPassword'])->middleware('throttle:5,1');

Route::get('/auth/{provider}/redirect', [SocialLoginController::class, 'redirectToProvider']);
Route::get('/auth/{provider}/callback', [SocialLoginController::class, 'handleProviderCallback']);


//  Email Verification

Route::get('/email/verify/{id}/{hash}', function ($id, $hash) {
    $user = \App\Models\User::find($id);
    
    if (!$user) {
        return "
        <!DOCTYPE html>
        <html dir='rtl'>
        <head>
            <meta charset='UTF-8'>
            <title>خطأ - وعي</title>
            <style>
                body { font-family: 'Cairo', sans-serif; background: #2C4A4A; display: flex; justify-content: center; align-items: center; height: 100vh; margin: 0; }
                .card { background: white; padding: 40px; border-radius: 20px; text-align: center; max-width: 400px; }
                h1 { color: #e74c3c; }
                .btn { background: #2C4A4A; color: white; padding: 12px 24px; text-decoration: none; border-radius: 10px; display: inline-block; margin-top: 20px; }
            </style>
        </head>
        <body>
            <div class='card'>
                <h1>خطأ</h1>
                <p>المستخدم غير موجود أو الرابط غير صالح.</p>
                <a href='".env('APP_URL')."/Login.html' class='btn'>العودة لتسجيل الدخول</a>
            </div>
        </body>
        </html>
        ";
    }
    
    if (!hash_equals(sha1($user->getEmailForVerification()), $hash)) {
        return "
        <!DOCTYPE html>
        <html dir='rtl'>
        <head>
            <meta charset='UTF-8'>
            <title>خطأ - وعي</title>
            <style>
                body { font-family: 'Cairo', sans-serif; background: #2C4A4A; display: flex; justify-content: center; align-items: center; height: 100vh; margin: 0; }
                .card { background: white; padding: 40px; border-radius: 20px; text-align: center; max-width: 400px; }
                h1 { color: #e74c3c; }
                .btn { background: #2C4A4A; color: white; padding: 12px 24px; text-decoration: none; border-radius: 10px; display: inline-block; margin-top: 20px; }
            </style>
        </head>
        <body>
            <div class='card'>
                <h1>رابط غير صالح</h1>
                <p>رابط التفعيل غير صحيح أو منتهي الصلاحية.</p>
                <a href='".env('APP_URL')."/Login.html' class='btn'>العودة لتسجيل الدخول</a>
            </div>
        </body>
        </html>
        ";
    }
    
    if (!$user->hasVerifiedEmail()) {
        $user->markEmailAsVerified();
        return "
        <!DOCTYPE html>
        <html dir='rtl'>
        <head>
            <meta charset='UTF-8'>
            <title>تم التفعيل - وعي</title>
            <style>
                body { font-family: 'Cairo', sans-serif; background: #2C4A4A; display: flex; justify-content: center; align-items: center; height: 100vh; margin: 0; }
                .card { background: white; padding: 40px; border-radius: 20px; text-align: center; max-width: 400px; }
                h1 { color: #27ae60; }
                .btn { background: #2C4A4A; color: white; padding: 12px 24px; text-decoration: none; border-radius: 10px; display: inline-block; margin-top: 20px; }
            </style>
        </head>
        <body>
            <div class='card'>
                <h1>تم التفعيل بنجاح!</h1>
                <p>تم التحقق من بريدك الإلكتروني. يمكنك الآن تسجيل الدخول.</p>
                <a href='".env('APP_URL')."/Login.html' class='btn'>🔐 تسجيل الدخول</a>
            </div>
        </body>
        </html>
        ";
    }
    
    return "
    <!DOCTYPE html>
    <html dir='rtl'>
    <head>
        <meta charset='UTF-8'>
        <title>البريد مفعل - وعي</title>
        <style>
            body { font-family: 'Cairo', sans-serif; background: #2C4A4A; display: flex; justify-content: center; align-items: center; height: 100vh; margin: 0; }
            .card { background: white; padding: 40px; border-radius: 20px; text-align: center; max-width: 400px; }
            h1 { color: #27ae60; }
            .btn { background: #2C4A4A; color: white; padding: 12px 24px; text-decoration: none; border-radius: 10px; display: inline-block; margin-top: 20px; }
        </style>
    </head>
    <body>
        <div class='card'>
            <h1>بريدك مفعل بالفعل!</h1>
            <p>يمكنك تسجيل الدخول مباشرة.</p>
            <a href='".env('APP_URL')."/Login.html' class='btn'>تسجيل الدخول</a>
        </div>
    </body>
    </html>
    ";
})->name('verification.verify');

Route::post('/email/verification-notification', function (Request $request) {
    $request->user()->sendEmailVerificationNotification();
    return response()->json([
        'success' => true,
        'message' => 'تم إرسال رابط التحقق إلى بريدك الإلكتروني'
    ]);
})->middleware(['auth:sanctum', 'throttle:5,1'])->name('verification.send');

Route::middleware('auth:sanctum')->group(function () {
    
    //  Authentication 
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/user', [AuthController::class, 'user']);
    Route::put('/user/profile', [AuthController::class, 'updateProfile']);
    Route::post('/user/profile-image', [UserController::class, 'updateProfileImage']);
    Route::put('/user/change-password', [AuthController::class, 'changePassword']);
    
    //  Control Panel
    Route::get('/dashboard', [AdminDashboardController::class, 'index']);
    Route::get('/dashboard/statistics', [AdminDashboardController::class, 'statistics']);
    
    //  Mood management
    Route::prefix('mood')->group(function () {
        Route::post('/store', [MoodController::class, 'store']);
        Route::get('/weekly', [MoodController::class, 'getWeeklyMood']);
        Route::get('/by-date', [MoodController::class, 'getMoodByDate']);
        Route::get('/analytics', [MoodController::class, 'getMoodAnalytics']);
        Route::get('/history', [MoodController::class, 'getMoodHistory']);
        Route::delete('/{id}', [MoodController::class, 'destroy']);
    });
    
    //  Task Management
    Route::prefix('tasks')->group(function () {
        Route::get('/', [TaskController::class, 'index']);
        Route::post('/store', [TaskController::class, 'store']);
        Route::put('/{id}', [TaskController::class, 'update']);
        Route::delete('/{id}', [TaskController::class, 'destroy']);
        Route::patch('/{id}/toggle', [TaskController::class, 'toggleComplete']);
        Route::get('/statistics', [TaskController::class, 'statistics']);
        Route::get('/today', [TaskController::class, 'getTodayTasks']);
        Route::get('/upcoming', [TaskController::class, 'getUpcomingTasks']);
        Route::get('/{id}', [TaskController::class, 'show']);
    });
    
    //  Calendar Management
    Route::prefix('calendar')->group(function () {
        Route::get('/events', [CalendarController::class, 'index']);
        Route::post('/events', [CalendarController::class, 'store']);
        Route::put('/events/{id}', [CalendarController::class, 'update']);
        Route::delete('/events/{id}', [CalendarController::class, 'destroy']);
        Route::get('/today', [CalendarController::class, 'getTodayEvents']);
        Route::get('/month/{year}/{month}', [CalendarController::class, 'getMonthEvents']);
        Route::patch('/events/{id}/complete', [CalendarController::class, 'markAsCompleted']);
        Route::post('/events/{id}/reminder', [CalendarController::class, 'setReminder']);
    });
    
    //  Achievement Management
    Route::prefix('achievements')->group(function () {
        Route::get('/weekly', [AchievementController::class, 'getWeeklyData']);
        Route::post('/store', [AchievementController::class, 'store']);
        Route::get('/statistics', [AchievementController::class, 'getStatistics']);
        Route::get('/history', [AchievementController::class, 'getHistory']);
        Route::put('/{id}', [AchievementController::class, 'update']);
        Route::delete('/{id}', [AchievementController::class, 'destroy']);
    });
    
    //  Mental Dump Box
    Route::prefix('brain-dump')->group(function () {
        Route::get('/', [BrainDumpController::class, 'index']);
        Route::get('/active', [BrainDumpController::class, 'getActive']);
        Route::post('/store', [BrainDumpController::class, 'store']);
        Route::delete('/{id}', [BrainDumpController::class, 'destroy']);
        Route::patch('/{id}/clear', [BrainDumpController::class, 'markAsCleared']);
        Route::patch('/{id}/restore', [BrainDumpController::class, 'restore']);
    });

    // artificial intelligence
    Route::prefix('ai')->middleware('throttle:20,1')->group(function () {
        Route::post('/reflection', [AIChatController::class, 'generateReflection']);
        Route::post('/generate-notification', [AIChatController::class, 'generateNotification']); 
        Route::post('/generate-motivation', [AIChatController::class, 'generateMotivationalMessage']);
        Route::post('/chat', [AIChatController::class, 'chat']);
        Route::post('/analyze-mood', [AIChatController::class, 'analyzeMood']);
        Route::post('/suggest-tasks', [AIChatController::class, 'suggestTasks']);
        Route::post('/motivational-quote', [AIChatController::class, 'getMotivationalQuote']);
        Route::post('/mental-training', [AIChatController::class, 'mentalTraining']);
        Route::post('/weekly-review', [AIChatController::class, 'weeklyReview']);
        Route::post('/retry', [AIChatController::class, 'retryChat']);
        Route::get('/history', [AIChatController::class, 'getHistory']);
        Route::delete('/history/{id}', [AIChatController::class, 'deleteHistory']);
    });
    
    // notifications
    Route::prefix('notifications')->group(function () {
        Route::post('/ai/generate-notification', [AIChatController::class, 'generateNotification'])->middleware('throttle:20,1');
        Route::get('/', [NotificationController::class, 'index']);
        Route::post('/', [NotificationController::class, 'store']);
        // المسار الثابت قبل الديناميكي حتى لا يلتقط unread-count كمعرف
        Route::get('/unread-count', [NotificationController::class, 'unreadCount']);
        Route::patch('/read-all', [NotificationController::class, 'markAllAsRead']);
        Route::get('/{id}', [NotificationController::class, 'show'])->whereNumber('id');
        Route::put('/{id}', [NotificationController::class, 'update'])->whereNumber('id');
        Route::patch('/{id}/read', [NotificationController::class, 'markAsRead'])->whereNumber('id');
        Route::delete('/{id}', [NotificationController::class, 'destroy'])->whereNumber('id');
    });

    // User Challenges

    Route::prefix('challenges')->middleware(['auth:sanctum'])->group(function () {
        Route::post('/uncomplete', [ChallengeController::class, 'uncomplete']);
        Route::get('/get-dates/{challengeId}', [ChallengeController::class, 'getChallengeDates']);
        Route::delete('/remove-from-date', [ChallengeController::class, 'removeChallengeForDate']);
        Route::post('/remove-from-date', [ChallengeController::class, 'removeChallengeForDate']);
        Route::post('/add-for-date', [ChallengeController::class, 'addChallengeForDate']);
        Route::post('/check-exists', [ChallengeController::class, 'checkChallengeExists']);
        Route::get('/', [ChallengeController::class, 'index']);
        Route::get('/progress', [ChallengeController::class, 'progress']);
        Route::post('/add', [ChallengeController::class, 'addChallenge']);
        Route::post('/add-to-library', [ChallengeController::class, 'addToLibrary']);
        Route::post('/user/add', [ChallengeController::class, 'addUserChallenge']);
        Route::patch('/user-challenges/update-task', [ChallengeController::class, 'updateTaskId']);
        Route::post('/complete/{challengeId}', [ChallengeController::class, 'completeDay']);
        Route::put('/{id}/reminder', [ChallengeController::class, 'updateReminder']);
        Route::get('/user/{userId}', [ChallengeController::class, 'getUserChallenges']);
        Route::get('/user/{userId}/progress', [ChallengeController::class, 'getUserProgress']);
        Route::delete('/remove/{challengeId}', [ChallengeController::class, 'removeChallenge']);
        Route::delete('/user/remove/{challengeId}', [ChallengeController::class, 'removeUserChallenge']);
        Route::post('/challenges/uncomplete', [ChallengeController::class, 'uncomplete']);
        Route::put('/{id}/update-completed-days', [ChallengeController::class, 'updateCompletedDays']);
        
    });
    
    Route::prefix('reminders')->group(function () {
        Route::get('/', [ReminderController::class, 'index']);
        Route::get('/pending', [ReminderController::class, 'getPending']);
        Route::patch('/{id}/mark-sent', [ReminderController::class, 'markAsSent']);
        Route::patch('/{id}/mark-read', [ReminderController::class, 'markAsRead']);
        Route::delete('/{id}', [ReminderController::class, 'destroy']);
    });
    
}); 


// Additional [resources] for testing and development
Route::get('/health', function () {
    return response()->json([
        'status' => 'healthy',
        'timestamp' => now()->toDateTimeString(),
        'app_name' => env('APP_NAME', 'Wa\'ei')
    ]);
});

Route::get('/test-connection', function () {
    return response()->json([
        'success' => true,
        'message' => 'API is working properly! '
    ]);
});


