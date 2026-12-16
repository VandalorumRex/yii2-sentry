<?php

declare(strict_types=1);

namespace pekopt\yii2sentry\tests;

if (!class_exists('Yii', false)) {
    require_once dirname(__DIR__) . '/vendor/yiisoft/yii2/Yii.php';
}

use pekopt\yii2sentry\Logger as SentryLogger;
use PHPUnit\Framework\TestCase;
use Yii;
use yii\log\Logger as YiiLogger;

/**
 * @covers \pekopt\yii2sentry\Logger
 */
final class LoggerTest extends TestCase
{
    private ?YiiLogger $previousLogger = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->previousLogger = Yii::getLogger();
        Yii::setLogger(new YiiLogger());
    }

    protected function tearDown(): void
    {
        Yii::setLogger($this->previousLogger);
        parent::tearDown();
    }

    public function testInitReplacesDefaultLoggerAndKeepsExistingMessages(): void
    {
        $defaultLogger = Yii::getLogger();
        $defaultLogger->messages = [
            ['Existing message', YiiLogger::LEVEL_INFO, 'app', 123.0],
        ];

        $logger = new SentryLogger();

        self::assertSame($logger, Yii::getLogger());
        self::assertSame($defaultLogger->messages, $logger->messages);
    }

    public function testInitRejectsCustomLogger(): void
    {
        $customLogger = new class extends YiiLogger {
        };
        Yii::setLogger($customLogger);

        $logger = new SentryLogger();

        self::assertNotSame($logger, Yii::getLogger());
        self::assertSame($customLogger, Yii::getLogger());
        self::assertCount(1, $customLogger->messages);

        $message = self::getLoggedMessage($customLogger, 0);
        self::assertSame(YiiLogger::LEVEL_ERROR, $message['level']);
        self::assertSame('sentry', $message['category']);
        self::assertStringContainsString('A different custom logger is already in use', $message['message']);
    }

    public function testInitDoesNotReplaceAlreadyInitializedSentryLogger(): void
    {
        $firstLogger = new SentryLogger();
        $secondLogger = new SentryLogger();

        self::assertSame($firstLogger, Yii::getLogger());
        self::assertNotSame($secondLogger, Yii::getLogger());
        self::assertCount(1, $firstLogger->messages);

        $message = self::getLoggedMessage($firstLogger, 0);
        self::assertStringContainsString('A different custom logger is already in use', $message['message']);
    }

    public function testRegisterHandlerInvokesProfileCallbacks(): void
    {
        $logger = new SentryLogger();
        $calls = [];

        $logger->registerHandler(
            'db.query',
            static function ($message, $category) use (&$calls): void {
                $calls[] = ['begin', $message, $category];
            },
            static function ($message, $category) use (&$calls): void {
                $calls[] = ['end', $message, $category];
            }
        );

        $logger->log('starting query', YiiLogger::LEVEL_PROFILE_BEGIN, 'db.query');
        $logger->log('ignored', YiiLogger::LEVEL_INFO, 'db.query');
        $logger->log('finished query', YiiLogger::LEVEL_PROFILE_END, 'db.query');
        $logger->log('other category', YiiLogger::LEVEL_PROFILE_BEGIN, 'other');

        self::assertSame([
            ['begin', 'starting query', 'db.query'],
            ['end', 'finished query', 'db.query'],
        ], $calls);
    }

    /**
     * @return array{message: string, level: int, category: string}
     */
    private static function getLoggedMessage(YiiLogger $logger, int $index): array
    {
        $message = $logger->messages[$index] ?? null;

        if (!is_array($message)
            || !isset($message[0], $message[1], $message[2])
            || !is_string($message[0])
            || !is_int($message[1])
            || !is_string($message[2])
        ) {
            throw new \RuntimeException('Unexpected log message structure.');
        }

        return [
            'message' => $message[0],
            'level' => $message[1],
            'category' => $message[2],
        ];
    }
}
