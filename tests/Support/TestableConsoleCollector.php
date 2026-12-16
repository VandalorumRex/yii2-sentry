<?php

declare(strict_types=1);

namespace pekopt\yii2sentry\tests;

use pekopt\yii2sentry\collectors\ConsoleCollector;
use pekopt\yii2sentry\SentryComponent;
use Sentry\Tracing\Transaction;
use yii\base\ActionEvent;

final class TestableConsoleCollector extends ConsoleCollector
{
    public function setSentryComponentForTest(SentryComponent $sentryComponent): void
    {
        $this->sentryComponent = $sentryComponent;
    }

    public function setTransactionForTest(?Transaction $transaction): void
    {
        $this->setPrivateProperty('transaction', $transaction);
    }

    /**
     * @param array<string, mixed> $commandData
     */
    public function setCommandDataForTest(array $commandData): void
    {
        $this->setPrivateProperty('commandData', $commandData);
    }

    public function setCommandStartTimeForTest(float $time): void
    {
        $this->setPrivateProperty('commandStartTime', $time);
    }

    /**
     * @return array<string, mixed>
     */
    public function getCommandDataForTest(): array
    {
        /** @var array<string, mixed> $value */
        $value = $this->getPrivateProperty('commandData');

        return $value;
    }

    public function getTransactionForTest(): ?Transaction
    {
        /** @var Transaction|null $value */
        $value = $this->getPrivateProperty('transaction');

        return $value;
    }

    /**
     * @param array<mixed, mixed> $params
     * @return array<string, mixed>
     */
    public function sanitizeParamsForTest(array $params): array
    {
        return $this->sanitizeParams($this->normalizeParamsForTest($params));
    }

    /**
     * @param array<mixed, mixed> $params
     * @return array<string, mixed>
     */
    private function normalizeParamsForTest(array $params): array
    {
        $normalized = [];
        foreach ($params as $key => $value) {
            $normalized[(string) $key] = $value;
        }

        return $normalized;
    }

    public function formatBytesForTest(int $bytes, int $precision = 2): string
    {
        return $this->formatBytes($bytes, $precision);
    }

    public function updateTransactionWithCommandInfoForTest(ActionEvent $event): void
    {
        $this->updateTransactionWithCommandInfo($event);
    }

    public function finishCommandTrackingForTest(): void
    {
        $this->finishCommandTracking();
    }

    /**
     * @param mixed $value
     */
    private function setPrivateProperty(string $name, $value): void
    {
        $property = new \ReflectionProperty(ConsoleCollector::class, $name);
        if (PHP_VERSION_ID < 80100) {
            $property->setAccessible(true);
        }
        $property->setValue($this, $value);
    }

    /**
     * @return mixed
     */
    private function getPrivateProperty(string $name)
    {
        $property = new \ReflectionProperty(ConsoleCollector::class, $name);
        if (PHP_VERSION_ID < 80100) {
            $property->setAccessible(true);
        }

        return $property->getValue($this);
    }
}

