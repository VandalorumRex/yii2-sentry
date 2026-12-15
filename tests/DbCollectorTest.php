<?php

declare(strict_types=1);

namespace pekopt\yii2sentry\tests;

require_once __DIR__ . '/Support/RecordingSentryComponent.php';

if (!class_exists('Yii', false)) {
    require_once dirname(__DIR__) . '/vendor/yiisoft/yii2/Yii.php';
}

use pekopt\yii2sentry\collectors\DbCollector\DbCollector;
use pekopt\yii2sentry\enum\SpanOpEnum;
use pekopt\yii2sentry\SentryComponent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Sentry\Breadcrumb;
use yii\base\Event;
use yii\db\Connection;

#[CoversClass(DbCollector::class)]
final class DbCollectorTest extends TestCase
{
    private RecordingSentryComponent $sentry;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sentry = new RecordingSentryComponent();
    }

    protected function tearDown(): void
    {
        Event::offAll();
        parent::tearDown();
    }

    public function testTransactionBeginAndCommitFinishSpanForTheSameConnection(): void
    {
        $this->createCollector();
        $connection = $this->createConnection('sqlite::memory:');

        Event::trigger($connection, Connection::EVENT_BEGIN_TRANSACTION);

        self::assertCount(1, $this->sentry->startedSpans);
        $started = $this->sentry->startedSpans[0];
        self::assertSame('Database transaction', $started['name']);
        self::assertSame(SpanOpEnum::DB_TRANSACTION, $started['op']);
        self::assertSame(Connection::class, $started['data']['connection']);
        self::assertSame('sqlite::memory:', $started['data']['dsn']);

        self::assertCount(1, $this->sentry->breadcrumbs);
        self::assertSame('Database transaction started', $this->sentry->breadcrumbs[0]['message']);

        Event::trigger($connection, Connection::EVENT_COMMIT_TRANSACTION);

        self::assertCount(1, $this->sentry->finishedSpans);
        $finished = $this->sentry->finishedSpans[0];
        self::assertSame($started['span'], $finished['span']);
        self::assertSame(['status' => 'committed'], $finished['data']);
        self::assertSame('ok', (string) $finished['status']);

        self::assertCount(2, $this->sentry->breadcrumbs);
        self::assertSame('Database transaction committed', $this->sentry->breadcrumbs[1]['message']);
        self::assertSame(Breadcrumb::LEVEL_INFO, $this->sentry->breadcrumbs[1]['level']);
        self::assertSame(SpanOpEnum::DB_TRANSACTION, $this->sentry->breadcrumbs[1]['category']);
    }

    public function testTransactionBeginAndRollbackFinishSpanWithErrorStatus(): void
    {
        $this->createCollector();
        $connection = $this->createConnection('pgsql:host=localhost;dbname=test');

        Event::trigger($connection, Connection::EVENT_BEGIN_TRANSACTION);
        Event::trigger($connection, Connection::EVENT_ROLLBACK_TRANSACTION);

        self::assertCount(1, $this->sentry->startedSpans);
        self::assertCount(1, $this->sentry->finishedSpans);
        $finished = $this->sentry->finishedSpans[0];
        self::assertSame($this->sentry->startedSpans[0]['span'], $finished['span']);
        self::assertSame(['status' => 'rolled back'], $finished['data']);
        self::assertSame('unknown_error', (string) $finished['status']);

        self::assertCount(2, $this->sentry->breadcrumbs);
        self::assertSame('Database transaction rolled back', $this->sentry->breadcrumbs[1]['message']);
        self::assertSame(Breadcrumb::LEVEL_WARNING, $this->sentry->breadcrumbs[1]['level']);
    }

    public function testTransactionsForDifferentConnectionsAreTrackedSeparatelyByObjectId(): void
    {
        $this->createCollector();
        $connectionA = $this->createConnection('sqlite::memory:');
        $connectionB = $this->createConnection('mysql:host=localhost;dbname=test');

        Event::trigger($connectionA, Connection::EVENT_BEGIN_TRANSACTION);
        Event::trigger($connectionB, Connection::EVENT_BEGIN_TRANSACTION);

        self::assertCount(2, $this->sentry->startedSpans);

        Event::trigger($connectionA, Connection::EVENT_COMMIT_TRANSACTION);

        self::assertCount(1, $this->sentry->finishedSpans);
        self::assertSame($this->sentry->startedSpans[0]['span'], $this->sentry->finishedSpans[0]['span']);
        self::assertSame(['status' => 'committed'], $this->sentry->finishedSpans[0]['data']);

        Event::trigger($connectionB, Connection::EVENT_ROLLBACK_TRANSACTION);

        self::assertCount(2, $this->sentry->finishedSpans);
        self::assertSame($this->sentry->startedSpans[1]['span'], $this->sentry->finishedSpans[1]['span']);
        self::assertSame(['status' => 'rolled back'], $this->sentry->finishedSpans[1]['data']);
    }

    public function testCommitWithoutActiveTransactionDoesNotFinishAnything(): void
    {
        $this->createCollector();
        $connection = $this->createConnection('sqlite::memory:');

        Event::trigger($connection, Connection::EVENT_COMMIT_TRANSACTION);

        self::assertCount(0, $this->sentry->startedSpans);
        self::assertCount(0, $this->sentry->finishedSpans);
    }

    private function createCollector(): TestableDbCollector
    {
        $collector = new TestableDbCollector();
        $collector->setSentryComponentForTest($this->sentry);
        $collector->attachTransactionEventsForTest();

        return $collector;
    }

    private function createConnection(string $dsn): Connection
    {
        return new Connection(['dsn' => $dsn]);
    }
}

final class TestableDbCollector extends DbCollector
{
    public function setSentryComponentForTest(SentryComponent $sentryComponent): void
    {
        $this->sentryComponent = $sentryComponent;
    }

    public function attachTransactionEventsForTest(): void
    {
        $this->attachTransactionEvents();
    }
}
