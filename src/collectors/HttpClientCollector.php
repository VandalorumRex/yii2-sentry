<?php

namespace pekopt\yii2sentry\collectors;

use pekopt\yii2sentry\SentryComponent;
use Sentry\Breadcrumb;
use Sentry\Tracing\Span;
use Sentry\Tracing\SpanStatus;
use Yii;
use yii\base\Event;
use yii\httpclient\Request;
use yii\httpclient\RequestEvent;
use yii\httpclient\Response;

/**
 * HttpClientCollector collects HTTP client request information and sends it to Sentry
 */
class HttpClientCollector extends BaseCollector
{
    /**
     * @var array<int, float> Array to store request start times
     */
    private array $requestTimes = [];

    /**
     * @var array<int, Span> Stores spans for each request by its identifier
     */
    private array $requestSpans = [];

    /**
     * @var array<int, string> Stores sanitized URLs for each request
     */
    private array $sanitizedUrls = [];

    /**
     * @var array<string, string> URL patterns that should be sanitized (regex patterns)
     * For example: [
     *   '|https://api\.telegram\.org/bot([^/]+)/|' => 'https://api.telegram.org/bot[HIDDEN]/'
     * ]
     */
    public array $urlMaskPatterns = [];

    /**
     * Attaches event handlers to collect HTTP client request information
     */
    public function attach(SentryComponent $sentryComponent): bool
    {
        parent::attach($sentryComponent);

        // Check yii2-httpclient if it's available
        if (class_exists('yii\httpclient\Client')) {
            Event::on(Request::class, Request::EVENT_BEFORE_SEND, function (RequestEvent $event): void {
                $this->startRequestTimer($event->request);
            });

            // For successful responses
            Event::on(Request::class, Request::EVENT_AFTER_SEND, function (RequestEvent $event): void {
                $this->endRequestTimer($event->request, $event->response);
            });
        }

        return true;
    }

    /**
     * Starts timing a HTTP request
     *
     * @param Request $request The HTTP request
     */
    protected function startRequestTimer(Request $request): void
    {
        $hash = spl_object_id($request);
        $this->requestTimes[$hash] = microtime(true);

        $url = $this->getRequestUrl($request);
        $sanitizedUrl = $this->sanitizeUrl($url);
        $method = $request->getMethod();

        // Store the sanitized URL for later use
        $this->sanitizedUrls[$hash] = $sanitizedUrl;

        $span = $this->sentryComponent->startSpan(
            $method . ' ' . $sanitizedUrl,
            'http.client',
            [
                'url' => $sanitizedUrl,
                'method' => $method,
                'headers' => $this->sanitizeHeaders($request->getHeaders()->toArray()),
            ]
        );

        if (!$span) {
            Yii::error('Failed to start span', $this->logCategory);
            return;
        }

        // Store span in our array for later retrieval
        $this->requestSpans[$hash] = $span;
    }


    /**
     * Stops timing a HTTP request and adds the information to Sentry
     *
     * @param Request $request The HTTP request
     * @param Response|null $response The HTTP response (may be null on error)
     */
    protected function endRequestTimer(Request $request, ?Response $response = null): void
    {
        $hash = spl_object_id($request);

        if (!isset($this->requestTimes[$hash])) {
            return;
        }

        $time = microtime(true) - $this->requestTimes[$hash];

        // Get the sanitized URL we stored earlier, or sanitize it if not found
        $sanitizedUrl = isset($this->sanitizedUrls[$hash])
            ? $this->sanitizedUrls[$hash]
            : $this->sanitizeUrl($this->getRequestUrl($request));

        $method = $request->getMethod();

        // A request that failed inside batchSend() still fires afterSend, with a Response that has no
        // status line. Treat it like no response at all instead of letting getStatusCode() throw.
        if ($response !== null && !$response->getHeaders()->has('http-code')) {
            $response = null;
        }

        // Get status code if response is available
        $statusCode = $response !== null ? $response->getStatusCode() : 0;

        // Get the span from our array
        $span = $this->requestSpans[$hash] ?? null;

        if ($span) {
            $spanStatus = null;

            if ($response === null) {
                $spanStatus = SpanStatus::unknownError();
            } elseif ($statusCode >= 500) {
                $spanStatus = SpanStatus::internalError();
            } elseif ($statusCode >= 400) {
                $spanStatus = SpanStatus::invalidArgument();
            } else {
                $spanStatus = SpanStatus::ok();
            }

            $this->sentryComponent->finishSpan(
                $span,
                [
                    'status_code' => $statusCode,
                    'duration_ms' => round($time * 1000, 2),
                    'error' => $response === null ? 'Response error or timeout' : null
                ],
                $spanStatus
            );
        }

        $data = [
            'url' => $sanitizedUrl,
            'method' => $method,
            'status_code' => $statusCode,
            'time' => round($time * 1000, 2) . 'ms', // Convert to milliseconds
            'error' => $response === null
        ];

        // Determine importance level: error if no response or code >= 400
        $level = ($response === null || $statusCode >= 400) ?
            Breadcrumb::LEVEL_ERROR : Breadcrumb::LEVEL_INFO;

        // Format message
        $statusText = $response === null ? 'ERROR' : $statusCode;

        $this->addBreadcrumb(
            "HTTP {$method} {$sanitizedUrl} ({$statusText})",
            $data,
            $level,
            'http.client'
        );

        // Clean up
        unset($this->requestTimes[$hash]);
        unset($this->requestSpans[$hash]);
        unset($this->sanitizedUrls[$hash]);
    }

    /**
     * Gets the full URL from a request
     *
     * @param Request $request The HTTP request
     * @return string
     */
    protected function getRequestUrl(Request $request): string
    {
        try {
            return $request->getFullUrl();
        } catch (\Exception $e) {
            // If an error occurs when getting the URL, return a safe value
            return '[unable to determine URL]';
        }
    }

    /**
     * Sanitizes a URL by applying mask patterns
     *
     * @param string $url The URL to sanitize
     * @return string The sanitized URL
     */
    protected function sanitizeUrl(string $url): string
    {
        $url = $this->hideUrlCredentials($url);

        foreach ($this->urlMaskPatterns as $pattern => $replacement) {
            $sanitized = preg_replace($pattern, $replacement, $url);

            if ($sanitized !== null) {
                $url = $sanitized;
            }
        }

        return $url;
    }

    /**
     * Hides credentials that commonly sit in URLs before they reach Sentry:
     * user:password@, query-string values (names are kept) and Telegram bot tokens
     * (https://api.telegram.org/bot<id>:<token>/...), which usually come from a client's baseUrl.
     */
    protected function hideUrlCredentials(string $url): string
    {
        $url = (string) preg_replace('#^([a-z][a-z0-9+.-]*://)[^/?\#@]*@#i', '$1', $url);

        $url = (string) preg_replace_callback(
            '#\?([^\#]*)#',
            /** @param array<array-key, string> $match */
            static function (array $match): string {
                $pairs = [];
                foreach (explode('&', $match[1]) as $pair) {
                    $name = explode('=', $pair, 2)[0];
                    $pairs[] = $name === '' ? $pair : $name . '=[HIDDEN]';
                }

                return '?' . implode('&', $pairs);
            },
            $url,
            1
        );

        return (string) preg_replace('#/bot\d+:[A-Za-z0-9_-]+#', '/bot[HIDDEN]', $url);
    }

    /**
     * Sanitizes HTTP headers to remove sensitive information
     *
     * @param array<array-key, mixed> $headers The HTTP headers
     * @return array<array-key, mixed>
     */
    protected function sanitizeHeaders(array $headers): array
    {
        $sensitiveHeaders = [
            'authorization',
            'cookie',
            'set-cookie',
            'x-csrf-token',
            'api-key',
            'apikey',
            'api_key',
            'token',
            'password',
            'secret',
        ];

        $sanitized = [];

        foreach ($headers as $name => $value) {
            $lowerName = strtolower((string) $name);

            if (
                in_array($lowerName, $sensitiveHeaders) ||
                strpos($lowerName, 'secret') !== false ||
                strpos($lowerName, 'password') !== false ||
                strpos($lowerName, 'token') !== false ||
                strpos($lowerName, 'auth') !== false
            ) {
                $sanitized[$name] = '[HIDDEN]';
            } else {
                $sanitized[$name] = $value;
            }
        }

        return $sanitized;
    }
}
