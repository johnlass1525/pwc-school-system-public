<?php

namespace Database\Factories\Students;

use App\Modules\Students\Models\Guardian;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Guardian> */
class GuardianFactory extends Factory
{
    protected $model = Guardian::class;

    public function definition(): array
    {
        return [
            'last_name' => fake()->lastName(),
            'first_name' => fake()->firstName(),
            'contact_no' => fake()->numerify('09#########'),
            'occupation' => fake()->jobTitle(),
        ];
    }
}
