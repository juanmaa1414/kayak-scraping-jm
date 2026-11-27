<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        $this->forceTestingEnvironment();

        parent::setUp();
    }

    /**
     * The compose stack exports production-like values into the container.
     * Tests must never touch the real Redis cache or Telescope database, so
     * the testing environment wins over any inherited value.
     */
    private function forceTestingEnvironment(): void
    {
        $overrides = [
            'APP_ENV' => 'testing',
            'CACHE_STORE' => 'array',
            'DB_CONNECTION' => 'sqlite',
            'DB_DATABASE' => ':memory:',
            'SESSION_DRIVER' => 'array',
            'QUEUE_CONNECTION' => 'sync',
            'TELESCOPE_ENABLED' => 'false',
        ];

        foreach ($overrides as $key => $value) {
            putenv($key.'='.$value);
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
        }
    }
}
