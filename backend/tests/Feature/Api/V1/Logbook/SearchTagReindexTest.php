<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1\Logbook;

use Illuminate\Foundation\Testing\DatabaseTruncation;

class SearchTagReindexTest extends LogbookTestCase
{
    use DatabaseTruncation;

    public function test_full_text_search_finds_content_and_titles(): void
    {
        $this->createNote('Deployment Guide', 'How we release the backend to staging servers.');
        $this->createNote('Groceries', 'Milk and bread.');

        $results = $this->getJson($this->url('search?q=staging'))->assertOk()->json('data');

        $this->assertCount(1, $results);
        $this->assertSame('Deployment Guide', $results[0]['title']);
        $this->assertStringContainsString('staging', $results[0]['snippet']);

        // Prefix match.
        $this->assertCount(1, $this->getJson($this->url('search?q=deploy'))->json('data'));
    }

    public function test_search_operators_in_user_input_are_harmless(): void
    {
        $this->createNote('Plan', 'release notes');

        $this->getJson($this->url('search?q='.urlencode('-release +"(notes*)" @~<>')))->assertOk();
    }

    public function test_short_words_fall_back_to_like(): void
    {
        $this->createNote('Go notes', 'Writing Go code');

        $this->assertCount(1, $this->getJson($this->url('search?q=go'))->json('data'));
    }

    public function test_tags_list_and_filter(): void
    {
        $this->createNote('A', '#sprint #backend');
        $this->createNote('B', '#sprint');

        $this->getJson($this->url('tags'))
            ->assertOk()
            ->assertExactJson(['data' => [['tag' => 'backend', 'count' => 1], ['tag' => 'sprint', 'count' => 2]]]);

        $titles = collect($this->getJson($this->url('search?tag=%23Backend'))->json('data'))->pluck('title')->all();
        $this->assertSame(['A'], $titles);
    }

    public function test_search_requires_query_or_tag(): void
    {
        $this->getJson($this->url('search'))->assertStatus(422);
    }

    public function test_reindex_syncs_files_changed_outside(): void
    {
        $this->createNote('Keep', 'same');
        $this->createNote('Gone');
        $this->disk()->delete($this->file('Gone.md'));
        $this->disk()->put($this->file('Imported/New.md'), 'from Obsidian #imported');
        $this->disk()->put($this->file('Bad:Name.md'), 'skipped');

        $this->artisan('logbook:reindex', ['project' => $this->project->id])
            ->expectsOutputToContain('1 indexed, 1 unchanged, 1 removed, 1 skipped')
            ->assertSuccessful();

        $this->assertSame(['Imported/New.md', 'Keep.md'], $this->project->logbookNotes()->orderBy('path')->pluck('path')->all());
        $this->assertDatabaseHas('logbook_tags', ['tag' => 'imported']);
    }
}
