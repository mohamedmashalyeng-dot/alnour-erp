<?php

namespace Tests\Feature\Security;

use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Schedule;
use Tests\TestCase;

/**
 * Hostinger disables proc_open(), so a scheduled task that starts a child process (Schedule::command / exec)
 * silently never runs. Every task must be an in-process callback.
 */
class SchedulerTest extends TestCase
{
    public function test_every_scheduled_task_runs_in_process(): void
    {
        $events = app(Schedule::class)->events();

        $this->assertNotEmpty($events);
        foreach ($events as $event) {
            $this->assertInstanceOf(CallbackEvent::class, $event, 'Scheduled task must not spawn a process: '.($event->command ?? ''));
        }
    }
}
