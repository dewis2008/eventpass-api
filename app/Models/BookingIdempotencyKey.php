<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BookingIdempotencyKey extends Model
{
    protected $fillable = [
        'user_id',
        'key',
        'request_hash',
        'booking_id',
    ];
}
