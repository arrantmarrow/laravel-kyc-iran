<?php

use Illuminate\Support\Facades\Route;
use KycIran\Http\Controllers\AdminController;
use KycIran\Http\Controllers\KycController;

Route::get('status', [KycController::class, 'status']);
Route::post('otp', [KycController::class, 'sendOtp']);
Route::post('steps/{step}', [KycController::class, 'submit']);

Route::prefix('admin')->middleware('can:' . config('kyc.routes.admin_gate', 'manage-kyc'))->group(function () {
    Route::get('requests', [AdminController::class, 'index']);
    Route::get('users/{user}', [AdminController::class, 'show'])->whereNumber('user');
    Route::delete('users/{user}', [AdminController::class, 'destroy'])->whereNumber('user');
    Route::post('steps/{id}/approve', [AdminController::class, 'approve'])->whereNumber('id');
    Route::post('steps/{id}/reject', [AdminController::class, 'reject'])->whereNumber('id');
    Route::get('files/{id}', [AdminController::class, 'file'])->whereNumber('id');
    Route::get('audit', [AdminController::class, 'audit']);
});
