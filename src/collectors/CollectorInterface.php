<?php

namespace pekopt\yii2sentry\collectors;

use pekopt\yii2sentry\SentryComponent;
use Sentry\State\Scope;

interface CollectorInterface
{
    public function attach(SentryComponent $sentryComponent): bool;

    public function setTags(Scope $scope): void;
}
