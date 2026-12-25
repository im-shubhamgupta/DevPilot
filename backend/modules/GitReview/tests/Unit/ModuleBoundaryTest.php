<?php

declare(strict_types=1);

namespace Modules\GitReview\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Enforces the module boundary (D-017) so the module can move to its own project:
 * - module code never references DevPilot classes (App\...);
 * - DevPilot code never references module classes, except bootstrap/providers.php,
 *   which only switches the module on.
 */
class ModuleBoundaryTest extends TestCase
{
    private const MODULE = __DIR__.'/../..';

    private const BACKEND = __DIR__.'/../../../..';

    public function test_module_does_not_use_devpilot_code(): void
    {
        $offenders = $this->filesMatching(
            [self::MODULE.'/src', self::MODULE.'/routes', self::MODULE.'/config', self::MODULE.'/database'],
            '/(?<![\w\\\\])\\\\?App\\\\[A-Z]/',
        );

        $this->assertSame([], $offenders, 'Git Review must not use App\\ classes (D-017).');
    }

    public function test_devpilot_does_not_use_module_code(): void
    {
        $offenders = $this->filesMatching(
            [self::BACKEND.'/app', self::BACKEND.'/routes', self::BACKEND.'/config', self::BACKEND.'/database'],
            '/Modules\\\\GitReview/',
        );

        $this->assertSame([], $offenders, 'Only bootstrap/providers.php may reference Modules\\GitReview (D-017).');
    }

    /**
     * @param  list<string>  $dirs
     * @return list<string> Paths of PHP files whose code matches $pattern.
     */
    private function filesMatching(array $dirs, string $pattern): array
    {
        $found = [];
        foreach ($dirs as $dir) {
            if (! is_dir($dir)) {
                continue;
            }
            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS));
            foreach ($files as $file) {
                if ($file->getExtension() === 'php' && preg_match($pattern, (string) file_get_contents($file->getPathname()))) {
                    $found[] = realpath($file->getPathname());
                }
            }
        }

        return $found;
    }
}
