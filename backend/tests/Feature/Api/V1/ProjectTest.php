<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1;

use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProjectTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_sees_only_own_projects(): void
    {
        $user = User::factory()->create();
        $mine = Project::factory()->ownedBy($user)->create(['name' => 'Mine']);
        Project::factory()->ownedBy(User::factory()->create())->create(['name' => 'Other']);

        $this->actingAs($user)->getJson('/api/v1/projects')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $mine->id);
    }

    public function test_creator_becomes_member(): void
    {
        $user = User::factory()->create();

        $id = $this->actingAs($user)->postJson('/api/v1/projects', ['name' => 'Personal'])
            ->assertCreated()
            ->json('data.id');

        $this->assertTrue(Project::findOrFail($id)->hasMember($user));
    }

    public function test_project_name_is_required(): void
    {
        $this->actingAs(User::factory()->create())
            ->postJson('/api/v1/projects', ['name' => ''])
            ->assertStatus(422)
            ->assertJsonValidationErrors('name');
    }
}
