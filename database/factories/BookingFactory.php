<?php

namespace Database\Factories;

use App\Models\Booking;
use App\Models\TicketType;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Booking>
 */
class BookingFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ticket_type_id' => TicketType::factory(),
            'user_id' => User::factory(),
            'unit_price_cents' => 8000,
            'status' => 'confirmed',
            'customer_email' => $this->faker->unique()
                ->safeEmail(),
            'quantity' => 2,
        ];
    }
}
