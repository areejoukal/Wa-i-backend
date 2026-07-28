<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
*/

Route::get('/login', function () {
    return response()->json([
        'message' => 'This is API server. Please use /api/login for authentication',
        'api_endpoints' => [
            'POST /api/register' => 'Register new user',
            'POST /api/login' => 'Login user',
            'GET /api/user' => 'Get user info (requires token)',
            'POST /api/logout' => 'Logout user (requires token)'
        ]
    ]);
})->name('login');

Route::get('/', function () {
    return response()->json([
        'app' => 'Wa\'ei API',
        'version' => '1.0.0',
        'status' => 'running',
        'documentation' => 'Use Postman to test the API endpoints'
    ]);
});