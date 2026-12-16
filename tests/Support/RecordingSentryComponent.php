<?php

declare(strict_types=1);

namespace pekopt\yii2sentry\tests;

use pekopt\yii2sentry\SentryComponent;
use Sentry\Breadcrumb;
use Sentry\Tracing\Span;
use Sentry\Tracing\SpanStatus;

final class RecordingSentryComponent extends SentryComponent
{
    /** @var array<int, array{name: string, op: mixed, data: array<string, mixed>, span: Span}> */
    public array $startedSpans = [];

    /** @var array<int, array{span: Span, data: array<string, mixed>, status: ?SpanStatus}> */
    public array $finishedSpans = [];

    /**
     * @var array<int, array{
     *     message: mixed,
     *     data: array<string, mixed>,
     *     level: mixed,
     *     category: mixed,
     *     logCategory: mixed
     * }>
     */
    public array $breadcrumbs = [];

    /**
     * @param string $name
     * @param mixed $op
     * @param array<string, mixed> $data
     */
    public function startSpan($name, $op = 'custom', array $data = []): Span
    {
        $span = new Span();

        $this->startedSpans[] = [
            'name' => $name,
            'op' => $op,
            'data' => $data,
            'span' => $span,
        ];

        return $span;
    }

    /**
     * @param array<string, mixed> $finalData
     */
    public function finishSpan(Span $span, array $finalData = [], ?SpanStatus $status = null): void
    {
        $this->finishedSpans[] = [
            'span' => $span,
            'data' => $finalData,
            'status' => $status,
        ];
    }

    /**
     * @param mixed $message
     * @param array<string, mixed> $data
     * @param mixed $level
     * @param mixed $category
     * @param mixed $logCategory
     */
    public function addBreadcrumb(
        $message,
        array $data = [],
        $level = Breadcrumb::LEVEL_INFO,
        $category = 'default',
        $logCategory = 'sentry'
    ): bool {
        $this->breadcrumbs[] = [
            'message' => $message,
            'data' => $data,
            'level' => $level,
            'category' => $category,
            'logCategory' => $logCategory,
        ];

        return true;
    }
}
