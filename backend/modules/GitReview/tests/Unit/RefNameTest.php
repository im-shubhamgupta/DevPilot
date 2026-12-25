<?php

declare(strict_types=1);

namespace Modules\GitReview\Tests\Unit;

use Modules\GitReview\Services\Git\RefName;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RefNameTest extends TestCase
{
    #[DataProvider('validNames')]
    public function test_accepts_normal_branch_names(string $name): void
    {
        $this->assertTrue(RefName::isValid($name));
    }

    #[DataProvider('invalidNames')]
    public function test_rejects_unsafe_or_invalid_names(string $name): void
    {
        $this->assertFalse(RefName::isValid($name));
    }

    /** @return array<string, array{string}> */
    public static function validNames(): array
    {
        return [
            'simple' => ['dev_master'],
            'with folder' => ['feature/mp-registration'],
            'remote' => ['origin/dev_master'],
            'dots inside' => ['release/1.2.3'],
        ];
    }

    /** @return array<string, array{string}> */
    public static function invalidNames(): array
    {
        return [
            'empty' => [''],
            'option injection' => ['--output=/tmp/x'],
            'leading dash' => ['-x'],
            'parent dir' => ['feature/../main'],
            'space' => ['my branch'],
            'tilde' => ['main~1'],
            'caret' => ['main^'],
            'colon' => ['a:b'],
            'reflog syntax' => ['main@{1}'],
            'lone at' => ['@'],
            'ends with lock' => ['main.lock'],
            'trailing slash' => ['feature/'],
            'double slash' => ['a//b'],
            'hidden segment' => ['feature/.x'],
            'newline' => ["main\nx"],
        ];
    }
}
