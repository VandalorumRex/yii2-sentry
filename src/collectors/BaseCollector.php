<?php

namespace pekopt\yii2sentry\collectors;

use pekopt\yii2sentry\SentryComponent;
use Sentry\Breadcrumb;
use Sentry\State\Scope;
use yii\base\Component;

abstract class BaseCollector extends Component implements CollectorInterface
{
    public string $logCategory = 'SentryCollector';
    protected SentryComponent $sentryComponent;

    public function attach(SentryComponent $sentryComponent): bool
    {
        $this->sentryComponent = $sentryComponent;

        return true;
    }

    public function setTags(Scope $scope): void
    {
    }

    /**
     * @param array<string, mixed> $data
     */
    protected function addBreadcrumb(
        ?string $message,
        array $data = [],
        ?string $level = Breadcrumb::LEVEL_INFO,
        ?string $category = 'default'
    ): bool {
        return $this->sentryComponent->addBreadcrumb($message, $data, $level, $category, $this->logCategory);
    }
}
