<?php

declare(strict_types=1);

namespace pekopt\yii2sentry\tests;

use pekopt\yii2sentry\collectors\LogCollector\LogTarget;
use Sentry\Severity;

final class TestableLogTarget extends LogTarget
{
    /**
     * @param array<string, mixed> $options
     */
    public function captureMessageForTest(string $message, ?Severity $level = null, array $options = []): void
    {
        $this->captureMessage($message, $level, $options);
    }
}
