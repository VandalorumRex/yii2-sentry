<?php

// Generated from the 1.0.x API (master 4764aa4): subclasses that override every overridable method
// with its 1.0.x signature. ApiCompatibilityTest loads this file in a separate PHP process: if a
// signature in src/ changes incompatibly, PHP fails with a fatal error and the test fails.
// phpcs:ignoreFile

declare(strict_types=1);

namespace pekopt\yii2sentry\tests\Fixtures;

class Api10Logger extends \pekopt\yii2sentry\Logger
{
    public function init(): void
    {
        throw new \LogicException('not called');
    }

    public function registerHandler(string $category, callable $beginCallback, callable $endCallback): void
    {
        throw new \LogicException('not called');
    }

    public function log($message, $level, $category = 'application'): void
    {
        throw new \LogicException('not called');
    }
}

class Api10SentryComponent extends \pekopt\yii2sentry\SentryComponent
{
    public function bootstrap($app)
    {
        throw new \LogicException('not called');
    }

    public function initSentrySdk(): bool
    {
        throw new \LogicException('not called');
    }

    public function initCollector(array $config): void
    {
        throw new \LogicException('not called');
    }

    public function trace(string $name, callable $callable, ?string $op = NULL, array $initialData = [])
    {
        throw new \LogicException('not called');
    }

    public function addBreadcrumb($message, array $data = [], $level = \Sentry\Breadcrumb::LEVEL_INFO, $category = 'default', $logCategory = 'sentry'): bool
    {
        throw new \LogicException('not called');
    }

    protected function setContextTags(): void
    {
        throw new \LogicException('not called');
    }

    public function startSpan($name, $op = 'custom', array $data = []): ?\Sentry\Tracing\Span
    {
        throw new \LogicException('not called');
    }

    public function finishSpan(\Sentry\Tracing\Span $span, array $finalData = [], ?\Sentry\Tracing\SpanStatus $status = NULL): void
    {
        throw new \LogicException('not called');
    }

    protected function getRelease()
    {
        throw new \LogicException('not called');
    }

    protected function prepareCollectorsConfig(): array
    {
        throw new \LogicException('not called');
    }

    protected function checkShouldSample(): bool
    {
        throw new \LogicException('not called');
    }
}

class Api10BaseCollector extends \pekopt\yii2sentry\collectors\BaseCollector
{
    public function attach(\pekopt\yii2sentry\SentryComponent $sentryComponent): bool
    {
        throw new \LogicException('not called');
    }

    public function setTags(\Sentry\State\Scope $scope): void
    {
        throw new \LogicException('not called');
    }

    protected function addBreadcrumb($message, array $data = [], $level = \Sentry\Breadcrumb::LEVEL_INFO, $category = 'default'): bool
    {
        throw new \LogicException('not called');
    }
}

class Api10CollectorInterface implements \pekopt\yii2sentry\collectors\CollectorInterface
{
    public function attach(\pekopt\yii2sentry\SentryComponent $sentryComponent): bool
    {
        throw new \LogicException('not called');
    }

    public function setTags(\Sentry\State\Scope $scope): void
    {
        throw new \LogicException('not called');
    }
}

class Api10ConsoleCollector extends \pekopt\yii2sentry\collectors\ConsoleCollector
{
    public function attach(\pekopt\yii2sentry\SentryComponent $sentryComponent): bool
    {
        throw new \LogicException('not called');
    }

    public function setTags(\Sentry\State\Scope $scope): void
    {
        throw new \LogicException('not called');
    }

    protected function startGenericTransaction(): ?\Sentry\Tracing\Transaction
    {
        throw new \LogicException('not called');
    }

    protected function updateTransactionWithCommandInfo($event): void
    {
        throw new \LogicException('not called');
    }

    protected function finishCommandTracking()
    {
        throw new \LogicException('not called');
    }

    protected function sanitizeParams($params)
    {
        throw new \LogicException('not called');
    }

    protected function formatBytes($bytes, $precision = 2)
    {
        throw new \LogicException('not called');
    }

    protected function addBreadcrumb($message, array $data = [], $level = \Sentry\Breadcrumb::LEVEL_INFO, $category = 'default'): bool
    {
        throw new \LogicException('not called');
    }
}

class Api10DbCollector extends \pekopt\yii2sentry\collectors\DbCollector\DbCollector
{
    public function attach(\pekopt\yii2sentry\SentryComponent $sentryComponent): bool
    {
        throw new \LogicException('not called');
    }

    protected function attachQueryEvents(): void
    {
        throw new \LogicException('not called');
    }

    protected function attachConnectionEvents(): void
    {
        throw new \LogicException('not called');
    }

    protected function enableDbProfiling(): void
    {
        throw new \LogicException('not called');
    }

    protected function attachTransactionEvents(): void
    {
        throw new \LogicException('not called');
    }

    public function handleConnectionBegin(string $token, string $category): void
    {
        throw new \LogicException('not called');
    }

    public function handleConnectionEnd(string $token): void
    {
        throw new \LogicException('not called');
    }

    public function handleProfileBegin(string $token, string $category): void
    {
        throw new \LogicException('not called');
    }

    public function handleProfileEnd(string $token): void
    {
        throw new \LogicException('not called');
    }

    protected function getQueryTypeFromCategory(string $category): string
    {
        throw new \LogicException('not called');
    }

    protected function getQueryType(string $sql): string
    {
        throw new \LogicException('not called');
    }

    public function setTags(\Sentry\State\Scope $scope): void
    {
        throw new \LogicException('not called');
    }

    protected function addBreadcrumb($message, array $data = [], $level = \Sentry\Breadcrumb::LEVEL_INFO, $category = 'default'): bool
    {
        throw new \LogicException('not called');
    }
}

class Api10DbCommand extends \pekopt\yii2sentry\collectors\DbCollector\DbCommand
{
    protected function internalExecute($rawSql): void
    {
        throw new \LogicException('not called');
    }
}

class Api10HttpClientCollector extends \pekopt\yii2sentry\collectors\HttpClientCollector
{
    public function attach(\pekopt\yii2sentry\SentryComponent $sentryComponent): bool
    {
        throw new \LogicException('not called');
    }

    protected function startRequestTimer(\yii\httpclient\Request $request): void
    {
        throw new \LogicException('not called');
    }

    protected function endRequestTimer(\yii\httpclient\Request $request, $response = NULL)
    {
        throw new \LogicException('not called');
    }

    protected function getRequestUrl(\yii\httpclient\Request $request)
    {
        throw new \LogicException('not called');
    }

    protected function sanitizeUrl(string $url): string
    {
        throw new \LogicException('not called');
    }

    protected function sanitizeHeaders($headers)
    {
        throw new \LogicException('not called');
    }

    public function setTags(\Sentry\State\Scope $scope): void
    {
        throw new \LogicException('not called');
    }

    protected function addBreadcrumb($message, array $data = [], $level = \Sentry\Breadcrumb::LEVEL_INFO, $category = 'default'): bool
    {
        throw new \LogicException('not called');
    }
}

class Api10LogCollector extends \pekopt\yii2sentry\collectors\LogCollector\LogCollector
{
    public function attach(\pekopt\yii2sentry\SentryComponent $sentryComponent): bool
    {
        throw new \LogicException('not called');
    }

    public function setTags(\Sentry\State\Scope $scope): void
    {
        throw new \LogicException('not called');
    }

    protected function addBreadcrumb($message, array $data = [], $level = \Sentry\Breadcrumb::LEVEL_INFO, $category = 'default'): bool
    {
        throw new \LogicException('not called');
    }
}

class Api10LogTarget extends \pekopt\yii2sentry\collectors\LogCollector\LogTarget
{
    public function init(): void
    {
        throw new \LogicException('not called');
    }

    protected function getContextMessage()
    {
        throw new \LogicException('not called');
    }

    public function export(): void
    {
        throw new \LogicException('not called');
    }

    protected function exportMessage($message): void
    {
        throw new \LogicException('not called');
    }

    protected function captureException(\Throwable $exception, array $options = []): void
    {
        throw new \LogicException('not called');
    }

    protected function captureMessage(string $message, ?\Sentry\Severity $level = NULL, array $options = []): void
    {
        throw new \LogicException('not called');
    }

    protected function getLevelName(int $level): \Sentry\Severity
    {
        throw new \LogicException('not called');
    }

    protected function formatTraces(array $traces): array
    {
        throw new \LogicException('not called');
    }

    protected function isCategoryExcluded(string $category): bool
    {
        throw new \LogicException('not called');
    }

    protected function isMessageExcluded(string $message): bool
    {
        throw new \LogicException('not called');
    }
}

class Api10RequestCollector extends \pekopt\yii2sentry\collectors\RequestCollector
{
    public function attach(\pekopt\yii2sentry\SentryComponent $sentryComponent): bool
    {
        throw new \LogicException('not called');
    }

    public function setTags(\Sentry\State\Scope $scope): void
    {
        throw new \LogicException('not called');
    }

    protected function startRequestTransaction(): ?\Sentry\Tracing\Transaction
    {
        throw new \LogicException('not called');
    }

    protected function setUserContext()
    {
        throw new \LogicException('not called');
    }

    protected function collectRequestData()
    {
        throw new \LogicException('not called');
    }

    protected function collectActionData($event)
    {
        throw new \LogicException('not called');
    }

    protected function collectResponseData($event)
    {
        throw new \LogicException('not called');
    }

    protected function finishRequestTracking()
    {
        throw new \LogicException('not called');
    }

    protected function sanitizeHeaders($headers)
    {
        throw new \LogicException('not called');
    }

    protected function sanitizeData($data)
    {
        throw new \LogicException('not called');
    }

    protected function formatBytes($bytes, $precision = 2)
    {
        throw new \LogicException('not called');
    }

    protected function addBreadcrumb($message, array $data = [], $level = \Sentry\Breadcrumb::LEVEL_INFO, $category = 'default'): bool
    {
        throw new \LogicException('not called');
    }
}

class Api10CollectorsEnum extends \pekopt\yii2sentry\enum\CollectorsEnum
{

}

class Api10SpanOpEnum extends \pekopt\yii2sentry\enum\SpanOpEnum
{

}
