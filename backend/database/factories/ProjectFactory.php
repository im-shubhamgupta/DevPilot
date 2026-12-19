<?php

namespace Database\Factories;

use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Project>
 */
class ProjectFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->words(2, true),
            'description' => null,
            'created_by' => User::factory(),
        ];
    }

    /**
     * Create the project with the given user as creator and member.
     */
    public function ownedBy(User $user): static
    {
        return $this->state(['created_by' => $user->id])
            ->afterCreating(fn (Project $project) => $project->members()->attach($user->id));
    }
}
