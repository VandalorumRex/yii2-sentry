<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/vendor/autoload.php';

if (!class_exists('Yii', false)) {
    require_once dirname(__DIR__) . '/vendor/yiisoft/yii2/Yii.php';
}

require_once __DIR__ . '/Support/RecordingSentryComponent.php';
require_once __DIR__ . '/Support/RecordingTransport.php';
require_once __DIR__ . '/Support/TestableBaseCollector.php';
require_once __DIR__ . '/Support/TestableConsoleCollector.php';
require_once __DIR__ . '/Support/TestableSentryComponent.php';
require_once __DIR__ . '/Support/TestableDbCollector.php';
require_once __DIR__ . '/Support/TestableHttpClientCollector.php';
require_once __DIR__ . '/Support/TestableLogTarget.php';
require_once __DIR__ . '/Support/TestableRequestCollector.php';
