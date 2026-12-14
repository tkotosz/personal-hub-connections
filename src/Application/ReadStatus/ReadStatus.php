<?php

declare(strict_types=1);

namespace App\Application\ReadStatus;

use App\Application\ReadStatus\Component\BuildStatus;
use App\Application\ReadStatus\Data\StatusQuery;
use App\Application\ReadStatus\ReadModel\ConnectionsStatus;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: where every provider, need and connection stands (no secret in it). */
final readonly class ReadStatus
{
    /** @return Pipeline<StatusQuery, ConnectionsStatus, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(StatusQuery::class, 'Read status')
            ->pipe(BuildStatus::class);
    }
}
