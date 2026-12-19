<?php

declare(strict_types=1);

namespace Tests\Unit\Logbook;

use App\Services\Logbook\MarkdownParser;
use PHPUnit\Framework\TestCase;

class MarkdownParserTest extends TestCase
{
    private function parse(string $content): array
    {
        return (new MarkdownParser)->parse($content);
    }

    public function test_it_extracts_wiki_links_in_all_forms(): void
    {
        $result = $this->parse('See [[Plan]], [[Projects/Roadmap.md|the roadmap]], [[Plan#Goals]] and ![[Diagram]].');

        $this->assertSame(['plan', 'projects/roadmap', 'diagram'], $result['links']);
    }

    public function test_it_extracts_inline_tags(): void
    {
        $result = $this->parse("# Heading\nWork on #Sprint/12 and #backend-api, not #123 or a#b.\nIssue #todo");

        $this->assertSame(['sprint/12', 'backend-api', 'todo'], $result['tags']);
    }

    public function test_urls_and_markdown_links_are_not_tags(): void
    {
        $result = $this->parse('Visit https://example.com/page#section or [docs](https://x.dev/#intro).');

        $this->assertSame([], $result['tags']);
    }

    public function test_code_is_ignored(): void
    {
        $content = "Real [[One]] #real\n\n```php\n\$x = '[[Fake]] #fake';\n```\n\nInline `[[Fake2]] #fake2` text.\n~~~\n[[Fake3]]\n~~~";

        $result = $this->parse($content);

        $this->assertSame(['one'], $result['links']);
        $this->assertSame(['real'], $result['tags']);
    }

    public function test_frontmatter_tags_in_all_forms(): void
    {
        $this->assertSame(['plan', 'q1'], $this->parse("---\ntags: [plan, Q1]\n---\nBody")['tags']);
        $this->assertSame(['plan', 'q1'], $this->parse("---\ntags: plan, q1\n---\nBody")['tags']);
        $this->assertSame(['plan', 'q1', 'inline'], $this->parse("---\ntitle: X\ntags:\n  - plan\n  - \"#q1\"\nstatus: open\n---\nBody #inline")['tags']);
    }

    public function test_link_key_normalization(): void
    {
        $this->assertSame('work/plan', MarkdownParser::linkKey(' /Work//Plan.md#Goals|alias '));
        $this->assertSame('', MarkdownParser::linkKey('#only-heading'));
    }

    public function test_empty_note(): void
    {
        $this->assertSame(['links' => [], 'tags' => []], $this->parse(''));
    }
}
