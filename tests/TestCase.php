<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Tests\Support\TestSupports;

class TestCase extends BaseTestCase
{
    use CreatesApplication;

    /** @var array<int, string> The demo app's groups in LDAP before the test */
    private array $demoAppGroupsBefore = [];

    protected function setUp(): void
    {
        // nnjeim/world refuses to seed below 512M and exits the whole PHP process when it is lower, and `upgrade`
        // seeds it. Whatever ran earlier in the same process may have lowered the limit (laravel-filemanager's
        // ini overrides set 256M), so every test starts with what the seeder needs.
        $this->ensureMemoryLimit(512);

        parent::setUp();

        $this->demoAppGroupsBefore = (new TestSupports)->demoAppGroups();
    }

    protected function tearDown(): void
    {
        // Tests that activate the demo app leave its groups in the real LDAP: take the ones this test made
        (new TestSupports)->cleanDemoAppGroups($this->demoAppGroupsBefore);

        parent::tearDown();
    }

    private function ensureMemoryLimit(int $megabytes): void
    {
        $limit = ini_get('memory_limit');

        if ($limit === '-1' || $limit === false) {
            return;
        }

        $bytes = (int) $limit * match (strtoupper(substr($limit, -1))) {
            'G' => 1024 ** 3,
            'M' => 1024 ** 2,
            'K' => 1024,
            default => 1,
        };

        if ($bytes < $megabytes * 1024 ** 2) {
            ini_set('memory_limit', $megabytes.'M');
        }
    }
}
