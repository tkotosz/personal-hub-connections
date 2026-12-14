<?php

declare(strict_types=1);

namespace App\Application\SendReminders\Component;

use App\Application\SendReminders\Data\ReminderRound;
use App\Application\SendReminders\Data\RemindersSent;
use App\Domain\Credentials;
use Psr\Clock\ClockInterface;

/** Each reminder due asked of the notifier, once. The store can be down: that throws. */
final readonly class Remind
{
    public function __construct(private Credentials $credentials, private ClockInterface $clock)
    {
    }

    public function __invoke(ReminderRound $round): RemindersSent
    {
        $due = $this->credentials->dueReminders($this->clock->now());
        foreach ($due as $reminder) {
            $this->credentials->remind($reminder);
        }

        return new RemindersSent(count($due));
    }
}
