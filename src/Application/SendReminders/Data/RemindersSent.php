<?php

declare(strict_types=1);

namespace App\Application\SendReminders\Data;

/** How many reminders were asked of the notifier. */
final readonly class RemindersSent
{
    public function __construct(public int $count)
    {
    }
}
