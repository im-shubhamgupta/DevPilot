<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\Logbook;

use App\Models\Project;
use App\Models\User;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Subclasses pick the database trait: RefreshDatabase normally, DatabaseTruncation when
 * a test needs committed rows (InnoDB FULLTEXT ignores uncommitted changes).
 */
abstract class LogbookTestCase extends TestCase
{
    protected User $user;

    protected Project $project;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('logbook');
        $this->user = User::factory()->create();
        $this->project = Project::factory()->ownedBy($this->user)->create();
        $this->actingAs($this->user);
    }

    protected function url(string $path = ''): string
    {
        return "/api/v1/projects/{$this->project->id}/logbook/{$path}";
    }

    protected function createNote(string $path, string $content = ''): TestResponse
    {
        return $this->postJson($this->url('notes'), ['path' => $path, 'content' => $content]);
    }

    protected function disk(): Filesystem
    {
        return Storage::disk('logbook');
    }

    protected function file(string $path): string
    {
        return $this->project->id.'/'.$path;
    }
}
