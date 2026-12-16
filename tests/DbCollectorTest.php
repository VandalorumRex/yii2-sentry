<?php

declare(strict_types=1);

namespace pekopt\yii2sentry\tests;

use pekopt\yii2sentry\collectors\DbCollector\DbCollector;
use pekopt\yii2sentry\collectors\DbCollector\DbCommand;
use pekopt\yii2sentry\enum\SpanOpEnum;
use pekopt\yii2sentry\Logger as SentryLogger;
use PHPUnit\Framework\TestCase;
use Sentry\Breadcrumb;
use Yii;
use yii\base\Event;
use yii\console\Application;
use yii\db\Connection;

/**
 * @covers \pekopt\yii2sentry\collectors\DbCollector\DbCollector
 */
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
        Yii::$app = null;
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
        self::assertSame(
            'INSERT',
            $this->createCollector()->getQueryTypeForTest("\x00\vINSERT INTO users DEFAULT VALUES")
        );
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

    public function testConnectionHandlersCreateAndFinishSpan(): void
    {
        $collector = $this->createCollector();

        $collector->handleConnectionBegin('connection-token', 'yii\db\Connection::open');

        self::assertCount(1, $this->sentry->startedSpans);
        $started = $this->sentry->startedSpans[0];
        self::assertSame('Database connection', $started['name']);
        self::assertSame(SpanOpEnum::DB_CONNECTION, $started['op']);
        self::assertSame('yii\db\Connection::open', $started['data']['category']);

        $collector->handleConnectionEnd('connection-token');

        self::assertCount(1, $this->sentry->finishedSpans);
        $finished = $this->sentry->finishedSpans[0];
        self::assertSame($started['span'], $finished['span']);
        self::assertSame('no', $finished['data']['slow_connection']);

        self::assertCount(1, $this->sentry->breadcrumbs);
        self::assertSame('Database connection opened', $this->sentry->breadcrumbs[0]['message']);
        self::assertSame(Breadcrumb::LEVEL_INFO, $this->sentry->breadcrumbs[0]['level']);
        self::assertSame(SpanOpEnum::DB_CONNECTION, $this->sentry->breadcrumbs[0]['category']);
    }

    public function testConnectionEndWithoutBeginDoesNothing(): void
    {
        $collector = $this->createCollector();

        $collector->handleConnectionEnd('missing-token');

        self::assertCount(0, $this->sentry->finishedSpans);
        self::assertCount(0, $this->sentry->breadcrumbs);
    }

    public function testSlowConnectionProducesWarning(): void
    {
        $collector = $this->createCollector();
        $collector->slowConnectionThreshold = -1;

        $collector->handleConnectionBegin('connection-token', 'yii\db\Connection::open');
        $collector->handleConnectionEnd('connection-token');

        self::assertSame('yes', $this->sentry->finishedSpans[0]['data']['slow_connection']);
        self::assertSame(Breadcrumb::LEVEL_WARNING, $this->sentry->breadcrumbs[0]['level']);
        $message = $this->sentry->breadcrumbs[0]['message'];
        self::assertIsString($message);
        self::assertStringContainsString('(SLOW:', $message);
    }

    public function testProfileHandlersCreateAndFinishSpan(): void
    {
        $collector = $this->createCollector();

        $collector->handleProfileBegin('SELECT * FROM users', 'yii\db\Command::query');

        self::assertCount(1, $this->sentry->startedSpans);
        $started = $this->sentry->startedSpans[0];
        self::assertSame('SELECT * FROM users', $started['name']);
        self::assertSame(SpanOpEnum::DB_QUERY, $started['op']);
        self::assertSame('SELECT', $started['data']['type']);

        $collector->handleProfileEnd('SELECT * FROM users');

        self::assertCount(1, $this->sentry->finishedSpans);
        self::assertSame($started['span'], $this->sentry->finishedSpans[0]['span']);
        self::assertSame('no', $this->sentry->finishedSpans[0]['data']['slow_query']);

        self::assertCount(1, $this->sentry->breadcrumbs);
        self::assertSame('Database query: SELECT', $this->sentry->breadcrumbs[0]['message']);
        self::assertSame(Breadcrumb::LEVEL_INFO, $this->sentry->breadcrumbs[0]['level']);
        self::assertSame('db.query', $this->sentry->breadcrumbs[0]['category']);
    }

    public function testProfileEndsUseLifoOrderForTheSameToken(): void
    {
        $collector = $this->createCollector();

        $collector->handleProfileBegin('SELECT * FROM users', 'yii\db\Command::query');
        $collector->handleProfileBegin('SELECT * FROM users', 'yii\db\Command::query');

        self::assertCount(2, $this->sentry->startedSpans);

        $collector->handleProfileEnd('SELECT * FROM users');

        self::assertCount(1, $this->sentry->finishedSpans);
        self::assertSame(
            $this->sentry->startedSpans[1]['span'],
            $this->sentry->finishedSpans[0]['span']
        );
    }

    public function testSlowQueryProducesWarning(): void
    {
        $collector = $this->createCollector();
        $collector->slowQueryThreshold = -1;

        $collector->handleProfileBegin('SELECT * FROM users', 'yii\db\Command::query');
        $collector->handleProfileEnd('SELECT * FROM users');

        self::assertSame('yes', $this->sentry->finishedSpans[0]['data']['slow_query']);
        self::assertSame(Breadcrumb::LEVEL_WARNING, $this->sentry->breadcrumbs[0]['level']);
        $message = $this->sentry->breadcrumbs[0]['message'];
        self::assertIsString($message);
        self::assertStringContainsString('(SLOW:', $message);
    }

    public function testProfileEndWithoutBeginDoesNothing(): void
    {
        $collector = $this->createCollector();

        $collector->handleProfileEnd('missing-token');

        self::assertCount(0, $this->sentry->finishedSpans);
        self::assertCount(0, $this->sentry->breadcrumbs);
    }

    /**
     * @dataProvider queryTypeFromCategoryProvider
     */
    public function testGetQueryTypeFromCategory(string $category, string $expectedType): void
    {
        self::assertSame($expectedType, $this->createCollector()->getQueryTypeFromCategoryForTest($category));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public function queryTypeFromCategoryProvider(): array
    {
        return [
            'query' => ['yii\db\Command::query', 'SELECT'],
            'execute' => ['yii\db\Command::execute', 'EXECUTE'],
            'other' => ['application', 'SQL'],
        ];
    }

    public function testAttachReturnsFalseWithoutApplication(): void
    {
        Yii::$app = null;

        self::assertFalse((new TestableDbCollector())->attach($this->sentry));
    }

    public function testAttachReturnsFalseWhenDbComponentIsMissing(): void
    {
        $this->createApplication();

        self::assertFalse((new TestableDbCollector())->attach($this->sentry));
    }

    public function testAttachReturnsFalseWhenLoggerIsNotSentryLogger(): void
    {
        $this->createApplication([
            'db' => [
                'class' => Connection::class,
                'dsn' => 'sqlite::memory:',
            ],
        ]);

        self::assertFalse((new TestableDbCollector())->attach($this->sentry));
    }

    public function testAttachEnablesProfilingAndRegistersHandlers(): void
    {
        $app = $this->createApplication([
            'db' => [
                'class' => Connection::class,
                'dsn' => 'sqlite::memory:',
            ],
        ]);

        $previousLogger = Yii::getLogger();

        try {
            new SentryLogger();
            $logger = Yii::getLogger();

            self::assertInstanceOf(SentryLogger::class, $logger);
            self::assertTrue((new TestableDbCollector())->attach($this->sentry));

            $db = $app->get('db');
            self::assertInstanceOf(Connection::class, $db);
            self::assertSame(DbCommand::class, $db->commandClass);
            self::assertTrue($db->enableProfiling);

            self::assertArrayHasKey(
                'pekopt\yii2sentry\collectors\DbCollector\DbCommand::internalExecute',
                $logger->handlers
            );
            self::assertArrayHasKey('yii\db\Connection::open', $logger->handlers);
        } finally {
            Yii::setLogger($previousLogger);
        }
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

    /**
     * @param array<string, mixed> $components
     */
    private function createApplication(array $components = []): Application
    {
        return new Application([
            'id' => 'yii2-sentry-test',
            'basePath' => dirname(__DIR__),
            'components' => $components,
        ]);
    }
}
