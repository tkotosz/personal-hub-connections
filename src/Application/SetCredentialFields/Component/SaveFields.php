<?php

declare(strict_types=1);

namespace App\Application\SetCredentialFields\Component;

use App\Application\Common\Definitions;
use App\Application\SetCredentialFields\Data\FieldsToSet;
use App\Domain\Credential;
use App\Domain\Credentials;
use App\Domain\InvalidFields;
use App\Domain\Kind;
use App\Domain\NotConfirmed;
use App\Domain\UnknownCredential;
use App\Domain\WrongKind;
use Psr\Clock\ClockInterface;

/**
 * The values checked against the confirmed definition's fields (each given, 1 to 4000
 * characters, none unknown; the expiry given exactly when the provider asks for one) and kept,
 * the secret ones sealed: the connection is connected. The store can be down: that throws.
 */
final readonly class SaveFields
{
    public function __construct(
        private Credentials $credentials,
        private Definitions $definitions,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(
        FieldsToSet $command,
    ): Credential|UnknownCredential|WrongKind|NotConfirmed|InvalidFields {
        $credential = $this->credentials->credential($command->id);
        if ($credential === null) {
            return new UnknownCredential($command->id);
        }
        if ($credential->kind !== Kind::Fields) {
            return new WrongKind($credential->provider, Kind::Fields->value);
        }
        $definition = $this->definitions->confirmed($credential->provider);
        if ($definition instanceof NotConfirmed) {
            return $definition;
        }
        $secret = [];
        $plain = [];
        foreach ($definition->fields as $field) {
            $value = $command->values[$field->name] ?? '';
            if (trim($value) === '' || strlen($value) > 4000) {
                return new InvalidFields("$field->name: 1 to 4000 characters");
            }
            if ($field->secret) {
                $secret[$field->name] = $value;
            } else {
                $plain[$field->name] = $value;
            }
        }
        $unknown = array_diff(array_keys($command->values), array_keys($secret + $plain));
        if ($unknown !== []) {
            return new InvalidFields('not a field of the provider: ' . implode(', ', $unknown));
        }
        if ($definition->expires !== ($command->expiresAt !== null)) {
            return new InvalidFields($definition->expires ? 'the expiry date is needed' : 'the provider has no expiry');
        }

        return $this->credentials->setFields(
            $credential->id,
            $secret,
            $plain,
            $command->expiresAt,
            $this->clock->now(),
        );
    }
}
