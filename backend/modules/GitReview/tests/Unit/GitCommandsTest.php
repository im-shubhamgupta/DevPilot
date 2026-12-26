<?php

declare(strict_types=1);

namespace Modules\GitReview\Tests\Unit;

use Modules\GitReview\Constants\GitCommands;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The allow-list must never contain a command that changes a repository or uses the network.
 */
class GitCommandsTest extends TestCase
{
    /** @return array<string, array{0: string}> */
    public static function forbidden(): array
    {
        $list = ['push', 'commit', 'checkout', 'switch', 'reset', 'restore', 'fetch', 'pull', 'merge', 'rebase', 'config',
            'gc', 'clean', 'rm', 'add', 'tag', 'branch', 'stash', 'remote', 'clone', 'update-ref', 'worktree', 'submodule', 'LOG', ''];

        return array_combine($list, array_map(fn (string $c) => [$c], $list));
    }

    #[DataProvider('forbidden')]
    public function test_write_and_network_commands_are_not_allowed(string $command): void
    {
        $this->assertFalse(GitCommands::isAllowed($command));
    }

    public function test_read_commands_are_allowed(): void
    {
        foreach (['log', 'diff', 'show', 'merge-base'] as $command) {
            $this->assertTrue(GitCommands::isAllowed($command), $command);
        }
    }
}
