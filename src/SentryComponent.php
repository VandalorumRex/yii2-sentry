<?php

namespace pekopt\yii2sentry;

use pekopt\yii2sentry\collectors\BaseCollector;
use pekopt\yii2sentry\collectors\CollectorInterface;
use pekopt\yii2sentry\collectors\ConsoleCollector;
use pekopt\yii2sentry\collectors\DbCollector\DbCollector;
use pekopt\yii2sentry\collectors\HttpClientCollector;
use pekopt\yii2sentry\collectors\LogCollector\LogCollector;
use pekopt\yii2sentry\collectors\LogCollector\LogTarget;
use pekopt\yii2sentry\collectors\RequestCollector;
use pekopt\yii2sentry\enum\CollectorsEnum;
use pekopt\yii2sentry\enum\SpanOpEnum;
use Sentry\Breadcrumb;
use Sentry\ClientBuilder;
use Sentry\SentrySdk;
use Sentry\State\Hub;
use Sentry\State\Scope;
use Sentry\Tracing\Span;
use Sentry\Tracing\SpanContext;
use Sentry\Tracing\SpanStatus;
use Yii;
use yii\base\BootstrapInterface;
use yii\base\Component;
use yii\helpers\ArrayHelper;

/**
 * SentryComponent is a Yii2 component that integrates with Sentry for error tracking and performance monitoring.
 */
class SentryComponent extends Component implements BootstrapInterface
{
    /**
     * @var string The Sentry DSN
     */
    public string $dsn;

    /**
     * @var string The environment (e.g., 'production', 'staging', 'development')
     */
    public string $environment = 'production';

    /**
     * @var int Sample rate for performance monitoring (0% - 100%).
     * In the Sentry SDK, we always set 100% (float 1), sampling is implemented by SentryComponent.
     */
    public int $tracesSampleRatePercent = 100;

    /**
     * @var float Sample rate for performance profiling (0.0 - 1.0) from the subset of traces.
     */
    public float $profilesSampleRate = 1.0;

    /**
     * @var array<string, mixed> Additional options for Sentry SDK
     */
    public array $options = [];

    /**
     * @var array<string, string> Tags to add to every event
     */
    public array $tags = [];

    public string $appId = 'yiiapp';

    public string $logCategory = 'sentry';

    /**
     * @var array<string, mixed> Configuration of information-gathering classes.
     */
    public array $collectorsConfig = [];

    /**
     * @var CollectorInterface[] List of collectors objects
     */
    public array $collectorsList = [];

    /**
     * @var array<string, Span> Mapping of span IDs to parent spans for hierarchy tracking
     */
    private array $parentSpans = [];

    protected bool $samplingNow = false;

    /**
     * {@inheritdoc}
     * @return void
     */
    public function bootstrap($app)
    {
        if (!$this->initSentrySdk()) {
            return;
        }

        $this->samplingNow = $this->checkShouldSample();

        $collectorConfig = $this->prepareCollectorsConfig();

        if (!$this->samplingNow) {
            $collectorConfig = array_filter($collectorConfig, function ($key) {
                return !in_array($key, [
                    CollectorsEnum::HTTP_CLIENT_COLLECTOR,
                    CollectorsEnum::REQUEST_COLLECTOR,
                    CollectorsEnum::CONSOLE_COLLECTOR,
                    CollectorsEnum::DB_COLLECTOR
                ]);
            }, ARRAY_FILTER_USE_KEY);
        }

        foreach ($collectorConfig as $config) {
            if (!is_array($config)) {
                continue;
            }
            /** @var array<string, mixed> $config */
            $this->initCollector($config);
        }

        $this->setContextTags();
    }

    /**
     * {@inheritdoc}
     */
    public function initSentrySdk(): bool
    {
        if (empty($this->dsn)) {
            Yii::error('Sentry DSN not provided', __METHOD__);

            return false;
        }

        /** @var array<string, mixed> $options */
        $options = array_merge_recursive([
            'dsn' => $this->dsn,
            'environment' => $this->environment,
            'traces_sample_rate' => 1,
            'profiles_sample_rate' => $this->profilesSampleRate,
            'release' => $this->getRelease(),
            'send_default_pii' => true,
            'integrations' => function (array $integrations) {
                return array_filter($integrations, function ($integration) {
                    return !(
                        ($integration instanceof \Sentry\Integration\ErrorListenerIntegration)
                        || ($integration instanceof \Sentry\Integration\ExceptionListenerIntegration)
                        || ($integration instanceof \Sentry\Integration\FatalErrorListenerIntegration)
                    );
                });
            }
        ], $this->options);

        // @phpstan-ignore if.alwaysFalse (runtime constant)
        if (YII_DEBUG) {
            Yii::info('Initializing Sentry with options: ' . json_encode($options), __METHOD__);
        }

        $client = ClientBuilder::create($options)->getClient();
        SentrySdk::init()->bindClient($client);
        $hub = new Hub($client);
        SentrySdk::setCurrentHub($hub);

        return true;
    }

    /**
     * @param array<string, mixed> $config
     */
    public function initCollector(array $config): void
    {
        $class = $config['class'] ?? null;
        if (!is_string($class) || $class === '') {
            throw new \InvalidArgumentException('Collector config must contain a class string.');
        }

        // Pass the whole config so its keys become collector properties. createObject($class, $params)
        // would hand them to the constructor as arguments, where BaseObject drops them.
        /** @var array{class: class-string} $config */
        $collector = Yii::createObject($config);
        if (!$collector instanceof CollectorInterface) {
            throw new \InvalidArgumentException('Collector must implement ' . CollectorInterface::class);
        }

        if ($collector->attach($this)) {
            $this->collectorsList[] = $collector;
        }
    }

    /**
     * Wrap important operation into span
     *
     * @param array<string, mixed> $initialData
     * @return mixed
     */
    public function trace(string $name, callable $callable, ?string $op = null, array $initialData = [])
    {
        if (!$this->samplingNow) {
            return $callable();
        }

        $span = $this->startSpan($name, $op ?? SpanOpEnum::CUSTOM, $initialData);

        if ($span === null) {
            Yii::error('Trace span start error');

            return $callable();
        }

        try {
            $result = $callable();

            // Mark the span as successful and finish it
            $this->finishSpan($span, ['status' => 'success']);

            return $result;
        } catch (\Throwable $exception) {
            // In case of exception, mark the span as failed
            $this->finishSpan(
                $span,
                [
                    'status' => 'error',
                    'error' => $exception->getMessage(),
                    'error_type' => get_class($exception)
                ],
                SpanStatus::internalError()
            );

            // Re-throw the exception
            throw $exception;
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    public function addBreadcrumb(
        ?string $message,
        array $data = [],
        ?string $level = Breadcrumb::LEVEL_INFO,
        ?string $category = 'default',
        ?string $logCategory = 'sentry'
    ): bool {
        // 1.0.x accepted untyped values here; keep null working (it used to mean "default").
        $level = $level ?? Breadcrumb::LEVEL_INFO;
        $category = $category ?? 'default';
        $logCategory = $logCategory ?? 'sentry';

        try {
            $hub = SentrySdk::getCurrentHub();

            $breadcrumb = new Breadcrumb(
                $level,
                'default',
                $category,
                $message,
                $data
            );

            $hub->addBreadcrumb($breadcrumb);

            Yii::debug("Added breadcrumb: {$message}", $logCategory);

            return true;
        } catch (\Throwable $e) {
            Yii::error('Failed to add breadcrumb: ' . $e->getMessage(), $logCategory);
            return false;
        }
    }

    protected function setContextTags(): void
    {
        SentrySdk::getCurrentHub()->configureScope(function (Scope $scope) {
            $scope->setTag('yii_version', Yii::getVersion());
            $scope->setTag('php_version', PHP_VERSION);

            $appId = $this->appId;
            if ($appId === '' && Yii::$app !== null) {
                $appId = Yii::$app->id;
            }
            $scope->setTag('app_id', $appId);

            foreach ($this->collectorsList as $collector) {
                $collector->setTags($scope);
            }

            foreach ($this->tags as $key => $value) {
                $scope->setTag($key, $value);
            }
        });
    }

    /**
     * @param array<string, mixed> $data
     */
    public function startSpan(?string $name, ?string $op = 'custom', array $data = []): ?Span
    {
        $op = $op ?? SpanOpEnum::CUSTOM;

        try {
            $hub = SentrySdk::getCurrentHub();
            $parentSpan = $hub->getSpan();

            if ($parentSpan === null) {
                Yii::error("Failed to create span: parent span not found", $this->logCategory);

                return null;
            }

            $context = new SpanContext();
            $context->setOp($op);
            $context->setDescription($name);

            $span = $parentSpan->startChild($context);

            // Save the parent span for later restoration
            $spanId = (string)$span->getSpanId();
            $this->parentSpans[$spanId] = $parentSpan;

            if (!empty($data)) {
                $span->setData($data);
            }

            // Make the new span active
            $hub->configureScope(function (Scope $scope) use ($span) {
                $scope->setSpan($span);
            });

            Yii::debug("Started span: {$name} ({$op}) [ID: {$spanId}]", $this->logCategory);

            return $span;
        } catch (\Throwable $e) {
            Yii::error("Failed to create span: " . $e->getMessage(), $this->logCategory);
            return null;
        }
    }

    /**
     * @param array<string, mixed> $finalData
     */
    public function finishSpan(Span $span, array $finalData = [], ?SpanStatus $status = null): void
    {
        try {
            $spanId = (string)$span->getSpanId();

            // Update span with final data
            if (!empty($finalData)) {
                $span->setData(array_merge($span->getData(), $finalData));
            }

            // Set status if provided
            if ($status !== null) {
                $span->setStatus($status);
            } elseif ($span->getStatus() === null) {
                // Default to OK if not set
                $span->setStatus(SpanStatus::ok());
            }

            // Finish the span
            $span->finish();

            // Restore parent span as active if available
            if (isset($this->parentSpans[$spanId])) {
                $parentSpan = $this->parentSpans[$spanId];
                $hub = SentrySdk::getCurrentHub();

                $hub->configureScope(function (Scope $scope) use ($parentSpan) {
                    $scope->setSpan($parentSpan);
                });

                // Clean up
                unset($this->parentSpans[$spanId]);

                Yii::debug("Finished span [ID: {$spanId}] and restored parent span", $this->logCategory);
            } else {
                Yii::debug("Finished span [ID: {$spanId}] (no parent to restore)", $this->logCategory);
            }
        } catch (\Throwable $e) {
            Yii::error("Failed to finish span: " . $e->getMessage(), $this->logCategory);
        }
    }

    /**
     * Returns the release version
     *
     * @return string|null
     */
    protected function getRelease()
    {
        // Try to get release from environment variable
        $release = getenv('SENTRY_RELEASE');
        if (is_string($release) && $release !== '') {
            return $release;
        }

        // Try to get from composer installed.json if available
        $composerInstalledPath = Yii::getAlias('@vendor/composer/installed.json');
        if (file_exists($composerInstalledPath)) {
            $content = file_get_contents($composerInstalledPath);
            if ($content === false) {
                return null;
            }
            $installed = json_decode($content, true);
            if (!is_array($installed)) {
                return null;
            }

            // Format changed in Composer 2.0
            $packages = isset($installed['packages']) && is_array($installed['packages'])
                ? $installed['packages'] : $installed;

            $app = Yii::$app;
            $appId = $app !== null ? $app->id : null;

            // Try to find the main package
            foreach ($packages as $package) {
                if (!is_array($package)) {
                    continue;
                }
                if ($appId !== null && isset($package['name']) && $package['name'] === $appId) {
                    $version = $package['version'] ?? null;
                    return is_string($version) ? $version : null;
                }
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    protected function prepareCollectorsConfig(): array
    {
        $default = [
            CollectorsEnum::LOG_COLLECTOR => [
                'class' => LogCollector::class,
                'targetOptions' => [
                    'class' => LogTarget::class,
                    'logVars' => ['_GET', '_POST', '_COOKIE', '_SESSION'],
                    'except' => ['yii\web\HttpException:404'],
                    'levels' => ['error', 'warning']
                ],
            ],
            CollectorsEnum::HTTP_CLIENT_COLLECTOR => [
                'class' => HttpClientCollector::class,
            ],
            CollectorsEnum::REQUEST_COLLECTOR => [
                'class' => RequestCollector::class,
                'captureUser' => true,
                'excludeStatusCodes' => [404],
            ],
            CollectorsEnum::CONSOLE_COLLECTOR => [
                'class' => ConsoleCollector::class,
            ],
            CollectorsEnum::DB_COLLECTOR => [
                'class' => DbCollector::class,
            ]
        ];

        $merged = $default;

        // Apply custom configurations or disable collectors
        foreach ($this->collectorsConfig as $key => $config) {
            if ($config === false) {
                unset($merged[$key]); // Disable collector
            } elseif (is_array($config) && array_key_exists($key, $merged)) {
                $base = $merged[$key];
                $baseConfig = is_array($base) ? $base : [];
                // Use Yii2's ArrayHelper to merge configurations
                // This automatically handles ReplaceArrayValue and UnsetArrayValue objects
                $merged[$key] = ArrayHelper::merge($baseConfig, $config);
            } elseif (!isset($merged[$key])) {
                $merged[$key] = $config; // Add custom collector
            }
        }

        return $merged;
    }

    protected function checkShouldSample(): bool
    {
        // 1..100, so 0% never samples and 100% always does (0..100 sampled 0% about 1 time in 101).
        $randomValue = mt_rand(1, 100);

        return $randomValue <= $this->tracesSampleRatePercent;
    }
}
