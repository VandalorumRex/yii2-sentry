<?php

declare(strict_types=1);

namespace pekopt\yii2sentry\tests;

use PHPUnit\Framework\TestCase;
use Sentry\Breadcrumb;
use yii\base\Action;
use yii\base\ActionEvent;
use yii\base\Event;
use yii\base\Module;
use yii\web\Controller;
use yii\web\Response;

/**
 * @covers \pekopt\yii2sentry\collectors\RequestCollector
 */
final class RequestCollectorTest extends TestCase
{
    private RecordingSentryComponent $sentry;

    private TestableRequestCollector $collector;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sentry = new RecordingSentryComponent();
        $this->collector = new TestableRequestCollector();
        $this->collector->setSentryComponentForTest($this->sentry);
    }

    public function testSanitizeHeadersHidesSensitiveValues(): void
    {
        $headers = $this->collector->sanitizeHeadersForTest([
            'Authorization' => 'Bearer token',
            'X-Api-Key' => 'key',
            'Cookie' => 'session=1',
            'X-Password-Hint' => 'secret',
            'Accept' => 'application/json',
        ]);

        self::assertSame([
            'Authorization' => '[HIDDEN]',
            'X-Api-Key' => '[HIDDEN]',
            'Cookie' => '[HIDDEN]',
            'X-Password-Hint' => '[HIDDEN]',
            'Accept' => 'application/json',
        ], $headers);
    }

    public function testSanitizeDataHidesSensitiveValuesRecursively(): void
    {
        $data = $this->collector->sanitizeDataForTest([
            'username' => 'john',
            'password' => 'secret',
            'profile' => [
                'name' => 'John',
                'token' => 'abc',
            ],
            'credit_card' => '1234',
            'page' => 2,
        ]);

        self::assertSame([
            'username' => 'john',
            'password' => '[HIDDEN]',
            'profile' => [
                'name' => 'John',
                'token' => '[HIDDEN]',
            ],
            'credit_card' => '[HIDDEN]',
            'page' => 2,
        ], $data);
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

    public function testCollectActionDataAddsRouteBreadcrumb(): void
    {
        $controller = new class ('site', new Module('app')) extends Controller {
            public function init(): void
            {
            }
        };
        $action = new Action('index', $controller);
        $event = new ActionEvent($action, ['sender' => $controller]);

        $this->collector->collectActionDataForTest($event);

        self::assertCount(1, $this->sentry->breadcrumbs);
        $breadcrumb = $this->sentry->breadcrumbs[0];

        self::assertSame('Route: site/index', $breadcrumb['message']);
        self::assertSame(get_class($controller), $breadcrumb['data']['controller']);
        self::assertSame('index', $breadcrumb['data']['action']);
        self::assertSame(Breadcrumb::LEVEL_INFO, $breadcrumb['level']);
        self::assertSame('http.route', $breadcrumb['category']);
    }

    public function testCollectActionDataIgnoresInvalidSender(): void
    {
        $controller = new class ('site', new Module('app')) extends Controller {
            public function init(): void
            {
            }
        };
        $action = new Action('index', $controller);
        $event = new ActionEvent($action, ['sender' => new \stdClass()]);

        $this->collector->collectActionDataForTest($event);

        self::assertCount(0, $this->sentry->breadcrumbs);
    }

    public function testCollectResponseDataAddsBreadcrumbForSuccessfulResponse(): void
    {
        $response = new Response(['charset' => 'UTF-8']);
        $response->setStatusCode(200);

        $this->collector->collectResponseDataForTest(new Event(['sender' => $response]));

        self::assertCount(1, $this->sentry->breadcrumbs);
        $breadcrumb = $this->sentry->breadcrumbs[0];

        self::assertSame('Response: 200', $breadcrumb['message']);
        self::assertSame(200, $breadcrumb['data']['status_code']);
        self::assertSame(Breadcrumb::LEVEL_INFO, $breadcrumb['level']);
        self::assertSame('http.response', $breadcrumb['category']);
    }

    public function testCollectResponseDataUsesErrorLevelForClientError(): void
    {
        $response = new Response(['charset' => 'UTF-8']);
        $response->setStatusCode(404);

        $this->collector->collectResponseDataForTest(new Event(['sender' => $response]));

        self::assertCount(1, $this->sentry->breadcrumbs);
        self::assertSame(Breadcrumb::LEVEL_ERROR, $this->sentry->breadcrumbs[0]['level']);
    }

    public function testCollectResponseDataIgnoresInvalidSender(): void
    {
        $this->collector->collectResponseDataForTest(new Event(['sender' => new \stdClass()]));

        self::assertCount(0, $this->sentry->breadcrumbs);
    }
}
