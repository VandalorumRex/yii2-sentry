<?php

declare(strict_types=1);

namespace pekopt\yii2sentry\tests;

use pekopt\yii2sentry\collectors\LogCollector\LogCollector;
use pekopt\yii2sentry\collectors\LogCollector\LogTarget;
use PHPUnit\Framework\TestCase;
use Yii;
use yii\console\Application;
use yii\log\Dispatcher;
use yii\log\FileTarget;

/**
 * @covers \pekopt\yii2sentry\collectors\LogCollector\LogCollector
 */
final class LogCollectorTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        new Application([
            'id' => 'yii2-sentry-test',
            'basePath' => dirname(__DIR__),
        ]);
    }

    protected function tearDown(): void
    {
        Yii::$app = null;

        parent::tearDown();
    }

    public function testAttachRegistersTargetFromOptions(): void
    {
        $collector = new LogCollector([
            'targetOptions' => [
                'class' => LogTarget::class,
                'except' => ['yii\web\HttpException:404'],
                'exceptMessages' => ['/not found/i' => true],
            ],
        ]);

        self::assertTrue($collector->attach(new RecordingSentryComponent()));

        $targets = $this->dispatcher()->targets;

        self::assertCount(1, $targets);

        $target = $targets[0];
        self::assertInstanceOf(LogTarget::class, $target);
        self::assertSame(['yii\web\HttpException:404'], $target->except);
        self::assertSame(['/not found/i' => true], $target->exceptMessages);
    }

    public function testAttachAppendsTargetToExistingTargets(): void
    {
        $existing = new FileTarget();
        $this->dispatcher()->targets[] = $existing;

        $collector = new LogCollector([
            'targetOptions' => [
                'class' => LogTarget::class,
            ],
        ]);

        $collector->attach(new RecordingSentryComponent());

        $targets = $this->dispatcher()->targets;

        self::assertCount(2, $targets);
        self::assertSame($existing, $targets[0]);
        self::assertInstanceOf(LogTarget::class, $targets[1]);
    }

    public function testAttachReturnsFalseWhenApplicationIsMissing(): void
    {
        Yii::$app = null;

        $collector = new LogCollector([
            'targetOptions' => [
                'class' => LogTarget::class,
            ],
        ]);

        self::assertFalse($collector->attach(new RecordingSentryComponent()));
    }

    private function dispatcher(): Dispatcher
    {
        $app = Yii::$app;

        self::assertNotNull($app);

        return $app->getLog();
    }
}
