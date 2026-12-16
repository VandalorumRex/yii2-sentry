<?php

declare(strict_types=1);

namespace pekopt\yii2sentry\tests;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

final class Php86CompatibilityTest extends TestCase
{
    /**
     * spl_object_hash() is deprecated since PHP 8.6. Apps that run with E_ALL
     * (and test suites that turn deprecations into exceptions) break on it.
     */
    public function testSourceDoesNotCallSplObjectHash(): void
    {
        $calls = [];
        $src = dirname(__DIR__) . '/src';

        /** @var SplFileInfo $file */
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($src)) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            foreach (token_get_all((string) file_get_contents($file->getPathname())) as $token) {
                if (is_array($token) && $token[0] === T_STRING && strcasecmp($token[1], 'spl_object_hash') === 0) {
                    $calls[] = substr($file->getPathname(), strlen($src) + 1) . ':' . $token[2];
                }
            }
        }

        sort($calls);
        self::assertSame([], $calls, 'spl_object_hash() is deprecated since PHP 8.6, use spl_object_id()');
    }
}
