<?php

declare(strict_types=1);

namespace App\Application\ReadStatus\ReadModel;

/**
 * Where a provider stands, the first that applies: its definition is no use (`Invalid`), none is
 * confirmed yet (`Unconfirmed`: no connection made yet), the files offer another than the
 * confirmed one (`DefinitionChanged`), else `Ready`.
 */
enum ProviderState: string
{
    case Invalid = 'invalid';
    case Unconfirmed = 'unconfirmed';
    case DefinitionChanged = 'definition_changed';
    case Ready = 'ready';
}
