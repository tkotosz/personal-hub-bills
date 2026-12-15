<?php

declare(strict_types=1);

use App\Tests\Application\BillsContext;
use App\Tests\Application\CommonContext;
use App\Tests\Application\OwnCostsContext;
use App\Tests\Application\PropertiesContext;
use App\Tests\Application\RecurringBillsContext;
use App\Tests\Application\SearchContext;
use App\Tests\Application\StatementsContext;
use App\Tests\TestContainer;
use Behat\Config\Config;
use Behat\Config\Profile;
use Behat\Config\Suite;

// The application tests: the scenarios of features/, in the business's words, run through the use
// cases on the application's own container with the in-memory adapters (TestContainer, made anew
// for each scenario). Behat gives each context, and each step, the services they name by type
// (`autowire`). Every context is listed here: the shared one first, then one per area. The ways in
// are tested with PHPUnit (tests/Ports/).
return new Config()->withProfile(
    new Profile('default')->withSuite(
        new Suite('application', [
            'services' => TestContainer::class . '::create',
            'autowire' => true,
        ])->withContexts(
            CommonContext::class,
            PropertiesContext::class,
            BillsContext::class,
            RecurringBillsContext::class,
            OwnCostsContext::class,
            StatementsContext::class,
            SearchContext::class,
        ),
    ),
);
