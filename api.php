<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SoftwareController;
use Illuminate\Support\Facades\Route;

// ─── Auth Routes (Public) ─────────────────────────────────────────
Route::post('/register',        [AuthController::class, 'register']);
Route::post('/login',           [AuthController::class, 'login']);
Route::get('/verify-email',     [AuthController::class, 'verifyEmail']);
Route::post('/forgot-password', [AuthController::class, 'forgotPassword']);
Route::post('/reset-password',  [AuthController::class, 'resetPassword']);

// ─── Software Routes (Public read) ────────────────────────────────
Route::get('/software',         [SoftwareController::class, 'index']);
Route::get('/software/{id}',    [SoftwareController::class, 'show']);

// ─── Protected Routes (JWT required) ──────────────────────────────
Route::middleware('auth.jwt')->group(function () {
    Route::post('/logout',      [AuthController::class, 'logout']);

    // Profile
    Route::get('/profile',              [ProfileController::class, 'show']);
    Route::put('/profile',              [ProfileController::class, 'update']);
    Route::post('/profile/picture',     [ProfileController::class, 'uploadPicture']);
    Route::put('/profile/password',     [ProfileController::class, 'changePassword']);

    // Software CRUD (auth)
    Route::post('/software',            [SoftwareController::class, 'store']);
    Route::post('/software/{id}',       [SoftwareController::class, 'update']);   // POST with _method=PUT for multipart
    Route::delete('/software/{id}',     [SoftwareController::class, 'destroy']);
    Route::get('/my-software',          [SoftwareController::class, 'mySoftware']);
});
