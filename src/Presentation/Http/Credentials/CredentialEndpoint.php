<?php

declare(strict_types=1);

namespace App\Presentation\Http\Credentials;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Routing\Route;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipeline\Pipeline;

/**
 * GET /connections/{provider}/credential (personal-hub contract/connections.md): a service, by
 * its `SERVICE_TOKEN`, gets the current credential of the connection granted to it.
 */
final readonly class CredentialEndpoint
{
    /** @return Pipeline<ServerRequestInterface, ResponseInterface, NotAccepted|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ServerRequestInterface::class, 'Credential endpoint')
            ->pipe(Route::get('/connections/{provider}/credential'))
            ->pipe(AnswerCredential::class);
    }
}
