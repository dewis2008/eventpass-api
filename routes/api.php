<?php

use App\Http\Controllers\Api\EventController;
use App\Http\Controllers\Api\TicketTypeController;
use App\Http\Controllers\Api\BookingController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::apiResource('events', EventController::class);

Route::post('events/{event}/ticket-types', [TicketTypeController::class, 'store']);

Route::post('ticket-types/{ticketType}/bookings', [BookingController::class, 'store']);

Route::patch('bookings/{booking}/cancel', [BookingController::class, 'cancel']);
