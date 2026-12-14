<?php

declare(strict_types=1);

namespace App\Application\SendReminders;

use App\Application\SendReminders\Component\Remind;
use App\Application\SendReminders\Data\ReminderRound;
use App\Application\SendReminders\Data\RemindersSent;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the owner reminded 14 days and 2 days before a connection's known expiry. */
final readonly class SendReminders
{
    /** @return Pipeline<ReminderRound, RemindersSent, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ReminderRound::class, 'Send reminders')
            ->pipe(Remind::class);
    }
}
