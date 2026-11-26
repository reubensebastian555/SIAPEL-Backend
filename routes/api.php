<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ApplicationController;
use App\Http\Controllers\Api\DocumentController;

/*
|--------------------------------------------------------------------------
| Public Routes
|--------------------------------------------------------------------------
*/

Route::post('/register', [AuthController::class, 'register'])
    ->middleware('throttle:5,1');

Route::post('/login', [AuthController::class, 'login'])
    ->middleware('throttle:10,1');

/*
|--------------------------------------------------------------------------
| Protected Routes
|--------------------------------------------------------------------------
*/

Route::middleware('auth:sanctum')->group(function () {

    // Authentication
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);

    // Application CRUD
    Route::apiResource('applications', ApplicationController::class);

    // Private Document Storage
    Route::post(
        '/applications/{application}/documents/{slot}',
        [DocumentController::class, 'store']
    );

    Route::get(
        '/applications/{application}/documents/{slot}',
        [DocumentController::class, 'show']
    );

    Route::delete(
        '/applications/{application}/documents/{slot}',
        [DocumentController::class, 'destroy']
    );

});
