<?php

declare(strict_types=1);

namespace App\Presentation\Cli\Migrate;

use App\Presentation\Events\Inbox;
use App\Presentation\Events\Subscriptions;
use PDO;
use Turnout\Console\NoInput;
use Turnout\Console\Outcome;
use Turnout\Database\Migrations;

/** The migrations not run yet, run; the exchange and the queue declared. A database or broker that is down throws. */
final readonly class RunMigrations
{
    public function __construct(private PDO $pdo, private Inbox $inbox)
    {
    }

    public function __invoke(NoInput $input): Outcome
    {
        $ran = new Migrations($this->pdo, dirname(__DIR__, 4) . '/migrations')->run();
        $this->inbox->setUp();

        return Outcome::text(
            $ran === [] ? 'No migration to run' : 'Ran: ' . implode(', ', $ran),
            sprintf('Queue %s bound to %s', Subscriptions::QUEUE, implode(', ', Subscriptions::PATTERNS)),
        );
    }
}
