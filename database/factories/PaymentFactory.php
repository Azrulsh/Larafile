<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class PaymentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => UserFactory::new(),
            'role_id' => fn (array $attributes) => User::findOrFail($attributes['user_id'])->role_id,
            'payment_amount' => $this->faker->randomFloat(2, 1, 99),
        ];
    }
}
