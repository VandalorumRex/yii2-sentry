<?php

declare(strict_types=1);

namespace pekopt\yii2sentry\tests;

use pekopt\yii2sentry\collectors\RequestCollector;
use pekopt\yii2sentry\SentryComponent;
use yii\base\ActionEvent;
use yii\base\Event;

final class TestableRequestCollector extends RequestCollector
{
    public function setSentryComponentForTest(SentryComponent $sentryComponent): void
    {
        $this->sentryComponent = $sentryComponent;
    }

    /**
     * @param array<array-key, mixed> $headers
     * @return array<array-key, mixed>
     */
    public function sanitizeHeadersForTest(array $headers): array
    {
        return $this->sanitizeHeaders($headers);
    }

    /**
     * @param array<array-key, mixed> $data
     * @return array<array-key, mixed>
     */
    public function sanitizeDataForTest(array $data): array
    {
        return $this->sanitizeData($data);
    }

    public function formatBytesForTest(int $bytes, int $precision = 2): string
    {
        return $this->formatBytes($bytes, $precision);
    }

    public function collectActionDataForTest(ActionEvent $event): void
    {
        $this->collectActionData($event);
    }

    public function collectResponseDataForTest(Event $event): void
    {
        $this->collectResponseData($event);
    }
}
