<?php

namespace Tests\Feature;

use Tests\Support\TripDraftUpgradeAssertions;
use Tests\TestCase;

class TripDraftMigrationTest extends TestCase
{
    use TripDraftUpgradeAssertions;

    public function test_additive_draft_migration_preserves_legacy_data_and_refuses_lossy_rollback(): void
    {
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertDraftUpgrade('sqlite');
    }
}
