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

    /**
     * @dataProvider supportedQueryTypeProvider
     */
    public function testGetQueryTypeDetectsSupportedStatements(string $sql, string $expectedType): void
    {
        self::assertSame($expectedType, $this->createCollector()->getQueryTypeForTest($sql));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public function supportedQueryTypeProvider(): array
    {
        return [
            'select' => ['SELECT * FROM users', 'SELECT'],
            'insert' => ['INSERT INTO users (name) VALUES ("John")', 'INSERT'],
            'update' => ['UPDATE users SET name = "John"', 'UPDATE'],
            'delete' => ['DELETE FROM users WHERE id = 1', 'DELETE'],
            'create' => ['CREATE TABLE users (id INT)', 'CREATE'],
            'alter' => ['ALTER TABLE users ADD COLUMN age INT', 'ALTER'],
            'drop' => ['DROP TABLE users', 'DROP'],
            'truncate' => ['TRUNCATE TABLE users', 'TRUNCATE'],
            'grant' => ['GRANT SELECT ON users TO app', 'GRANT'],
            'revoke' => ['REVOKE SELECT ON users FROM app', 'REVOKE'],
            'show' => ['SHOW TABLES', 'SHOW'],
            'set' => ['SET NAMES utf8mb4', 'SET'],
            'exec' => ['EXEC stored_procedure', 'EXEC'],
            'explain' => ['EXPLAIN SELECT * FROM users', 'EXPLAIN'],
            'begin' => ['BEGIN', 'BEGIN'],
            'commit' => ['COMMIT', 'COMMIT'],
            'rollback' => ['ROLLBACK', 'ROLLBACK'],
            'call' => ['CALL stored_procedure()', 'CALL'],
            'with' => ['WITH recent AS (SELECT * FROM users) SELECT * FROM recent', 'WITH'],
        ];
    }

    public function testGetQueryTypeIsCaseInsensitiveAndTrimsSql(): void
    {
        $sql = " \n\r\t\v\x00select * from users\n";

        self::assertSame('SELECT', $this->createCollector()->getQueryTypeForTest($sql));
    }

    public function testGetQueryTypeTrimsNullBytesAndVerticalTabs(): void
    {
        self::assertSame('INSERT', $this->createCollector()->getQueryTypeForTest("\x00\vINSERT INTO users DEFAULT VALUES"));
    }

    /**
     * @dataProvider unknownQueryTypeProvider
     */
    public function testGetQueryTypeReturnsUnknownForUnrecognizedSql(string $sql): void
    {
        self::assertSame('UNKNOWN', $this->createCollector()->getQueryTypeForTest($sql));
    }

    /**
     * @return array<string, array{string}>
     */
    public function unknownQueryTypeProvider(): array
    {
        return [
            'empty' => [''],
            'whitespace only' => [" \n\r\t\v\x00"],
            'unsupported statement' => ['PRAGMA table_info(users)'],
        ];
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

    public function getQueryTypeForTest(string $sql): string
    {
        return $this->getQueryType($sql);
    }
}
