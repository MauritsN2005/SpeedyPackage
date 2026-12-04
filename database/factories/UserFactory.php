<?php

/*
 * Met deze factory maak ik gebruikers voor tests en oefendata.
 */

namespace Database\Factories;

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
     * Ik maak de hash één keer en gebruik hem voor de testaccounts die daarna volgen.
     */
    protected static ?string $password;

    /**
     * Standaard krijgt de testgebruiker een fictieve naam, een e-mailadres en een testwachtwoord.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Hiermee kan ik in een test een gebruiker maken die zijn e-mailadres nog moet bevestigen.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
