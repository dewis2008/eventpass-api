<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BookingResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {

        $isOwner = $request->user() !== null && $request->user()->id === $this->user_id;

        return [
            'id' => $this->id,
            'ticket_type_id' => $this->ticket_type_id,
            'quantity' => $this->quantity,
            'unit_price_cents' => $this->unit_price_cents,
            'status' => $this->status->value,

            'customer_email' => $this->when($isOwner, $this->customer_email),
        ];
    }
}
