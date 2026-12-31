<?php

namespace Tests\Feature;

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Tests\TestCase;

class ConsoleScheduleTest extends TestCase
{
    public function test_queue_worker_and_password_reset_cleanup_are_scheduled(): void
    {
        $events = collect(app(Schedule::class)->events());

        $queueEvent = $events->first(
            fn (Event $event): bool => str_contains((string) $event->command, 'queue:work'),
        );

        $this->assertInstanceOf(Event::class, $queueEvent);
        $this->assertSame('* * * * *', $queueEvent->expression);
        $this->assertTrue($queueEvent->withoutOverlapping);
        $this->assertTrue($queueEvent->runInBackground);
        $this->assertStringContainsString('--stop-when-empty', (string) $queueEvent->command);
        $this->assertStringContainsString('--tries=3', (string) $queueEvent->command);

        $clearResetsEvent = $events->first(
            fn (Event $event): bool => str_contains((string) $event->command, 'auth:clear-resets'),
        );

        $this->assertInstanceOf(Event::class, $clearResetsEvent);
        $this->assertSame('*/15 * * * *', $clearResetsEvent->expression);
        $this->assertTrue($clearResetsEvent->withoutOverlapping);

        $cleanActivityLogEvent = $events->first(
            fn (Event $event): bool => str_contains((string) $event->command, 'activitylog:clean'),
        );

        $this->assertInstanceOf(Event::class, $cleanActivityLogEvent);
        $this->assertSame('0 0 * * *', $cleanActivityLogEvent->expression);
        $this->assertTrue($cleanActivityLogEvent->withoutOverlapping);
        $this->assertStringContainsString('--force', (string) $cleanActivityLogEvent->command);

        $cleanLogsEvent = $events->first(
            fn (Event $event): bool => str_contains((string) $event->command, 'logs:clean'),
        );

        $this->assertInstanceOf(Event::class, $cleanLogsEvent);
        $this->assertSame('0 2 1 * *', $cleanLogsEvent->expression);
        $this->assertTrue($cleanLogsEvent->withoutOverlapping);
        $this->assertStringContainsString('--days=30', (string) $cleanLogsEvent->command);
        $this->assertStringContainsString('--truncate-single', (string) $cleanLogsEvent->command);

        $aiQueueEvent = $events->first(
            fn (Event $event): bool => str_contains((string) $event->command, '--queue=ai-articles'),
        );

        $this->assertInstanceOf(Event::class, $aiQueueEvent);
        $this->assertSame('* * * * *', $aiQueueEvent->expression);
        $this->assertTrue($aiQueueEvent->withoutOverlapping);
        $this->assertTrue($aiQueueEvent->runInBackground);
        $this->assertStringContainsString('--stop-when-empty', (string) $aiQueueEvent->command);

        $trendsEvent = $events->first(
            fn (Event $event): bool => str_contains((string) $event->command, 'articles:generate-trends'),
        );

        $this->assertInstanceOf(Event::class, $trendsEvent);
        $this->assertSame('0 6 * * *', $trendsEvent->expression);
        $this->assertSame('Asia/Jakarta', $trendsEvent->timezone);
        $this->assertTrue($trendsEvent->withoutOverlapping);
    }
}
