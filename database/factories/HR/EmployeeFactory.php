<?php

namespace Database\Factories\HR;

use App\Modules\HR\Enums\EmploymentStatus;
use App\Modules\HR\Models\Employee;
use App\Modules\Students\Enums\Sex;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Employee> */
class EmployeeFactory extends Factory
{
    protected $model = Employee::class;

    public function definition(): array
    {
        $sex = fake()->randomElement(Sex::cases());

        return [
            'employee_no' => fake()->unique()->numerify('EMP-1999-####'),
            'last_name' => fake()->lastName(),
            'first_name' => fake()->firstName($sex->value),
            'middle_name' => fake()->lastName(),
            'birthdate' => fake()->dateTimeBetween('-60 years', '-22 years'),
            'sex' => $sex,
            'contact_no' => fake()->numerify('09#########'),
            'employment_status' => EmploymentStatus::Regular,
            'date_hired' => fake()->dateTimeBetween('-10 years', '-1 year'),
        ];
    }
}
