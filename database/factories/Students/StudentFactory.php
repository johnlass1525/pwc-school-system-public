<?php

namespace Database\Factories\Students;

use App\Modules\Students\Enums\Sex;
use App\Modules\Students\Enums\StudentStatus;
use App\Modules\Students\Models\Student;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Student> */
class StudentFactory extends Factory
{
    protected $model = Student::class;

    public function definition(): array
    {
        $sex = fake()->randomElement(Sex::cases());

        return [
            'student_no' => fake()->unique()->numerify('1999-#####'),
            'last_name' => fake()->lastName(),
            'first_name' => fake()->firstName($sex->value),
            'middle_name' => fake()->lastName(),
            'birthdate' => fake()->dateTimeBetween('-20 years', '-5 years'),
            'sex' => $sex,
            'address' => fake()->address(),
            'contact_no' => fake()->numerify('09#########'),
            'status' => StudentStatus::Active,
        ];
    }
}
