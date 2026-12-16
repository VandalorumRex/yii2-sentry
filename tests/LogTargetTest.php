<?php

declare(strict_types=1);

namespace pekopt\yii2sentry\tests;

use PHPUnit\Framework\TestCase;
use Sentry\Severity;
use Sentry\State\HubInterface;
use Sentry\SentrySdk;
use yii\web\NotFoundHttpException;

use function Sentry\init;

/**
 * @covers \pekopt\yii2sentry\collectors\LogCollector\LogTarget
 */
final class LogTargetTest extends TestCase
{
    private HubInterface $previousHub;

    private RecordingTransport $transport;

    protected function setUp(): void
    {
        $this->previousHub = SentrySdk::getCurrentHub();
        $this->transport = new RecordingTransport();

        init([
            'dsn' => 'http://public@example.com/1',
            'default_integrations' => false,
            'transport' => $this->transport,
        ]);
    }

    protected function tearDown(): void
    {
        SentrySdk::setCurrentHub($this->previousHub);
    }

    public function testCaptureMessageWithNullLevelUsesInfoSeverity(): void
    {
        $this->createLogTarget()->captureMessageForTest(
            'Something happened',
            null,
            [
                'logger' => 'app.test',
                'extra' => ['foo' => 'bar'],
                'tags' => ['custom' => 'value'],
            ]
        );

        self::assertCount(1, $this->transport->events);

        $event = $this->transport->events[0];

        self::assertSame('Something happened', $event->getMessage());
        self::assertSame(Severity::INFO, (string) $event->getLevel());
        self::assertSame('app.test', $event->getTags()['logger']);
        self::assertSame('value', $event->getTags()['custom']);
        self::assertSame('bar', $event->getExtra()['foo']);
    }

    public function testCaptureMessageWithoutLevelArgumentUsesInfoSeverity(): void
    {
        $this->createLogTarget()->captureMessageForTest('Something happened');

        self::assertCount(1, $this->transport->events);
        self::assertSame(Severity::INFO, (string) $this->transport->events[0]->getLevel());
    }

    public function testCaptureMessageWithExplicitLevelKeepsThatLevel(): void
    {
        $this->createLogTarget()->captureMessageForTest('Something failed', Severity::error());

        self::assertCount(1, $this->transport->events);
        self::assertSame(Severity::ERROR, (string) $this->transport->events[0]->getLevel());
    }

    /**
     * PHP 8.4 deprecates implicitly nullable parameters such as "Severity $level = null".
     * The parameter must be declared as "?Severity $level = null" instead.
     */
    public function testCaptureMessageLevelParameterIsExplicitlyNullable(): void
    {
        $source = file_get_contents(dirname(__DIR__) . '/src/collectors/LogCollector/LogTarget.php');

        self::assertIsString($source);
        self::assertMatchesRegularExpression(
            '/function\s+captureMessage\s*\(\s*string\s+\$message\s*,\s*\?Severity\s+\$level\s*=\s*null/',
            $source,
            'captureMessage() must declare its $level parameter as "?Severity $level = null" ' .
            'to avoid PHP 8.4 deprecations.'
        );
    }

    public function testExportMessageSkipsExcludedCategory(): void
    {
        $target = $this->createLogTarget();
        $target->setExceptForTest(['yii\web\HttpException']);

        $target->exportMessageForTest([
            'Not found',
            \yii\log\Logger::LEVEL_ERROR,
            'yii\web\HttpException:404',
            microtime(true),
            [],
        ]);

        self::assertCount(0, $this->transport->events);
    }

    public function testExportMessageSkipsMessageMatchingExcludedPattern(): void
    {
        $target = $this->createLogTarget();
        $target->setExceptMessagesForTest(['/secret/i' => true]);

        $target->exportMessageForTest([
            'This contains a SECRET value',
            \yii\log\Logger::LEVEL_WARNING,
            'application',
            microtime(true),
            [],
        ]);

        self::assertCount(0, $this->transport->events);
    }

    public function testExportMessageIgnoresDisabledExcludedPattern(): void
    {
        $target = $this->createLogTarget();
        $target->setExceptMessagesForTest(['/secret/i' => false]);

        $target->exportMessageForTest([
            'This contains a secret value',
            \yii\log\Logger::LEVEL_WARNING,
            'application',
            microtime(true),
            [],
        ]);

        self::assertCount(1, $this->transport->events);
    }

    public function testExportMessageCapturesThrowableAsException(): void
    {
        $exception = new \RuntimeException('Boom');

        $this->createLogTarget()->exportMessageForTest([
            $exception,
            \yii\log\Logger::LEVEL_ERROR,
            'application',
            microtime(true),
            [],
        ]);

        self::assertCount(1, $this->transport->events);

        $event = $this->transport->events[0];

        self::assertSame('Boom', $event->getExceptions()[0]->getValue());
        self::assertSame(Severity::ERROR, (string) $event->getLevel());
        self::assertSame('application', $event->getTags()['logger']);
    }

    public function testExportMessageConvertsArrayPayloadToString(): void
    {
        $this->createLogTarget()->exportMessageForTest([
            ['foo' => 'bar'],
            \yii\log\Logger::LEVEL_INFO,
            'application',
            microtime(true),
            [],
        ]);

        self::assertCount(1, $this->transport->events);
        self::assertStringContainsString('[foo] => bar', (string) $this->transport->events[0]->getMessage());
    }

    public function testExportMessageAddsFormattedTracesToExtra(): void
    {
        $this->createLogTarget()->exportMessageForTest([
            'Something happened',
            \yii\log\Logger::LEVEL_INFO,
            'application',
            microtime(true),
            [
                ['file' => '/app/file.php', 'line' => 12, 'function' => 'run', 'class' => 'App'],
            ],
        ]);

        self::assertCount(1, $this->transport->events);

        $traces = $this->transport->events[0]->getExtra()['traces'];

        self::assertSame([
            ['file' => '/app/file.php', 'line' => 12, 'function' => 'run', 'class' => 'App'],
        ], $traces);
    }

    public function testIsMessageExcludedMatchesThrowableMessage(): void
    {
        $target = $this->createLogTarget();
        $target->setExceptMessagesForTest(['/not found/i' => true]);

        self::assertTrue($target->isMessageExcludedForTest(new \RuntimeException('Page not found')));
    }

    public function testIsMessageExcludedMatchesThrowableClassName(): void
    {
        // Before 1.1 the exception was matched as a string (class, message and trace), so
        // configs exclude exceptions by class name. That must keep working.
        $target = $this->createLogTarget();
        $target->setExceptMessagesForTest(['/NotFoundHttpException/' => true]);

        self::assertTrue($target->isMessageExcludedForTest(new NotFoundHttpException('Missing item')));
        self::assertFalse($target->isMessageExcludedForTest(new \RuntimeException('Missing item')));
    }

    public function testIsMessageExcludedConvertsNonStringValues(): void
    {
        $target = $this->createLogTarget();
        $target->setExceptMessagesForTest(['/needle/' => true]);

        self::assertTrue($target->isMessageExcludedForTest(['key' => 'needle']));
        self::assertFalse($target->isMessageExcludedForTest(['key' => 'haystack']));
    }

    public function testGetLevelNameMapsYiiLevels(): void
    {
        $target = $this->createLogTarget();

        self::assertSame(Severity::ERROR, (string) $target->getLevelNameForTest(\yii\log\Logger::LEVEL_ERROR));
        self::assertSame(Severity::WARNING, (string) $target->getLevelNameForTest(\yii\log\Logger::LEVEL_WARNING));
        self::assertSame(Severity::INFO, (string) $target->getLevelNameForTest(\yii\log\Logger::LEVEL_INFO));
        self::assertSame(Severity::DEBUG, (string) $target->getLevelNameForTest(\yii\log\Logger::LEVEL_TRACE));
    }

    public function testGetLevelNameFallsBackToInfoForUnknownLevel(): void
    {
        self::assertSame(Severity::INFO, (string) $this->createLogTarget()->getLevelNameForTest(4242));
    }

    public function testFormatTracesNormalizesMissingFields(): void
    {
        $formatted = $this->createLogTarget()->formatTracesForTest([
            ['file' => '/app/file.php', 'line' => 7, 'function' => 'run', 'class' => 'App'],
            ['function' => 'global'],
        ]);

        self::assertSame([
            ['file' => '/app/file.php', 'line' => 7, 'function' => 'run', 'class' => 'App'],
            ['file' => 'unknown', 'line' => 0, 'function' => 'global', 'class' => null],
        ], $formatted);
    }

    private function createLogTarget(): TestableLogTarget
    {
        return new TestableLogTarget();
    }
}
