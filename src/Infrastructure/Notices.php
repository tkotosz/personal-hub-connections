<?php

declare(strict_types=1);

namespace App\Infrastructure;

use App\Domain\Credential;
use App\Domain\Reminder;
use DateTimeImmutable;
use DateTimeZone;

/**
 * What connections asks the notifier to show (`connections.notification.requested`, personal-hub
 * contract/notifications.md): the connection's name and what to do, never a secret. Each
 * `dedupeKey` names the one thing it is about, so a repeated event is delivered once.
 */
final readonly class Notices
{
    /** @return array<string, string> */
    public static function expiry(Reminder $reminder, DateTimeImmutable $now): array
    {
        $date = $reminder->expiresAt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d');
        $days = (int) floor(($reminder->expiresAt->getTimestamp() - $now->getTimestamp()) / 86400);

        return [
            'dedupeKey' => "expiry:$reminder->credentialId:$date:$reminder->days",
            'title' => mb_substr(match (true) {
                $days < 0 => "$reminder->name has expired",
                $days === 0 => "$reminder->name expires today",
                $days === 1 => "$reminder->name expires tomorrow",
                default => "$reminder->name expires in $days days",
            }, 0, 100),
            'text' => "Expiry: $date. Enter the new one on the Connections screen.",
            'link' => '/connections',
            'urgency' => $reminder->days <= 2 ? 'high' : 'normal',
        ];
    }

    /** @return array<string, string> */
    public static function failed(Credential $credential, string $reason, DateTimeImmutable $at): array
    {
        return [
            'dedupeKey' => "failed:$credential->id:" . $at->setTimezone(new DateTimeZone('UTC'))->format(
                'Y-m-d\TH:i:s',
            ),
            'title' => mb_substr("$credential->name stopped working", 0, 100),
            'text' => mb_substr(
                "The provider refused it ($reason): connect it again on the Connections screen.",
                0,
                300,
            ),
            'link' => '/connections',
            'urgency' => 'normal',
        ];
    }
}
