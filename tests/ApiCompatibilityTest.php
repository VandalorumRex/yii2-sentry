<?php

declare(strict_types=1);

namespace pekopt\yii2sentry\tests;

use PHPUnit\Framework\TestCase;

/**
 * Apps extend the collectors and the component and override their hooks with the 1.0.x signatures.
 * A signature change in src/ that is incompatible with those overrides is a fatal error at class load,
 * so the subclasses are loaded in a separate PHP process.
 *
 * @coversNothing
 */
final class ApiCompatibilityTest extends TestCase
{
    public function testSubclassesWrittenForApi10StillLoad(): void
    {
        $root = dirname(__DIR__);
        $code = sprintf(
            'require %s; require_once %s; require %s; echo "loaded";',
            var_export($root . '/vendor/autoload.php', true),
            var_export($root . '/vendor/yiisoft/yii2/Yii.php', true),
            var_export(__DIR__ . '/Fixtures/Api10Subclasses.php', true)
        );

        $command = escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -r ' . escapeshellarg($code) . ' 2>&1';
        exec($command, $output, $exitCode);

        self::assertSame('loaded', implode("\n", $output));
        self::assertSame(0, $exitCode);
    }
}
