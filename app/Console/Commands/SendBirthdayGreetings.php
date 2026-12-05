<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Birthdays\BirthdayGreetings;
use Illuminate\Console\Command;

/** Runs every morning: greets each young person whose birthday is today (once a year each). */
final class SendBirthdayGreetings extends Command
{
    protected $signature = 'birthdays:send';

    protected $description = 'Send birthday greetings to youth whose birthday is today';

    public function handle(BirthdayGreetings $birthdays): int
    {
        if (! $birthdays->enabled()) {
            $this->info('Birthday greetings are switched off in Admin > Birthdays.');

            return self::SUCCESS;
        }

        $count = $birthdays->sendForToday();
        $this->info($count === 0 ? 'No new birthdays to greet today.' : "Sent {$count} birthday ".($count === 1 ? 'greeting' : 'greetings').'.');

        return self::SUCCESS;
    }
}
