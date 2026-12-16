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

    /**
     * @param Response|null $response
     */
    public function endRequestTimerForTest(Request $request, $response = null): void
    {
        $this->endRequestTimer($request, $response);
    }
}
