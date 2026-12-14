<?php

declare(strict_types=1);

namespace App\Presentation\Cli\Worker;

use AMQPChannel;
use App\Application\SendReminders\Data\ReminderRound;
use App\Application\SendReminders\Data\RemindersSent;
use App\Application\SendReminders\SendReminders;
use Generator;
use PDO;
use Psr\Log\LoggerInterface;
use Throwable;
use Tkotosz\CloudEventsOutbox\Amqp\AmqpPublisher;
use Tkotosz\CloudEventsOutbox\Pdo\OutboxRelay;
use Turnout\Console\Outcome;
use Turnout\Console\Tone;
use Turnout\Pipeline\Ask;
use Turnout\Pipeline\Effects;
use Turnout\Pipeline\Stop;
use Turnout\Pipelines;

/**
 * The worker's rounds, until asked to stop: the outbox sent to the broker, and once an hour the
 * expiry reminders (SendReminders). connections consumes no events: it has no queue. A round
 * that fails is logged and the next one tries again (a broker restarting, a database busy).
 * After each round it reports, so a stop (Ctrl+C, SIGTERM from `docker stop`) ends it between
 * rounds.
 */
final readonly class Work
{
    public function __construct(
        private PDO $pdo,
        private AMQPChannel $channel,
        private Pipelines $pipelines,
        private LoggerInterface $logger,
    ) {
    }

    /** @return Generator<int, Round, mixed, Outcome> */
    #[Effects]
    public function __invoke(WorkerInput $input): Generator
    {
        $relay = new OutboxRelay($this->pdo, new AmqpPublisher($this->channel));
        $failed = new FailedRounds();
        $remindedAt = 0;
        for ($round = 1;; ++$round) {
            $result = $this->round($relay);
            if ($result !== null && time() - $remindedAt >= 3600) {
                $result = $this->remind() ? $result : null;
                $remindedAt = $result === null ? $remindedAt : time();
            }
            if ($result === null && $failed->oneMore()) {
                $this->logger->error('Worker rounds failed in a row: stopping, to start again with new connections', [
                    'rounds' => $failed->inARow(),
                ]);

                return Outcome::failure(
                    "{$failed->inARow()} rounds failed in a row: stopping, so the container starts again with new"
                    . ' connections',
                );
            }
            if ($result !== null) {
                $failed->none();
            }
            [$sent, $handled] = $result ?? [0, 0];
            if ($input->once || (yield from Ask::for(new Round($round, $sent, $handled))) instanceof Stop) {
                return Outcome::text()->with(Tone::Note, "Stopped after $round rounds");
            }
            if ($sent === 0 && $handled === 0) {
                sleep($input->pause);
            }
        }
    }

    /** Whether the reminders due were asked of the notifier (false: the store was down, logged). */
    private function remind(): bool
    {
        $sent = $this->pipelines->run(SendReminders::class, new ReminderRound());
        if (!$sent instanceof RemindersSent) {
            $this->logger->error('Expiry reminders failed: {message}', [
                'message' => $sent->exception->getMessage(),
                'exception' => $sent->exception,
            ]);

            return false;
        }
        if ($sent->count > 0) {
            $this->logger->info('Expiry reminders asked for', ['reminders' => $sent->count]);
        }

        return true;
    }

    /** @return array{int, int}|null how many events it sent, and 0 handled (no queue); null when the round failed */
    private function round(OutboxRelay $relay): ?array
    {
        $sent = 0;
        $handled = 0;
        try {
            // at most 100 a round, so a stop never waits long
            $sent = $relay->relay(100);
        } catch (Throwable $exception) {
            $this->logger->error(
                'A worker round failed: {message}',
                ['message' => $exception->getMessage(), 'exception' => $exception],
            );

            return null;
        }
        if ($sent > 0) {
            $this->logger->info('Worker round', ['sent' => $sent]);
        }

        return [$sent, $handled];
    }
}
