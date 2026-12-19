<?php

declare(strict_types=1);

namespace Tests\Unit\Logbook;

use App\Exceptions\LogbookException;
use App\Services\Logbook\VaultPath;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class VaultPathTest extends TestCase
{
    public function test_it_normalizes_slashes(): void
    {
        $this->assertSame('Projects/Plans', VaultPath::normalize(' /Projects//Plans/ '));
    }

    public function test_note_paths_get_md_extension(): void
    {
        $this->assertSame('Daily/2026-12-19.md', VaultPath::note('Daily/2026-12-19'));
        $this->assertSame('Plan.md', VaultPath::note('Plan.MD'));
        $this->assertSame('Release v1.2.md', VaultPath::note('Release v1.2'));
    }

    public function test_titles_and_keys(): void
    {
        $this->assertSame('Sprint Plan', VaultPath::title('Work/Sprint Plan.md'));
        $this->assertSame('sprint plan', VaultPath::titleKey('Work/Sprint Plan.md'));
        $this->assertSame('work/sprint plan', VaultPath::pathKey('Work/Sprint Plan.md'));
        $this->assertSame('', VaultPath::parent('Plan.md'));
        $this->assertSame('Work/2026', VaultPath::parent('Work/2026/Plan.md'));
    }

    public function test_is_inside(): void
    {
        $this->assertTrue(VaultPath::isInside('Work/Plan.md', 'Work'));
        $this->assertTrue(VaultPath::isInside('Work', 'Work'));
        $this->assertFalse(VaultPath::isInside('Workshop/Plan.md', 'Work'));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unsafePaths(): array
    {
        return [
            'parent traversal' => ['../secret'],
            'nested traversal' => ['notes/../../etc/passwd'],
            'current dir' => ['./plan'],
            'hidden file' => ['.env'],
            'hidden folder' => ['.obsidian/config'],
            'backslash' => ['..\\secret'],
            'null byte' => ["plan\0.md"],
            'control char' => ["plan\n.md"],
            'windows chars' => ['plan:1'],
            'empty' => ['   '],
            'only slashes' => ['///'],
            'segment spaces' => ['Work/ Plan'],
            'too long segment' => [str_repeat('a', 121)],
            'invalid utf8' => ["\xC3\x28"],
        ];
    }

    #[DataProvider('unsafePaths')]
    public function test_unsafe_paths_are_rejected(string $path): void
    {
        $this->expectException(LogbookException::class);

        VaultPath::note($path);
    }

    public function test_extension_only_is_rejected(): void
    {
        $this->expectException(LogbookException::class);

        VaultPath::note('Work/.md');
    }
}
