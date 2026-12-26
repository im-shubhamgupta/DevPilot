<?php

declare(strict_types=1);

namespace Modules\GitReview\Tests\Unit;

use Modules\GitReview\Services\Git\GitOutput;
use PHPUnit\Framework\TestCase;

class GitOutputTest extends TestCase
{
    public function test_unquotes_paths_git_quoted(): void
    {
        $this->assertSame('plain/file.php', GitOutput::unquotePath('plain/file.php'));
        $this->assertSame("a\"b\tc.txt", GitOutput::unquotePath('"a\\"b\\tc.txt"'));
    }

    public function test_parses_commits_with_their_file_lines(): void
    {
        $out = "\x1eaaa\x1fp1 p2\x1fAsha\x1fasha@x.test\x1f2026-12-10T12:00:00+05:30\x1fMerge it\n\n3\t1\tsrc/a.php\n"
            ."\x1ebbb\x1f\x1fRavi\x1fravi@x.test\x1f2026-12-01T10:00:00+05:30\x1fFirst\n";

        $commits = GitOutput::commits($out);

        $this->assertCount(2, $commits);
        $this->assertSame(['p1', 'p2'], $commits[0]['parents']);
        $this->assertSame(['3	1	src/a.php'], $commits[0]['lines']);
        $this->assertSame([], $commits[1]['parents']);
        $this->assertSame('First', $commits[1]['subject']);
    }

    public function test_combines_numstat_and_name_status(): void
    {
        $files = GitOutput::changedFiles(
            ["10\t0\tnew.php", "-\t-\tlogo.png", "2\t5\t\"we\\\"ird.txt\""],
            ["A\tnew.php", "M\tlogo.png", "M\t\"we\\\"ird.txt\""],
        );

        $this->assertSame([
            ['path' => 'new.php', 'status' => 'A', 'additions' => 10, 'deletions' => 0, 'binary' => false],
            ['path' => 'logo.png', 'status' => 'M', 'additions' => 0, 'deletions' => 0, 'binary' => true],
            ['path' => 'we"ird.txt', 'status' => 'M', 'additions' => 2, 'deletions' => 5, 'binary' => false],
        ], $files);
    }

    public function test_parses_a_unified_diff_with_line_numbers(): void
    {
        $diff = "diff --git a/f.php b/f.php\nindex 1..2 100644\n--- a/f.php\n+++ b/f.php\n"
            ."@@ -10,3 +10,3 @@ function x()\n keep\n-old line\n+new line\n tail\n\\ No newline at end of file\n";

        $result = GitOutput::unifiedDiff($diff, 100);

        $this->assertFalse($result['binary']);
        $this->assertFalse($result['truncated']);
        $this->assertSame('function x()', $result['hunks'][0]['header']);
        $this->assertSame([
            ['type' => 'context', 'old' => 10, 'new' => 10, 'text' => 'keep'],
            ['type' => 'del', 'old' => 11, 'new' => null, 'text' => 'old line'],
            ['type' => 'add', 'old' => null, 'new' => 11, 'text' => 'new line'],
            ['type' => 'context', 'old' => 12, 'new' => 12, 'text' => 'tail'],
        ], $result['hunks'][0]['lines']);
    }

    public function test_marks_binary_and_truncated_diffs(): void
    {
        $this->assertTrue(GitOutput::unifiedDiff("diff --git a/x b/x\nBinary files a/x and b/x differ\n", 100)['binary']);

        $long = "@@ -1,0 +1,3 @@\n+a\n+b\n+c\n";
        $result = GitOutput::unifiedDiff($long, 2);
        $this->assertTrue($result['truncated']);
        $this->assertCount(2, $result['hunks'][0]['lines']);
    }

    public function test_blame_porcelain(): void
    {
        $a = str_repeat('a', 40);
        $b = str_repeat('b', 40);
        $output = implode("\n", [
            "{$a} 1 5 2",
            'author Asha',
            'author-mail <asha@example.test>',
            'author-time 1766000000',
            'summary Add name',
            'filename User.php',
            "\tpublic function name()",
            "{$a} 2 6",
            "\t{",
            "{$b} 3 7 1",
            'author Ravi',
            'author-mail <ravi@example.test>',
            'author-time 1700000000',
            'summary init',
            'boundary',
            'filename User.php',
            "\treturn 1;",
        ])."\n";

        $lines = GitOutput::blame($output);

        $this->assertSame([5, 6, 7], array_column($lines, 'number'));
        $this->assertSame(['public function name()', '{', 'return 1;'], array_column($lines, 'text'));
        $this->assertSame('asha@example.test', $lines[1]['email']);
        $this->assertSame('Add name', $lines[1]['summary']);
        $this->assertSame('2025-12-17T19:33:20Z', $lines[0]['authored_at']);
        $this->assertSame([false, false, true], array_column($lines, 'boundary'));
    }
}
