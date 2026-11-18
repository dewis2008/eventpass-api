<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTicketTypeRequest;
use App\Http\Resources\TicketTypeResource;
use App\Models\Event;
use App\Services\TicketTypeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class TicketTypeController extends Controller
{
    public function store(
        StoreTicketTypeRequest $request,
        Event $event,
        TicketTypeService $ticketTypeService
    ): JsonResponse {
        Gate::authorize('manageTickets', $event);
        $data = $request->validated();

        $ticketType = $ticketTypeService->create(
            $event,
            $data
        );

        return response()
            ->json(['ticketType' => new TicketTypeResource($ticketType)])
            ->setStatusCode(201);
    }
}
