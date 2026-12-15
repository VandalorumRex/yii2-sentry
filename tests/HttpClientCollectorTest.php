<?php

declare(strict_types=1);

namespace pekopt\yii2sentry\tests;

require_once __DIR__ . '/Support/RecordingSentryComponent.php';

use pekopt\yii2sentry\collectors\HttpClientCollector;
use pekopt\yii2sentry\SentryComponent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Sentry\Breadcrumb;
use yii\httpclient\Request;
use yii\httpclient\Response;

#[CoversClass(HttpClientCollector::class)]
final class HttpClientCollectorTest extends TestCase
{
    private RecordingSentryComponent $sentry;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sentry = new RecordingSentryComponent();
    }

    public function testRequestTimerStartsAndFinishesSpanForTheSameRequestObject(): void
    {
        $collector = $this->createCollector();
        $request = $this->createRequest('https://example.com/api', 'POST');

        $collector->startRequestTimerForTest($request);

        self::assertCount(1, $this->sentry->startedSpans);
        $started = $this->sentry->startedSpans[0];
        self::assertSame('POST https://example.com/api', $started['name']);
        self::assertSame('http.client', $started['op']);
        self::assertSame('https://example.com/api', $started['data']['url']);
        self::assertSame('POST', $started['data']['method']);

        $collector->endRequestTimerForTest($request, $this->createResponse(200));

        self::assertCount(1, $this->sentry->finishedSpans);
        $finished = $this->sentry->finishedSpans[0];
        self::assertSame($started['span'], $finished['span']);
        self::assertEquals(200, $finished['data']['status_code']);
        self::assertNull($finished['data']['error']);
        self::assertSame('ok', (string) $finished['status']);
        self::assertArrayHasKey('duration_ms', $finished['data']);

        self::assertCount(1, $this->sentry->breadcrumbs);
        self::assertSame('HTTP POST https://example.com/api (200)', $this->sentry->breadcrumbs[0]['message']);
        self::assertSame(Breadcrumb::LEVEL_INFO, $this->sentry->breadcrumbs[0]['level']);
        self::assertSame('http.client', $this->sentry->breadcrumbs[0]['category']);
    }

    public function testRequestTimerCleansUpStateSoRepeatedEndDoesNothing(): void
    {
        $collector = $this->createCollector();
        $request = $this->createRequest('https://example.com/api', 'GET');

        $collector->startRequestTimerForTest($request);
        $collector->endRequestTimerForTest($request, $this->createResponse(200));

        self::assertCount(1, $this->sentry->finishedSpans);
        self::assertCount(1, $this->sentry->breadcrumbs);

        $collector->endRequestTimerForTest($request, $this->createResponse(200));

        self::assertCount(1, $this->sentry->finishedSpans);
        self::assertCount(1, $this->sentry->breadcrumbs);
    }

    public function testConcurrentRequestsAreTrackedSeparatelyByObjectId(): void
    {
        $collector = $this->createCollector();
        $requestA = $this->createRequest('https://example.com/a', 'GET');
        $requestB = $this->createRequest('https://example.com/b', 'POST');

        $collector->startRequestTimerForTest($requestA);
        $collector->startRequestTimerForTest($requestB);

        self::assertCount(2, $this->sentry->startedSpans);

        $collector->endRequestTimerForTest($requestA, $this->createResponse(200));

        self::assertCount(1, $this->sentry->finishedSpans);
        self::assertSame($this->sentry->startedSpans[0]['span'], $this->sentry->finishedSpans[0]['span']);
        self::assertSame('HTTP GET https://example.com/a (200)', $this->sentry->breadcrumbs[0]['message']);

        $collector->endRequestTimerForTest($requestB, $this->createResponse(500));

        self::assertCount(2, $this->sentry->finishedSpans);
        self::assertSame($this->sentry->startedSpans[1]['span'], $this->sentry->finishedSpans[1]['span']);
        self::assertEquals(500, $this->sentry->finishedSpans[1]['data']['status_code']);
        self::assertSame('internal_error', (string) $this->sentry->finishedSpans[1]['status']);
        self::assertSame('HTTP POST https://example.com/b (500)', $this->sentry->breadcrumbs[1]['message']);
        self::assertSame(Breadcrumb::LEVEL_ERROR, $this->sentry->breadcrumbs[1]['level']);
    }

    public function testRequestWithoutResponseFinishesSpanWithUnknownError(): void
    {
        $collector = $this->createCollector();
        $request = $this->createRequest('https://example.com/timeout', 'GET');

        $collector->startRequestTimerForTest($request);
        $collector->endRequestTimerForTest($request, null);

        self::assertCount(1, $this->sentry->finishedSpans);
        $finished = $this->sentry->finishedSpans[0];
        self::assertSame(0, $finished['data']['status_code']);
        self::assertSame('Response error or timeout', $finished['data']['error']);
        self::assertSame('unknown_error', (string) $finished['status']);
        self::assertSame('HTTP GET https://example.com/timeout (ERROR)', $this->sentry->breadcrumbs[0]['message']);
        self::assertSame(Breadcrumb::LEVEL_ERROR, $this->sentry->breadcrumbs[0]['level']);
    }

    private function createCollector(): TestableHttpClientCollector
    {
        $collector = new TestableHttpClientCollector();
        $collector->setSentryComponentForTest($this->sentry);

        return $collector;
    }

    private function createRequest(string $url, string $method): Request
    {
        $request = new Request();
        $request->setUrl($url);
        $request->setMethod($method);

        return $request;
    }

    private function createResponse(int $statusCode): Response
    {
        $response = new Response();
        $response->setHeaders([sprintf('HTTP/1.1 %d OK', $statusCode)]);

        return $response;
    }
}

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

    public function endRequestTimerForTest(Request $request, $response = null): void
    {
        $this->endRequestTimer($request, $response);
    }
}
