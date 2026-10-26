<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTicketTypeRequest;
use App\Models\Event;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;


class TicketTypeController extends Controller
{
    public function store(StoreTicketTypeRequest $request, Event $event): JsonResponse
    {
        $data = $request->validated();
        $allocated = $event->ticketTypes()->sum('quantity');

        if ($allocated + $data['quantity'] > $event->capacity) {
            throw ValidationException::withMessages([
                'quantity' => ['Ticket quantity exceeds event capacity.'],
            ]);
        }

        $ticketType = $event->ticketTypes()->create($data);
        return response()->json(['ticketType' => $ticketType])->setStatusCode(201);

    }
}
