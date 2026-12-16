<?php

namespace pekopt\yii2sentry\collectors\LogCollector;

use pekopt\yii2sentry\collectors\BaseCollector;
use pekopt\yii2sentry\SentryComponent;
use Yii;
use yii\log\Target;

class LogCollector extends BaseCollector
{
    /**
     * @var array{class?: class-string<Target>, __class?: class-string<Target>, ...}
     */
    public array $targetOptions = [];

    public function attach(SentryComponent $sentryComponent): bool
    {
        parent::attach($sentryComponent);

        $app = Yii::$app;

        if ($app === null) {
            return false;
        }

        $app->getLog()->targets[] = Yii::createObject(
            $this->targetOptions
        );

        return true;
    }
}
