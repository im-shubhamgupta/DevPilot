<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\Logbook;

use Illuminate\Foundation\Testing\RefreshDatabase;

class FolderTreeTest extends LogbookTestCase
{
    use RefreshDatabase;

    public function test_tree_lists_folders_and_notes(): void
    {
        $this->postJson($this->url('folders'), ['path' => 'Empty'])->assertCreated();
        $this->createNote('Work/Plan');
        $this->disk()->makeDirectory($this->file('.obsidian'));

        $this->getJson($this->url('tree'))
            ->assertOk()
            ->assertJsonPath('data.folders', ['Empty', 'Work'])
            ->assertJsonPath('data.notes.0.path', 'Work/Plan.md')
            ->assertJsonMissingPath('data.notes.0.content');
    }

    public function test_move_folder_moves_notes_inside(): void
    {
        $this->createNote('Work/Plan');
        $this->createNote('Work/Sub/Deep');
        $this->createNote('Workshop/Keep');

        $this->patchJson($this->url('folders/move'), ['from' => 'Work', 'path' => 'Archive/Work 2026'])
            ->assertOk()
            ->assertJsonPath('data.path', 'Archive/Work 2026');

        $paths = $this->project->logbookNotes()->orderBy('path')->pluck('path')->all();
        $this->assertSame(['Archive/Work 2026/Plan.md', 'Archive/Work 2026/Sub/Deep.md', 'Workshop/Keep.md'], $paths);
        $this->assertTrue($this->disk()->exists($this->file('Archive/Work 2026/Sub/Deep.md')));
    }

    public function test_folder_cannot_move_into_itself(): void
    {
        $this->createNote('Work/Plan');

        $this->patchJson($this->url('folders/move'), ['from' => 'Work', 'path' => 'Work/Inner'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'INVALID_PATH');
    }

    public function test_delete_folder_removes_notes_inside(): void
    {
        $this->createNote('Work/Plan');
        $this->createNote('Work/Sub/Deep');
        $this->createNote('Workshop/Keep');

        $this->deleteJson($this->url('folders'), ['path' => 'Work'])->assertOk()->assertJsonPath('data.deleted_notes', 2);

        $this->assertSame(['Workshop/Keep.md'], $this->project->logbookNotes()->pluck('path')->all());
        $this->assertFalse($this->disk()->exists($this->file('Work')));
    }

    public function test_missing_folder_returns_not_found(): void
    {
        $this->deleteJson($this->url('folders'), ['path' => 'Nope'])->assertNotFound();
    }
}
