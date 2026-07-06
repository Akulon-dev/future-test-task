<?php

namespace Database\Factories;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Models\Task;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Task>
 */
class TaskFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title'       => $this->faker->sentence(3),
            'description' => $this->faker->optional()->paragraph(),
            'due_date'    => $this->faker->optional()->dateTimeBetween('now', '+1 year'),
            'status'      => $this->faker->randomElement(TaskStatus::cases()),
            'priority'    => $this->faker->randomElement(TaskPriority::cases()),
            'category'    => $this->faker->optional()->randomElement(['Работа', 'Дом', 'Личное']),
        ];
    }
}
