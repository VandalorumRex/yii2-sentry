<?php

declare(strict_types=1);

namespace pekopt\yii2sentry\tests;

use pekopt\yii2sentry\collectors\BaseCollector;
use PHPUnit\Framework\TestCase;
use Sentry\Breadcrumb;

/**
 * @covers \pekopt\yii2sentry\collectors\BaseCollector
 */
final class BaseCollectorTest extends TestCase
{
    public function testAttachStoresSentryComponent(): void
    {
        $sentry = new RecordingSentryComponent();
        $collector = $this->createCollector();

        self::assertTrue($collector->attachForTest($sentry));
    }

    public function testAddBreadcrumbDelegatesToSentryComponent(): void
    {
        $sentry = new RecordingSentryComponent();
        $collector = $this->createCollector();
        $collector->attachForTest($sentry);

        $result = $collector->addBreadcrumbForTest(
            'hello',
            ['a' => 1],
            Breadcrumb::LEVEL_WARNING,
            'my.category'
        );

        self::assertTrue($result);
        self::assertCount(1, $sentry->breadcrumbs);
        self::assertSame('hello', $sentry->breadcrumbs[0]['message']);
        self::assertSame(['a' => 1], $sentry->breadcrumbs[0]['data']);
        self::assertSame(Breadcrumb::LEVEL_WARNING, $sentry->breadcrumbs[0]['level']);
        self::assertSame('my.category', $sentry->breadcrumbs[0]['category']);
        self::assertSame('SentryCollector', $sentry->breadcrumbs[0]['logCategory']);
    }

    public function testAddBreadcrumbUsesDefaults(): void
    {
        $sentry = new RecordingSentryComponent();
        $collector = $this->createCollector();
        $collector->attachForTest($sentry);

        $collector->addBreadcrumbForTest('default-message');

        self::assertCount(1, $sentry->breadcrumbs);
        self::assertSame('default-message', $sentry->breadcrumbs[0]['message']);
        self::assertSame([], $sentry->breadcrumbs[0]['data']);
        self::assertSame(Breadcrumb::LEVEL_INFO, $sentry->breadcrumbs[0]['level']);
        self::assertSame('default', $sentry->breadcrumbs[0]['category']);
        self::assertSame('SentryCollector', $sentry->breadcrumbs[0]['logCategory']);
    }

    /**
     * @return object
     */
    private function createCollector()
    {
        return new class extends BaseCollector {
            public function attachForTest(RecordingSentryComponent $sentryComponent): bool
            {
                return $this->attach($sentryComponent);
            }

            /**
             * @param array<string, mixed> $data
             */
            public function addBreadcrumbForTest(
                string $message,
                array $data = [],
                string $level = Breadcrumb::LEVEL_INFO,
                string $category = 'default'
            ): bool {
                return $this->addBreadcrumb($message, $data, $level, $category);
            }
        };
    }
}
