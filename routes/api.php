<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BookingController;
use App\Http\Controllers\Api\EventController;
use App\Http\Controllers\Api\TicketTypeController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})
    ->middleware('auth:sanctum');

Route::middleware('auth:sanctum')
    ->get('/me', function (Request $request) {
        return response()->json(['user' => $request->user()]);
    });

Route::apiResource('events', EventController::class)
    ->only(['index', 'show']);
Route::apiResource('events', EventController::class)
    ->only(['store', 'update', 'destroy'])
    ->middleware('auth:sanctum');

Route::get('bookings/{booking}', [BookingController::class, 'show'])
    ->middleware('auth:sanctum');

Route::post('events/{event}/ticket-types', [TicketTypeController::class, 'store'])
    ->middleware('auth:sanctum');

Route::post('ticket-types/{ticketType}/bookings', [BookingController::class, 'store'])
    ->middleware('auth:sanctum');

Route::patch('bookings/{booking}/cancel', [BookingController::class, 'cancel'])
    ->middleware('auth:sanctum');
Route::patch('events/{event}/publish', [EventController::class, 'publish'])
    ->middleware('auth:sanctum');
Route::patch('events/{event}/cancel', [EventController::class, 'cancel'])
    ->middleware('auth:sanctum');

Route::post('register', [AuthController::class, 'register']);
Route::post('login', [AuthController::class, 'login']);
