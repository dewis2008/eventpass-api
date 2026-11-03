<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTicketTypeRequest;
use App\Models\Event;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class TicketTypeController extends Controller
{
    public function store(StoreTicketTypeRequest $request, Event $event): JsonResponse
    {
        Gate::authorize('manageTickets', $event);
        $data = $request->validated();

        return DB::transaction(function () use ($data, $event) {

            $lockedEvent = Event::query()->lockForUpdate()->findOrFail($event->id);

            $allocated = $lockedEvent->ticketTypes()->sum('quantity');

            if ($allocated + $data['quantity'] > $lockedEvent->capacity) {
                throw ValidationException::withMessages([
                    'quantity' => ['Ticket quantity exceeds event capacity.'],
                ]);
            }

            $ticketType = $lockedEvent->ticketTypes()->create($data);
            return response()->json(['ticketType' => $ticketType])->setStatusCode(201);
        });


    }
}
