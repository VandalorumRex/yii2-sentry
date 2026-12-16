<?php

declare(strict_types=1);

namespace pekopt\yii2sentry\tests;

use pekopt\yii2sentry\collectors\HttpClientCollector;
use PHPUnit\Framework\TestCase;
use Sentry\Breadcrumb;
use yii\base\Event;
use yii\httpclient\Client;
use yii\httpclient\Request;
use yii\httpclient\RequestEvent;
use yii\httpclient\Response;

/**
 * @covers \pekopt\yii2sentry\collectors\HttpClientCollector
 */
final class HttpClientCollectorTest extends TestCase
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

    public function testResponseWithoutStatusLineIsTreatedAsFailedRequest(): void
    {
        // CurlTransport::batchSend() builds a Response with no headers for a request that failed
        // (refused connection, DNS error, timeout) and still fires afterSend.
        $collector = $this->createCollector();
        $request = $this->createRequest('https://example.com/down', 'GET');

        $collector->startRequestTimerForTest($request);
        $collector->endRequestTimerForTest($request, new Response());

        self::assertCount(1, $this->sentry->finishedSpans);
        self::assertSame(0, $this->sentry->finishedSpans[0]['data']['status_code']);
        self::assertSame('unknown_error', (string) $this->sentry->finishedSpans[0]['status']);
        self::assertSame('HTTP GET https://example.com/down (ERROR)', $this->sentry->breadcrumbs[0]['message']);
    }

    public function testAttachTracksEventsUsingRequestEventPayload(): void
    {
        $collector = $this->createCollector();
        self::assertTrue($collector->attach($this->sentry));

        $request = $this->createRequest('https://example.com/events', 'GET');

        Event::trigger(
            Request::class,
            Request::EVENT_BEFORE_SEND,
            new RequestEvent(['request' => $request])
        );

        self::assertCount(1, $this->sentry->startedSpans);

        Event::trigger(
            Request::class,
            Request::EVENT_AFTER_SEND,
            new RequestEvent(['request' => $request, 'response' => $this->createResponse(201)])
        );

        self::assertCount(1, $this->sentry->finishedSpans);
        self::assertEquals(201, $this->sentry->finishedSpans[0]['data']['status_code']);
        self::assertSame('ok', (string) $this->sentry->finishedSpans[0]['status']);
        self::assertSame(Breadcrumb::LEVEL_INFO, $this->sentry->breadcrumbs[0]['level']);
    }

    public function testStartRequestTimerCollectsSanitizedHeadersFromHeaderCollection(): void
    {
        $collector = $this->createCollector();
        $request = $this->createRequest('https://example.com/api', 'GET');
        $request->getHeaders()->set('Authorization', 'Bearer token');
        $request->getHeaders()->set('Accept', 'application/json');

        $collector->startRequestTimerForTest($request);

        $headers = $this->sentry->startedSpans[0]['data']['headers'];
        self::assertIsArray($headers);

        self::assertSame('[HIDDEN]', $headers['authorization']);
        self::assertSame(['application/json'], $headers['accept']);
    }

    public function testGetRequestUrlReturnsAbsoluteUrlAsIs(): void
    {
        $request = $this->createRequest('https://example.com/path?x=1', 'GET');

        self::assertSame(
            'https://example.com/path?x=1',
            $this->createCollector()->getRequestUrlForTest($request)
        );
    }

    public function testGetRequestUrlBuildsUrlFromClientBaseUrl(): void
    {
        $client = new Client(['baseUrl' => 'https://api.example.com/v1']);
        $request = $client->createRequest();
        $request->setUrl('users');

        self::assertSame(
            'https://api.example.com/v1/users',
            $this->createCollector()->getRequestUrlForTest($request)
        );
    }

    public function testGetRequestUrlFallsBackWhenUrlIsMissing(): void
    {
        self::assertSame(
            '[unable to determine URL]',
            $this->createCollector()->getRequestUrlForTest(new Request())
        );
    }

    public function testTelegramBotTokenFromBaseUrlIsHiddenInSpanAndBreadcrumb(): void
    {
        $client = new Client(['baseUrl' => 'https://api.telegram.org/bot123456:AAE-secret_token']);
        $request = $client->createRequest()->setMethod('POST')->setUrl('sendMessage');
        $collector = $this->createCollector();

        $collector->startRequestTimerForTest($request);
        $collector->endRequestTimerForTest($request, $this->createResponse(200));

        $span = $this->sentry->startedSpans[0];
        self::assertSame('POST https://api.telegram.org/bot[HIDDEN]/sendMessage', $span['name']);
        self::assertSame('https://api.telegram.org/bot[HIDDEN]/sendMessage', $span['data']['url']);
        self::assertSame(
            'HTTP POST https://api.telegram.org/bot[HIDDEN]/sendMessage (200)',
            $this->sentry->breadcrumbs[0]['message']
        );
    }

    public function testSanitizeUrlHidesQueryValuesByDefault(): void
    {
        self::assertSame(
            'https://api.example.com/v1/users?api_key=[HIDDEN]&page=[HIDDEN]',
            $this->createCollector()->sanitizeUrlForTest('https://api.example.com/v1/users?api_key=KEY123&page=2')
        );
    }

    public function testSanitizeUrlRemovesUserInfoByDefault(): void
    {
        self::assertSame(
            'https://example.com/private',
            $this->createCollector()->sanitizeUrlForTest('https://user:secret@example.com/private')
        );
    }

    public function testSanitizeUrlAppliesMaskPatterns(): void
    {
        $collector = $this->createCollector();
        $collector->urlMaskPatterns = [
            '|/bot([^/]+)/|' => '/bot[HIDDEN]/',
        ];

        self::assertSame(
            'https://api.telegram.org/bot[HIDDEN]/send',
            $collector->sanitizeUrlForTest('https://api.telegram.org/bot123456:ABC/send')
        );
    }

    public function testSanitizeHeadersHidesSensitiveValues(): void
    {
        $headers = $this->createCollector()->sanitizeHeadersForTest([
            'authorization' => ['Bearer token'],
            'cookie' => ['session=1'],
            'x-csrf-token' => ['token'],
            'api-key' => ['key'],
            'accept' => ['application/json'],
        ]);

        self::assertSame('[HIDDEN]', $headers['authorization']);
        self::assertSame('[HIDDEN]', $headers['cookie']);
        self::assertSame('[HIDDEN]', $headers['x-csrf-token']);
        self::assertSame('[HIDDEN]', $headers['api-key']);
        self::assertSame(['application/json'], $headers['accept']);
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
