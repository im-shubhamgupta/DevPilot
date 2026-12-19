<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\Logbook;

use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

class NoteTest extends LogbookTestCase
{
    use RefreshDatabase;

    public function test_create_note_writes_markdown_file_and_index(): void
    {
        $this->createNote('Work/Sprint Plan', 'Goals for [[Roadmap]] #sprint')
            ->assertCreated()
            ->assertJsonPath('data.path', 'Work/Sprint Plan.md')
            ->assertJsonPath('data.title', 'Sprint Plan')
            ->assertJsonPath('data.content', 'Goals for [[Roadmap]] #sprint');

        $this->assertSame('Goals for [[Roadmap]] #sprint', $this->disk()->get($this->file('Work/Sprint Plan.md')));
        $this->assertDatabaseHas('logbook_links', ['project_id' => $this->project->id, 'target_key' => 'roadmap']);
        $this->assertDatabaseHas('logbook_tags', ['project_id' => $this->project->id, 'tag' => 'sprint']);
    }

    public function test_duplicate_note_is_rejected(): void
    {
        $this->createNote('Plan')->assertCreated();

        $this->createNote('Plan.md')->assertStatus(409)->assertJsonPath('code', 'PATH_EXISTS');
    }

    public function test_path_traversal_is_rejected(): void
    {
        $this->createNote('../../escape')->assertStatus(422)->assertJsonPath('code', 'INVALID_PATH');
        $this->createNote('.hidden')->assertStatus(422)->assertJsonPath('code', 'INVALID_PATH');

        $this->assertSame([], $this->disk()->allFiles());
    }

    public function test_note_size_is_limited(): void
    {
        config(['logbook.max_note_bytes' => 10]);

        $this->createNote('Big', str_repeat('x', 11))->assertStatus(422)->assertJsonPath('code', 'NOTE_TOO_LARGE');
    }

    public function test_show_reads_from_disk_and_reindexes_external_edits(): void
    {
        $id = $this->createNote('Plan', 'old')->json('data.id');
        $this->disk()->put($this->file('Plan.md'), 'edited outside #external');

        $this->getJson($this->url("notes/{$id}"))
            ->assertOk()
            ->assertJsonPath('data.content', 'edited outside #external')
            ->assertJsonPath('data.hash', hash('sha256', 'edited outside #external'));

        $this->assertDatabaseHas('logbook_tags', ['note_id' => $id, 'tag' => 'external']);
    }

    public function test_show_removes_index_when_file_was_deleted_outside(): void
    {
        $id = $this->createNote('Plan')->json('data.id');
        $this->disk()->delete($this->file('Plan.md'));

        $this->getJson($this->url("notes/{$id}"))->assertNotFound();
        $this->assertDatabaseMissing('logbook_notes', ['id' => $id]);
    }

    public function test_update_saves_content_and_replaces_links(): void
    {
        $created = $this->createNote('Plan', '[[A]]')->json('data');

        $this->putJson($this->url("notes/{$created['id']}"), ['content' => '[[B]] #new', 'base_hash' => $created['hash']])
            ->assertOk()
            ->assertJsonPath('data.hash', hash('sha256', '[[B]] #new'));

        $this->assertSame('[[B]] #new', $this->disk()->get($this->file('Plan.md')));
        $this->assertDatabaseMissing('logbook_links', ['note_id' => $created['id'], 'target_key' => 'a']);
        $this->assertDatabaseHas('logbook_links', ['note_id' => $created['id'], 'target_key' => 'b']);
    }

    public function test_update_with_stale_hash_is_a_conflict(): void
    {
        $created = $this->createNote('Plan', 'v1')->json('data');
        $this->disk()->put($this->file('Plan.md'), 'changed elsewhere');

        $this->putJson($this->url("notes/{$created['id']}"), ['content' => 'mine', 'base_hash' => $created['hash']])
            ->assertStatus(409)
            ->assertJsonPath('code', 'NOTE_CONFLICT')
            ->assertJsonPath('current_hash', hash('sha256', 'changed elsewhere'));

        $this->assertSame('changed elsewhere', $this->disk()->get($this->file('Plan.md')));
    }

    public function test_update_accepts_empty_content(): void
    {
        $created = $this->createNote('Plan', 'text')->json('data');

        $this->putJson($this->url("notes/{$created['id']}"), ['content' => '', 'base_hash' => $created['hash']])->assertOk();

        $this->assertSame('', $this->disk()->get($this->file('Plan.md')));
    }

    public function test_move_renames_file_and_index(): void
    {
        $id = $this->createNote('Plan')->json('data.id');

        $this->patchJson($this->url("notes/{$id}/move"), ['path' => 'Archive/Old Plan'])
            ->assertOk()
            ->assertJsonPath('data.path', 'Archive/Old Plan.md')
            ->assertJsonPath('data.title', 'Old Plan');

        $this->assertTrue($this->disk()->exists($this->file('Archive/Old Plan.md')));
        $this->assertFalse($this->disk()->exists($this->file('Plan.md')));
    }

    public function test_move_onto_existing_note_is_rejected(): void
    {
        $id = $this->createNote('A')->json('data.id');
        $this->createNote('B');

        $this->patchJson($this->url("notes/{$id}/move"), ['path' => 'B'])->assertStatus(409);
    }

    public function test_delete_removes_file_and_index(): void
    {
        $id = $this->createNote('Plan', '#tag [[X]]')->json('data.id');

        $this->deleteJson($this->url("notes/{$id}"))->assertNoContent();

        $this->assertFalse($this->disk()->exists($this->file('Plan.md')));
        $this->assertDatabaseMissing('logbook_notes', ['id' => $id]);
        $this->assertDatabaseMissing('logbook_tags', ['note_id' => $id]);
    }

    public function test_backlinks_by_title_and_path(): void
    {
        $target = $this->createNote('Work/Roadmap')->json('data.id');
        $this->createNote('By Title', 'See [[Roadmap]]');
        $this->createNote('By Path', 'See [[work/roadmap|plan]]');
        $this->createNote('Unrelated', 'See [[Other]]');

        $titles = collect($this->getJson($this->url("notes/{$target}/backlinks"))->assertOk()->json('data'))->pluck('title')->all();

        $this->assertSame(['By Path', 'By Title'], $titles);
    }

    public function test_resolve_prefers_note_closest_to_root(): void
    {
        $this->createNote('Deep/Nested/Plan');
        $root = $this->createNote('Plan')->json('data.id');

        $this->getJson($this->url('resolve?target='.urlencode('Plan#Goals')))->assertOk()->assertJsonPath('data.id', $root);
        $this->getJson($this->url('resolve?target=Missing'))->assertNotFound()->assertJsonPath('code', 'NOT_FOUND');
    }

    public function test_notes_of_other_projects_are_not_reachable(): void
    {
        $other = Project::factory()->ownedBy(User::factory()->create())->create();
        $this->actingAs($other->members()->first());
        $foreignId = $this->postJson("/api/v1/projects/{$other->id}/logbook/notes", ['path' => 'Secret'])->json('data.id');

        $this->actingAs($this->user);

        // Not a member of the other project.
        $this->getJson("/api/v1/projects/{$other->id}/logbook/tree")->assertForbidden()->assertJsonPath('code', 'FORBIDDEN');
        // Own project, but the note belongs to another project (scoped binding).
        $this->getJson($this->url("notes/{$foreignId}"))->assertNotFound();
    }

    public function test_guests_cannot_access_the_logbook(): void
    {
        auth()->logout();
        $this->app['auth']->forgetGuards();

        $this->getJson($this->url('tree'))->assertUnauthorized();
    }
}
