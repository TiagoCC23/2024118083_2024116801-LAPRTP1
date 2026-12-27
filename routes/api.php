<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ReservaController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login'])->name('api.login');

Route::middleware('auth:sanctum')->name('api.')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::patch('/reservas/{reserva}/estado', [ReservaController::class, 'alterarEstado'])
        ->name('reservas.alterarEstado');
    Route::apiResource('reservas', ReservaController::class);
});
