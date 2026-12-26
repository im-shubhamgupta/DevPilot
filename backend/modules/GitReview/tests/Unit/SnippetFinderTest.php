<?php

declare(strict_types=1);

namespace Modules\GitReview\Tests\Unit;

use Modules\GitReview\Services\Tracking\SnippetFinder;
use PHPUnit\Framework\TestCase;

class SnippetFinderTest extends TestCase
{
    private const FILE = "<?php\n\nclass User\n{\n    public function name(): string\n    {\n\n        return \$this->first.' '.\$this->last;\n    }\n}\n";

    public function test_finds_a_block_ignoring_indentation_and_blank_lines(): void
    {
        $snippet = "public function name(): string\n{\n  return \$this->first.' '.\$this->last;";

        $this->assertSame(['matches' => [['start' => 5, 'end' => 8]], 'partial' => false], SnippetFinder::find(self::FILE, $snippet));
    }

    public function test_falls_back_to_the_longest_line_when_the_block_changed(): void
    {
        $snippet = "return \$this->first.' '.\$this->last;\n// a line that is not in the file";

        $this->assertSame(['matches' => [['start' => 8, 'end' => 8]], 'partial' => true], SnippetFinder::find(self::FILE, $snippet));
    }

    public function test_reports_every_place_and_nothing_for_unknown_or_empty_code(): void
    {
        $this->assertCount(2, SnippetFinder::find(self::FILE, '{')['matches']);
        $this->assertSame([], SnippetFinder::find(self::FILE, 'not here')['matches']);
        $this->assertSame([], SnippetFinder::find(self::FILE, " \n\t\n")['matches']);
    }

    public function test_longest_line(): void
    {
        $this->assertSame('return $x + 1;', SnippetFinder::longestLine("  {\n    return \$x + 1;\n}"));
    }
}
