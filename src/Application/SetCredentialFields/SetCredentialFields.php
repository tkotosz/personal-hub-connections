<?php

declare(strict_types=1);

namespace App\Application\SetCredentialFields;

use App\Application\SetCredentialFields\Component\SaveFields;
use App\Application\SetCredentialFields\Data\FieldsToSet;
use App\Domain\Credential;
use App\Domain\InvalidFields;
use App\Domain\NotConfirmed;
use App\Domain\UnknownCredential;
use App\Domain\WrongKind;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a `fields` connection's values entered (an API key, a username and password). */
final readonly class SetCredentialFields
{
    /**
     * @return Pipeline<FieldsToSet, Credential,
     *     UnknownCredential|WrongKind|NotConfirmed|InvalidFields|BrokenPipe>
     */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(FieldsToSet::class, 'Set credential fields')
            ->pipe(SaveFields::class);
    }
}
