<?php

namespace pekopt\yii2sentry;

use Yii;
use yii\log\Logger as YiiLogger;

/**
 * Logger extends Yii Logger with direct handler calls for specific categories
 */
class Logger extends YiiLogger
{
    /**
     * Registry of handlers - maps message categories to handlers.
     *
     * @var array<string, array{begin?: callable, end?: callable}>
     */
    public array $handlers = [];

    public function init(): void
    {
        $currentLogger = Yii::getLogger();

        // Only the default Yii logger may be replaced. A custom logger (including
        // another instance of this class) must be left untouched.
        if (get_class($currentLogger) !== YiiLogger::class) {
            Yii::error('Cannot initialize SentryLogger: A different custom logger is already in use. ' .
                'SentryLogger requires the default Yii logger to be active.', 'sentry');

            return;
        }

        $this->messages = $currentLogger->messages;

        \Yii::setLogger($this);

        parent::init();
    }


    /**
     * Registers a handler for a specific message category
     *
     * @param string $category Message category
     * @param callable $beginCallback Handler for LEVEL_PROFILE_BEGIN
     * @param callable $endCallback Handler for LEVEL_PROFILE_END
     * @return void
     */
    public function registerHandler(string $category, callable $beginCallback, callable $endCallback): void
    {
        $this->handlers[$category] = [
            'begin' => $beginCallback,
            'end' => $endCallback,
        ];
    }

    /**
     * @param string|array<array-key, mixed>|\Throwable $message
     * @param int $level
     * @param string $category
     */
    public function log($message, $level, $category = 'application'): void
    {
        // Standard logger behavior
        parent::log($message, $level, $category);

        // Check if there are handlers for this category
        if (isset($this->handlers[$category])) {
            $handler = $this->handlers[$category];

            // Call the appropriate method depending on the log level
            if ($level === self::LEVEL_PROFILE_BEGIN && isset($handler['begin'])) {
                call_user_func($handler['begin'], $message, $category);
            } elseif ($level === self::LEVEL_PROFILE_END && isset($handler['end'])) {
                call_user_func($handler['end'], $message, $category);
            }
        }
    }
}
