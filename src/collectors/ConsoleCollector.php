<?php

namespace pekopt\yii2sentry\collectors;

use pekopt\yii2sentry\SentryComponent;
use Sentry\Breadcrumb;
use Sentry\SentrySdk;
use Sentry\State\Scope;
use Sentry\Tracing\SpanStatus;
use Sentry\Tracing\Transaction;
use Sentry\Tracing\TransactionContext;
use Yii;
use yii\base\ActionEvent;
use yii\base\Event;
use yii\console\Application;
use yii\console\Controller;

/**
 * ConsoleCollector collects console command information and sends it to Sentry
 * Creates and manages transactions for console commands
 */
class ConsoleCollector extends BaseCollector
{
    /**
     * @var float Timestamp when the command started
     */
    private $commandStartTime;

    /**
     * @var array<string, mixed> Command data to be sent to Sentry
     */
    private $commandData = [];

    /**
     * @var \Sentry\Tracing\Transaction|null Transaction for this command
     */
    private $transaction;

    /**
     * Attaches event handlers to collect console command information
     */
    public function attach(SentryComponent $sentryComponent): bool
    {
        parent::attach($sentryComponent);

        if (!Yii::$app instanceof Application) {
            Yii::info('ConsoleCollector only works with Console Application', $this->logCategory);
            return false;
        }

        $this->commandStartTime = defined('YII_BEGIN_TIME') ? YII_BEGIN_TIME : microtime(true);

        // Create transaction IMMEDIATELY (before any DB queries during bootstrap)
        $this->transaction = $this->startGenericTransaction();

        // Update transaction with specific command details when available
        Event::on(Controller::class, Controller::EVENT_BEFORE_ACTION, function (ActionEvent $event) {
            $this->updateTransactionWithCommandInfo($event);
        });

        Event::on(Application::class, Application::EVENT_AFTER_REQUEST, function () {
            $this->finishCommandTracking();
        });

        return true;
    }

    public function setTags(Scope $scope): void
    {
        $scope->setTag('type', 'console');

        if ($this->commandData) {
            if (isset($this->commandData['command']) && is_string($this->commandData['command'])) {
                $scope->setTag('console.command', $this->commandData['command']);
            }
            if (isset($this->commandData['action']) && is_string($this->commandData['action'])) {
                $scope->setTag('console.action', $this->commandData['action']);
            }
        }
    }

    /**
     * Starts a generic transaction immediately (before command details are known)
     * This ensures early database queries during bootstrap can attach to a parent span
     *
     * @return \Sentry\Tracing\Transaction|null
     */
    protected function startGenericTransaction(): ?Transaction
    {
        try {
            $context = new TransactionContext();
            $context->setName('console.command');
            $context->setOp('console.command');

            if (defined('YII_BEGIN_TIME')) {
                $context->setStartTimestamp(YII_BEGIN_TIME);
            }

            $transaction = SentrySdk::getCurrentHub()->startTransaction($context);

            // Make transaction active immediately so early DB queries can attach
            SentrySdk::getCurrentHub()->configureScope(function (Scope $scope) use ($transaction) {
                $scope->setSpan($transaction);
            });

            Yii::info('Started generic console transaction (will update with command details)', $this->logCategory);

            return $transaction;
        } catch (\Throwable $e) {
            Yii::error('Error starting Sentry transaction: ' . $e->getMessage(), $this->logCategory);
            return null;
        }
    }

    /**
     * Updates the transaction with specific command information once available
     *
     * @param \yii\base\ActionEvent $event
     */
    protected function updateTransactionWithCommandInfo($event): void
    {
        if (!$this->transaction) {
            return;
        }

        try {
            $controller = $event->sender;
            $action = $event->action;

            if (!$controller instanceof Controller) {
                return;
            }

            $commandName = get_class($controller) . '::' . $action->id;
            $shortName = $controller->id . '/' . $action->id;

            // Update transaction name with specific command
            $this->transaction->setName($commandName);

            $request = Yii::$app !== null ? Yii::$app->request : null;
            $rawParams = $request instanceof \yii\console\Request ? $request->getParams() : [];
            $params = $this->normalizeParams(is_array($rawParams) ? $rawParams : []);

            $this->commandData = [
                'command' => $controller->id,
                'action' => $action->id,
                'route' => $shortName,
                'class' => get_class($controller),
                'params' => $params,
                'start_time' => $this->commandStartTime,
            ];

            $this->transaction->setData([
                'command' => $shortName,
                'action' => $action->id,
                'controller' => get_class($controller),
                'params' => $this->sanitizeParams($params),
            ]);

            $this->addBreadcrumb(
                "Console Command: {$shortName}",
                [
                    'command' => $controller->id,
                    'action' => $action->id,
                ],
                Breadcrumb::LEVEL_INFO,
                'console.command'
            );

            Yii::info('Updated console transaction with command: ' . $commandName, $this->logCategory);
        } catch (\Throwable $e) {
            Yii::error('Error updating console transaction: ' . $e->getMessage(), $this->logCategory);
        }
    }

    /**
     * Finishes the command tracking and records the command duration
     */
    protected function finishCommandTracking(): void
    {
        if (!$this->transaction) {
            return;
        }

        $duration = microtime(true) - $this->commandStartTime;
        $this->commandData['duration'] = round($duration * 1000, 2); // Convert to milliseconds

        $finalData = [
            'command_final' => $this->commandData,
            'memory_peak' => memory_get_peak_usage(true),
            'processing_time' => round($duration * 1000, 2) . ' ms',
            'performance' => [
                'memory_peak' => $this->formatBytes(memory_get_peak_usage(true)),
                'memory_usage' => $this->formatBytes(memory_get_usage(true)),
                'duration' => round($duration * 1000, 2) . ' ms',
            ]
        ];

        $this->transaction->setData(array_merge(
            $this->transaction->getData(),
            $finalData
        ));

        // Set transaction status as OK (can be overridden by error handler)
        $this->transaction->setStatus(SpanStatus::ok());

        $this->addBreadcrumb(
            'Console command completed',
            [
                'duration' => round($duration * 1000, 2) . ' ms',
                'memory_peak' => $this->formatBytes(memory_get_peak_usage(true)),
            ],
            Breadcrumb::LEVEL_INFO,
            'console.complete'
        );

        Yii::info('Finishing console command transaction', $this->logCategory);

        // Finish transaction
        $this->transaction->finish();
    }

    /**
     * Sanitizes parameters to remove sensitive information
     *
     * @param array<string, mixed> $params The parameters to sanitize
     * @return array<string, mixed>
     */
    protected function sanitizeParams($params)
    {
        $sensitiveKeys = [
            'password',
            'passwd',
            'pass',
            'pwd',
            'secret',
            'token',
            'api_key',
            'apikey',
            'access_token',
            'auth',
            'credentials',
        ];

        $sanitized = [];

        foreach ($params as $key => $value) {
            $lowerKey = strtolower((string)$key);

            if (
                in_array($lowerKey, $sensitiveKeys) ||
                strpos($lowerKey, 'password') !== false ||
                strpos($lowerKey, 'token') !== false ||
                strpos($lowerKey, 'secret') !== false
            ) {
                $sanitized[$key] = '[HIDDEN]';
            } elseif (is_array($value)) {
                $sanitized[$key] = $this->sanitizeParams($this->normalizeParams($value));
            } else {
                $sanitized[$key] = $value;
            }
        }

        return $sanitized;
    }

    /**
     * @param array<mixed, mixed> $params
     * @return array<string, mixed>
     */
    private function normalizeParams(array $params): array
    {
        $normalized = [];
        foreach ($params as $key => $value) {
            $normalized[(string) $key] = $value;
        }

        return $normalized;
    }

    /**
     * Formats bytes to human-readable format
     *
     * @param int $bytes Number of bytes
     * @param int $precision Precision of formatting
     * @return string
     */
    protected function formatBytes($bytes, $precision = 2)
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];

        $bytes = max($bytes, 0);
        $pow = (int) floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = (int) min($pow, count($units) - 1);

        $bytes /= pow(1024, $pow);

        return round($bytes, $precision) . ' ' . $units[$pow];
    }
}
