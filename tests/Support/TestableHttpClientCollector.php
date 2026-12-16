<?php

declare(strict_types=1);

namespace pekopt\yii2sentry\tests;

use pekopt\yii2sentry\collectors\HttpClientCollector;
use pekopt\yii2sentry\SentryComponent;
use yii\httpclient\Request;
use yii\httpclient\Response;

final class TestableHttpClientCollector extends HttpClientCollector
{
    public function setSentryComponentForTest(SentryComponent $sentryComponent): void
    {
        $this->sentryComponent = $sentryComponent;
    }

    public function startRequestTimerForTest(Request $request): void
    {
        $this->startRequestTimer($request);
    }

    public function endRequestTimerForTest(Request $request, ?Response $response = null): void
    {
        $this->endRequestTimer($request, $response);
    }

    public function getRequestUrlForTest(Request $request): string
    {
        return $this->getRequestUrl($request);
    }

    public function sanitizeUrlForTest(string $url): string
    {
        return $this->sanitizeUrl($url);
    }

    /**
     * @param array<array-key, mixed> $headers
     * @return array<array-key, mixed>
     */
    public function sanitizeHeadersForTest(array $headers): array
    {
        return $this->sanitizeHeaders($headers);
    }
}
