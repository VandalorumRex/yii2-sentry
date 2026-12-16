<?php

declare(strict_types=1);

namespace pekopt\yii2sentry\tests;

use pekopt\yii2sentry\collectors\CollectorInterface;
use pekopt\yii2sentry\collectors\HttpClientCollector;
use pekopt\yii2sentry\collectors\LogCollector\LogCollector;
use pekopt\yii2sentry\enum\CollectorsEnum;
use pekopt\yii2sentry\SentryComponent;
use PHPUnit\Framework\TestCase;
use Sentry\ClientBuilder;
use Sentry\SentrySdk;
use Sentry\State\Hub;
use Sentry\State\HubInterface;
use Sentry\State\Scope;
use Sentry\Tracing\SpanContext;
use Sentry\Tracing\TransactionContext;
use yii\base\Event;
use yii\console\Application as ConsoleApplication;

/**
 * @covers \pekopt\yii2sentry\SentryComponent
 */
final class SentryComponentTest extends TestCase
{
    /** @var HubInterface */
    private $originalHub;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalHub = SentrySdk::getCurrentHub();
    }

    protected function tearDown(): void
    {
        SentrySdk::setCurrentHub($this->originalHub);
        parent::tearDown();
    }

    public function testPrepareCollectorsConfigReturnsDefaults(): void
    {
        $component = new TestableSentryComponent();

        $config = $component->prepareCollectorsConfigForTest();

        self::assertArrayHasKey(CollectorsEnum::LOG_COLLECTOR, $config);
        self::assertArrayHasKey(CollectorsEnum::HTTP_CLIENT_COLLECTOR, $config);
        self::assertArrayHasKey(CollectorsEnum::REQUEST_COLLECTOR, $config);
        self::assertArrayHasKey(CollectorsEnum::CONSOLE_COLLECTOR, $config);
        self::assertArrayHasKey(CollectorsEnum::DB_COLLECTOR, $config);
    }

    public function testPrepareCollectorsConfigDisablesCollectorWhenFalse(): void
    {
        $component = new TestableSentryComponent();
        $component->collectorsConfig = [
            CollectorsEnum::DB_COLLECTOR => false,
        ];

        $config = $component->prepareCollectorsConfigForTest();

        self::assertArrayNotHasKey(CollectorsEnum::DB_COLLECTOR, $config);
        self::assertArrayHasKey(CollectorsEnum::LOG_COLLECTOR, $config);
    }

    public function testPrepareCollectorsConfigMergesCustomConfig(): void
    {
        $component = new TestableSentryComponent();
        $component->collectorsConfig = [
            CollectorsEnum::REQUEST_COLLECTOR => [
                'captureUser' => false,
            ],
        ];

        $config = $component->prepareCollectorsConfigForTest();

        $requestConfig = $config[CollectorsEnum::REQUEST_COLLECTOR];
        self::assertIsArray($requestConfig);
        self::assertFalse($requestConfig['captureUser'] ?? null);
        self::assertSame([404], $requestConfig['excludeStatusCodes'] ?? null);
    }

    public function testCheckShouldSampleAlwaysTrueAt100Percent(): void
    {
        $component = new TestableSentryComponent();
        $component->tracesSampleRatePercent = 100;

        self::assertSame(1000, $this->countSampled($component, 1000));
    }

    public function testCheckShouldSampleAlwaysFalseAt0Percent(): void
    {
        $component = new TestableSentryComponent();
        $component->tracesSampleRatePercent = 0;

        self::assertSame(0, $this->countSampled($component, 1000));
    }

    public function testCheckShouldSampleMatchesSmallPercent(): void
    {
        $component = new TestableSentryComponent();
        $component->tracesSampleRatePercent = 5;

        // Fixed seed: deterministic. 5% of 100000 draws is 5000; the old mt_rand(0, 100) gave ~5900 (6 in 101).
        $sampled = $this->countSampled($component, 100000);
        self::assertGreaterThan(4700, $sampled);
        self::assertLessThan(5300, $sampled);
    }

    private function countSampled(TestableSentryComponent $component, int $draws): int
    {
        mt_srand(20261216);
        $sampled = 0;
        for ($i = 0; $i < $draws; $i++) {
            $sampled += $component->checkShouldSampleForTest() ? 1 : 0;
        }
        mt_srand();

        return $sampled;
    }

    public function testStartSpanReturnsNullWhenNoParentSpan(): void
    {
        $client = ClientBuilder::create(['dsn' => null])->getClient();
        SentrySdk::setCurrentHub(new Hub($client));

        $component = new TestableSentryComponent();

        self::assertNull($component->startSpan('test', 'custom'));
    }

    public function testStartAndFinishSpanWithActiveTransaction(): void
    {
        $client = ClientBuilder::create(['dsn' => null])->getClient();
        $hub = new Hub($client);
        SentrySdk::setCurrentHub($hub);

        $transaction = $hub->startTransaction(new TransactionContext('tx'));
        $hub->setSpan($transaction);

        $component = new TestableSentryComponent();
        $span = $component->startSpan('db.query', 'db', ['sql' => 'SELECT 1']);

        self::assertNotNull($span);
        self::assertSame('db.query', $span->getDescription());
        self::assertSame('db', $span->getOp());
        self::assertSame('SELECT 1', $span->getData()['sql'] ?? null);

        $component->finishSpan($span, ['rows' => 1]);

        self::assertSame(1, $span->getData()['rows'] ?? null);
        self::assertNotNull($span->getEndTimestamp());

        // parent transaction restored as active span
        $activeSpan = $hub->getSpan();
        self::assertNotNull($activeSpan);
        self::assertSame((string)$transaction->getSpanId(), (string)$activeSpan->getSpanId());
    }

    public function testTraceReturnsCallableResultAndFinishesSpan(): void
    {
        $client = ClientBuilder::create(['dsn' => null])->getClient();
        $hub = new Hub($client);
        SentrySdk::setCurrentHub($hub);

        $transaction = $hub->startTransaction(new TransactionContext('tx'));
        $hub->setSpan($transaction);

        $component = new TestableSentryComponent();
        $component->tracesSampleRatePercent = 100;
        // force samplingNow to true
        $this->setPrivateProperty($component, 'samplingNow', true);

        $result = $component->trace('work', function () {
            return 42;
        }, 'custom', ['foo' => 'bar']);

        self::assertSame(42, $result);
    }

    public function testTraceSkipsSpanWhenNotSampling(): void
    {
        $component = new TestableSentryComponent();
        $this->setPrivateProperty($component, 'samplingNow', false);

        $called = false;
        $result = $component->trace('work', function () use (&$called) {
            $called = true;
            return 'ok';
        });

        self::assertTrue($called);
        self::assertSame('ok', $result);
    }

    public function testInitCollectorThrowsOnMissingClass(): void
    {
        $component = new TestableSentryComponent();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Collector config must contain a class string.');
        $component->initCollector([]);
    }

    public function testAddBreadcrumbAcceptsNullArgumentsLike10(): void
    {
        $component = new SentryComponent();

        // 1.0.x had untyped parameters; app code passes values that can be null.
        self::assertTrue($component->addBreadcrumb(null));
        self::assertTrue($component->addBreadcrumb('message', [], null, null, null));
    }

    public function testStartSpanAcceptsNullArgumentsLike10(): void
    {
        $client = ClientBuilder::create(['dsn' => null])->getClient();
        SentrySdk::setCurrentHub(new Hub($client));
        $transaction = SentrySdk::getCurrentHub()->startTransaction(new TransactionContext('test'));
        SentrySdk::getCurrentHub()->setSpan($transaction);
        $component = new SentryComponent();

        $span = $component->startSpan('job', null);

        self::assertNotNull($span);
        self::assertSame('custom', $span->getOp());
    }

    public function testInitCollectorAppliesConfigToCollector(): void
    {
        $component = new TestableSentryComponent();

        try {
            $component->initCollector([
                'class' => HttpClientCollector::class,
                'urlMaskPatterns' => ['/secret/' => '***'],
                'logCategory' => 'custom-category',
            ]);

            $collector = end($component->collectorsList);
            self::assertInstanceOf(HttpClientCollector::class, $collector);
            self::assertSame(['/secret/' => '***'], $collector->urlMaskPatterns);
            self::assertSame('custom-category', $collector->logCategory);
        } finally {
            Event::offAll();
        }
    }

    public function testBootstrapWithDefaultCollectorsAttachesLogCollector(): void
    {
        $app = new ConsoleApplication(['id' => 'sentry-test', 'basePath' => sys_get_temp_dir()]);
        $component = new SentryComponent([
            'dsn' => 'http://public@example.com/1',
            'options' => ['transport' => new RecordingTransport(), 'default_integrations' => false],
        ]);

        try {
            $component->bootstrap($app);

            $classes = array_map('get_class', $component->collectorsList);
            self::assertContains(LogCollector::class, $classes);
        } finally {
            Event::offAll();
            \Yii::$app = null;
        }
    }

    /**
     * @param mixed $value
     */
    private function setPrivateProperty(object $object, string $name, $value): void
    {
        $class = $object instanceof SentryComponent ? SentryComponent::class : get_class($object);
        $property = new \ReflectionProperty($class, $name);
        if (PHP_VERSION_ID < 80100) {
            $property->setAccessible(true);
        }
        $property->setValue($object, $value);
    }
}
