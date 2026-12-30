<?php

namespace Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel;
use Symfony\Component\Console\Input\StringInput;
use Tests\TestCase;

class ScheduleTest extends TestCase
{
    /** A command that refuses its own options never runs, and nobody is there at night to see it. */
    public function test_every_scheduled_command_understands_its_options(): void
    {
        $commands = $this->app->make(Kernel::class)->all();
        $checked = 0;

        foreach ($this->app->make(Schedule::class)->events() as $event) {
            if (! $event->command) {
                continue;
            }
            $line = trim(explode('artisan', $event->command, 2)[1], "'\" ");
            $command = $commands[strtok($line, ' ')];
            $command->mergeApplicationDefinition();
            (new StringInput($line))->bind($command->getDefinition());
            $checked++;
        }

        $this->assertGreaterThan(5, $checked);
    }
}
