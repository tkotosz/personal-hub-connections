<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\SendReminders\Data\ReminderRound;
use App\Application\SendReminders\Data\RemindersSent;
use App\Application\SendReminders\SendReminders;
use App\Infrastructure\InMemory\InMemoryCredentials;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the SendReminders use case (features/send_reminders.feature). */
final class SendRemindersContext implements Context
{
    private int $noticesBefore = 0;

    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemoryCredentials $credentials,
        private readonly LastResult $lastResult,
    ) {
    }

    #[Given('the reminders were sent')]
    public function theRemindersWereSent(): void
    {
        $this->theRemindersAreSent();
    }

    #[When('the reminders are sent')]
    public function theRemindersAreSent(): void
    {
        $this->noticesBefore = count($this->credentials->notices);
        $this->lastResult->value = $this->pipelines->run(SendReminders::class, new ReminderRound());
        Assert::isInstanceOf($this->lastResult->value, RemindersSent::class);
    }

    #[Then('the owner is reminded that :name expires in :days days')]
    public function theOwnerIsRemindedInDays(string $name, int $days): void
    {
        Assert::same($this->newTitles(), ["$name expires in $days days"]);
    }

    #[Then('the owner is reminded that :name expires tomorrow')]
    public function theOwnerIsRemindedTomorrow(string $name): void
    {
        Assert::same($this->newTitles(), ["$name expires tomorrow"]);
    }

    #[Then('no reminder is sent')]
    public function noReminderIsSent(): void
    {
        Assert::same($this->newTitles(), []);
    }

    /** @return list<string> */
    private function newTitles(): array
    {
        return array_column(array_slice($this->credentials->notices, $this->noticesBefore), 'title');
    }
}
