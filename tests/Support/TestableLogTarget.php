<?php

declare(strict_types=1);

namespace pekopt\yii2sentry\tests;

use pekopt\yii2sentry\collectors\LogCollector\LogTarget;
use Sentry\Severity;

final class TestableLogTarget extends LogTarget
{
    /**
     * @param array{
     *     logger?: string,
     *     timestamp?: float,
     *     extra?: array<string, mixed>,
     *     tags?: array<string, string>
     * } $options
     */
    public function captureMessageForTest(string $message, ?Severity $level = null, array $options = []): void
    {
        $this->captureMessage($message, $level, $options);
    }

    /**
     * @param array{
     *     0: mixed,
     *     1: int,
     *     2: string,
     *     3: float,
     *     4: array<int, array<string, mixed>>
     * } $message
     */
    public function exportMessageForTest($message): void
    {
        $this->exportMessage($message);
    }

    /**
     * @param mixed $message
     */
    public function isMessageExcludedForTest($message): bool
    {
        return $this->isLogMessageExcluded($message);
    }

    public function getLevelNameForTest(int $level): Severity
    {
        return $this->getLevelName($level);
    }

    /**
     * @param array<int, array<string, mixed>> $traces
     * @return array<int, array<string, mixed>>
     */
    public function formatTracesForTest(array $traces): array
    {
        return $this->formatTraces($traces);
    }

    /**
     * @param string[] $except
     */
    public function setExceptForTest(array $except): void
    {
        $this->except = $except;
    }

    /**
     * @param array<string, bool> $exceptMessages
     */
    public function setExceptMessagesForTest(array $exceptMessages): void
    {
        $this->exceptMessages = $exceptMessages;
    }
}
