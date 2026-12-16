<?php

declare(strict_types=1);

namespace pekopt\yii2sentry\tests;

use pekopt\yii2sentry\collectors\DbCollector\DbCollector;
use pekopt\yii2sentry\SentryComponent;

final class TestableDbCollector extends DbCollector
{
    public function setSentryComponentForTest(SentryComponent $sentryComponent): void
    {
        $this->sentryComponent = $sentryComponent;
    }

    public function attachTransactionEventsForTest(): void
    {
        $this->attachTransactionEvents();
    }

    public function getQueryTypeForTest(string $sql): string
    {
        return $this->getQueryType($sql);
    }

    public function getQueryTypeFromCategoryForTest(string $category): string
    {
        return $this->getQueryTypeFromCategory($category);
    }
}
