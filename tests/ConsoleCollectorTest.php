<?php

declare(strict_types=1);

namespace pekopt\yii2sentry\tests;

use PHPUnit\Framework\TestCase;
use Sentry\Breadcrumb;
use Sentry\State\Scope;
use Sentry\Tracing\Transaction;
use Sentry\Tracing\TransactionContext;
use yii\base\Action;
use yii\base\ActionEvent;
use yii\base\Module;
use yii\console\Controller;

/**
 * @covers \pekopt\yii2sentry\collectors\ConsoleCollector
 */
final class ConsoleCollectorTest extends TestCase
{
    private RecordingSentryComponent $sentry;

    private TestableConsoleCollector $collector;

    /** @var \yii\console\Application|\yii\web\Application|null */
    private $originalApp;

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalApp = \Yii::$app;
        $this->sentry = new RecordingSentryComponent();
        $this->collector = new TestableConsoleCollector();
        $this->collector->setSentryComponentForTest($this->sentry);
    }

    protected function tearDown(): void
    {
        \Yii::$app = $this->originalApp;

        parent::tearDown();
    }

    /**
     * @dataProvider formatBytesProvider
     */
    public function testFormatBytes(int $bytes, int $precision, string $expected): void
    {
        self::assertSame($expected, $this->collector->formatBytesForTest($bytes, $precision));
    }

    /**
     * @return array<string, array{int, int, string}>
     */
    public function formatBytesProvider(): array
    {
        return [
            'zero' => [0, 2, '0 B'],
            'one kilobyte' => [1024, 2, '1 KB'],
            'one and a half kilobytes' => [1536, 2, '1.5 KB'],
            'rounded kilobytes' => [1536, 0, '2 KB'],
            'one megabyte' => [1048576, 2, '1 MB'],
        ];
    }

    public function testSanitizeParamsHidesSensitiveValuesRecursively(): void
    {
        $params = $this->collector->sanitizeParamsForTest([
            'username' => 'john',
            'password' => 'secret',
            'profile' => [
                'name' => 'John',
                'token' => 'abc',
            ],
            'api_key' => '1234',
            'page' => 2,
        ]);

        self::assertSame([
            'username' => 'john',
            'password' => '[HIDDEN]',
            'profile' => [
                'name' => 'John',
                'token' => '[HIDDEN]',
            ],
            'api_key' => '[HIDDEN]',
            'page' => 2,
        ], $params);
    }

    public function testSanitizeParamsPreservesIntKeysAndHidesSensitiveValues(): void
    {
        $params = $this->collector->sanitizeParamsForTest([
            0 => 'first',
            'password' => 'secret',
            'nested' => [
                0 => 'ok',
                'token' => 'abc',
            ],
        ]);

        self::assertSame([
            0 => 'first',
            'password' => '[HIDDEN]',
            'nested' => [
                0 => 'ok',
                'token' => '[HIDDEN]',
            ],
        ], $params);
    }

    public function testSetTagsSetsConsoleType(): void
    {
        $scope = new Scope();

        $this->collector->setTags($scope);

        $tags = $this->getScopeTags($scope);
        self::assertSame('console', $tags['type'] ?? null);
    }

    public function testSetTagsSetsCommandTagsWhenCommandDataPresent(): void
    {
        $this->collector->setCommandDataForTest([
            'command' => 'migrate',
            'action' => 'up',
        ]);

        $scope = new Scope();
        $this->collector->setTags($scope);

        $tags = $this->getScopeTags($scope);
        self::assertSame('console', $tags['type'] ?? null);
        self::assertSame('migrate', $tags['console.command'] ?? null);
        self::assertSame('up', $tags['console.action'] ?? null);
    }

    public function testUpdateTransactionWithCommandInfoIgnoresWhenNoTransaction(): void
    {
        $this->bootConsoleApp();

        $controller = $this->createController();
        $action = new Action('index', $controller);
        $event = new ActionEvent($action);
        $event->sender = $controller;

        $this->collector->setTransactionForTest(null);
        $this->collector->updateTransactionWithCommandInfoForTest($event);

        self::assertCount(0, $this->sentry->breadcrumbs);
        self::assertSame([], $this->collector->getCommandDataForTest());
    }

    public function testUpdateTransactionWithCommandInfoIgnoresInvalidSender(): void
    {
        $this->bootConsoleApp();

        $transaction = new Transaction(new TransactionContext(), $this->createNoopHub());
        $transaction->setName('console.command');

        $controller = $this->createController();
        $action = new Action('index', $controller);
        $event = new ActionEvent($action);
        $event->sender = new \stdClass();

        $this->collector->setTransactionForTest($transaction);
        $this->collector->updateTransactionWithCommandInfoForTest($event);

        self::assertSame('console.command', $transaction->getName());
        self::assertCount(0, $this->sentry->breadcrumbs);
        self::assertSame([], $this->collector->getCommandDataForTest());
    }

    public function testUpdateTransactionWithCommandInfoUpdatesTransactionAndAddsBreadcrumb(): void
    {
        $this->bootConsoleApp(['--force', '42']);

        $transaction = new Transaction(new TransactionContext(), $this->createNoopHub());
        $transaction->setName('console.command');

        $controller = $this->createController();
        $action = new Action('index', $controller);
        $event = new ActionEvent($action);
        $event->sender = $controller;

        $this->collector->setCommandStartTimeForTest(123.0);
        $this->collector->setTransactionForTest($transaction);
        $this->collector->updateTransactionWithCommandInfoForTest($event);

        self::assertSame(get_class($controller) . '::index', $transaction->getName());

        $data = $transaction->getData();
        self::assertSame('test/index', $data['command'] ?? null);
        self::assertSame('index', $data['action'] ?? null);
        self::assertSame(get_class($controller), $data['controller'] ?? null);
        self::assertSame(['--force', '42'], $data['params'] ?? null);

        $commandData = $this->collector->getCommandDataForTest();
        self::assertSame('test', $commandData['command'] ?? null);
        self::assertSame('index', $commandData['action'] ?? null);
        self::assertSame('test/index', $commandData['route'] ?? null);
        self::assertSame(get_class($controller), $commandData['class'] ?? null);
        self::assertSame(['--force', '42'], $commandData['params'] ?? null);
        self::assertSame(123.0, $commandData['start_time'] ?? null);

        self::assertCount(1, $this->sentry->breadcrumbs);
        $breadcrumb = $this->sentry->breadcrumbs[0];
        self::assertSame('Console Command: test/index', $breadcrumb['message']);
        self::assertSame([
            'command' => 'test',
            'action' => 'index',
        ], $breadcrumb['data']);
        self::assertSame(Breadcrumb::LEVEL_INFO, $breadcrumb['level']);
        self::assertSame('console.command', $breadcrumb['category']);
    }

    public function testFinishCommandTrackingDoesNothingWithoutTransaction(): void
    {
        $this->collector->setTransactionForTest(null);
        $this->collector->setCommandStartTimeForTest(microtime(true) - 1);

        $this->collector->finishCommandTrackingForTest();

        self::assertCount(0, $this->sentry->breadcrumbs);
    }

    public function testFinishCommandTrackingFinishesTransaction(): void
    {
        $hub = $this->createNoopHub();
        $transaction = new Transaction(new TransactionContext(), $hub);
        $transaction->initSpanRecorder();

        $this->collector->setTransactionForTest($transaction);
        $this->collector->setCommandStartTimeForTest(microtime(true) - 0.5);
        $this->collector->setCommandDataForTest([
            'command' => 'test',
            'action' => 'index',
        ]);

        $this->collector->finishCommandTrackingForTest();

        $data = $transaction->getData();
        self::assertArrayHasKey('command_final', $data);
        self::assertArrayHasKey('memory_peak', $data);
        self::assertArrayHasKey('processing_time', $data);
        self::assertArrayHasKey('performance', $data);
        $commandFinal = $data['command_final'];
        self::assertIsArray($commandFinal);
        self::assertSame('test', $commandFinal['command'] ?? null);
        self::assertSame('index', $commandFinal['action'] ?? null);
        self::assertArrayHasKey('duration', $commandFinal);

        self::assertCount(1, $this->sentry->breadcrumbs);
        $breadcrumb = $this->sentry->breadcrumbs[0];
        self::assertSame('Console command completed', $breadcrumb['message']);
        self::assertSame(Breadcrumb::LEVEL_INFO, $breadcrumb['level']);
        self::assertSame('console.complete', $breadcrumb['category']);
    }

    /**
     * @param array<int, string> $params
     */
    private function bootConsoleApp(array $params = []): void
    {
        new \yii\console\Application([
            'id' => 'test-app',
            'basePath' => dirname(__DIR__),
        ]);

        $request = new class extends \yii\console\Request {
            /** @var array<int, string> */
            public $params = [];

            /**
             * @return array<int, string>
             */
            public function getParams()
            {
                return $this->params;
            }
        };
        $request->params = $params;

        $app = \Yii::$app;
        if ($app === null) {
            throw new \RuntimeException('Yii application was not initialized.');
        }
        $app->set('request', $request);
    }

    private function createController(): Controller
    {
        return new class ('test', new Module('app')) extends Controller {
            public function init(): void
            {
            }
        };
    }

    private function createNoopHub(): \Sentry\State\Hub
    {
        return new \Sentry\State\Hub();
    }

    /**
     * @return array<string, string>
     */
    private function getScopeTags(Scope $scope): array
    {
        $property = new \ReflectionProperty(Scope::class, 'tags');
        if (PHP_VERSION_ID < 80100) {
            $property->setAccessible(true);
        }

        /** @var array<string, string> $tags */
        $tags = $property->getValue($scope);

        return $tags;
    }
}

