<?php

declare(strict_types=1);

use App\Tests\Application\CompleteConnectContext;
use App\Tests\Application\ConfirmProviderDefinitionContext;
use App\Tests\Application\ConnectCredentialContext;
use App\Tests\Application\ConnectionsContext;
use App\Tests\Application\CreateCredentialContext;
use App\Tests\Application\DeleteCredentialContext;
use App\Tests\Application\DisconnectCredentialContext;
use App\Tests\Application\GetCredentialContext;
use App\Tests\Application\GrantCredentialContext;
use App\Tests\Application\ReadStatusContext;
use App\Tests\Application\RevokeGrantContext;
use App\Tests\Application\SendRemindersContext;
use App\Tests\Application\SetCredentialClientContext;
use App\Tests\Application\SetCredentialFieldsContext;
use App\Tests\TestContainer;
use Behat\Config\Config;
use Behat\Config\Profile;
use Behat\Config\Suite;

// The application tests: the scenarios of features/ (one feature per use case), in the business's
// words, run through the use cases on the application's own container with the in-memory adapters
// (TestContainer, made anew for each scenario). Behat gives each context, and each step, the
// services they name by type (`autowire`). Every context is listed here: the shared ones first,
// then one per use case. The ways in are tested with PHPUnit (tests/Ports/).
return new Config()->withProfile(
    new Profile('default')->withSuite(
        new Suite('application', [
            'services' => TestContainer::class . '::create',
            'autowire' => true,
        ])->withContexts(
            ConnectionsContext::class,
            SetCredentialClientContext::class,
            ConfirmProviderDefinitionContext::class,
            CreateCredentialContext::class,
            ConnectCredentialContext::class,
            CompleteConnectContext::class,
            SetCredentialFieldsContext::class,
            GrantCredentialContext::class,
            RevokeGrantContext::class,
            DisconnectCredentialContext::class,
            DeleteCredentialContext::class,
            GetCredentialContext::class,
            SendRemindersContext::class,
            ReadStatusContext::class,
        ),
    ),
);
