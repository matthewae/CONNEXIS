<?php

namespace Database\Factories;

use App\Core\Access\DefaultRole;
use App\Core\Access\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => null,
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'is_active' => true,
            'must_change_password' => false,
        ];
    }

    /**
     * Give the account a role that covers the whole company.
     */
    public function withRole(DefaultRole $role): static
    {
        return $this->afterCreating(fn (User $user) => $user->assignRole(Role::fromDefault($role)));
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }

    public function withTemporaryPassword(): static
    {
        return $this->state(['must_change_password' => true]);
    }
}
