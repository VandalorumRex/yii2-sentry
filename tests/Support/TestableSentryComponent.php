<?php

declare(strict_types=1);

namespace pekopt\yii2sentry\tests;

use pekopt\yii2sentry\SentryComponent;

final class TestableSentryComponent extends SentryComponent
{
    /**
     * @return array<string, mixed>
     */
    public function prepareCollectorsConfigForTest(): array
    {
        return $this->prepareCollectorsConfig();
    }

    public function checkShouldSampleForTest(): bool
    {
        return $this->checkShouldSample();
    }
}
