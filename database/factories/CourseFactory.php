<?php

namespace Database\Factories;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Course>
 */
class CourseFactory extends Factory
{
    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->bothify('IF####')),
            'name' => fake()->sentence(3),
            'description' => fake()->paragraph(),
            'semester' => 'Gasal 2026/2027',
            'enrollment_key' => fake()->bothify('key-####'),
            'is_visible' => true,
        ];
    }

    /** Enroll a user with the given role after creating. */
    public function withMember(User $user, string $role = Enrollment::ROLE_STUDENT): static
    {
        return $this->afterCreating(fn (Course $course) => $course->members()->attach($user->id, [
            'role_in_course' => $role,
            'enrolled_at' => now(),
        ]));
    }
}
