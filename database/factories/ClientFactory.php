<?php

namespace Database\Factories;

use App\Core\Projects\ClientType;
use App\Core\Projects\Models\Client;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Client>
 */
class ClientFactory extends Factory
{
    protected $model = Client::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->company(),
            'type' => fake()->randomElement(ClientType::cases()),
            'contact_name' => fake()->name(),
            'phone' => fake()->phoneNumber(),
            'email' => null,
            'address' => fake()->address(),
        ];
    }
}
