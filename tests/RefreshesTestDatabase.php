<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\NotificationDependencies\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;

/**
 * RefreshDatabase over the package's own schema: the database is prepared
 * first, then the test transaction is opened exactly as RefreshDatabase
 * opens it.
 */
trait RefreshesTestDatabase
{
    use RefreshDatabase;

    public function refreshDatabase(): void
    {
        $this->freshDatabase();

        $this->beginDatabaseTransaction();
    }
}
