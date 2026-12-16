<?php

declare(strict_types=1);

namespace pekopt\yii2sentry\tests;

use pekopt\yii2sentry\collectors\BaseCollector;
use pekopt\yii2sentry\SentryComponent;
use Sentry\Breadcrumb;

final class TestableBaseCollector extends BaseCollector
{
    public function attachForTest(SentryComponent $sentryComponent): bool
    {
        return $this->attach($sentryComponent);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function addBreadcrumbForTest(
        string $message,
        array $data = [],
        string $level = Breadcrumb::LEVEL_INFO,
        string $category = 'default'
    ): bool {
        return $this->addBreadcrumb($message, $data, $level, $category);
    }
}
