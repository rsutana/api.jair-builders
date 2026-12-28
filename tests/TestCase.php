<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Send requests the way the Nuxt SPA does so Sanctum treats them as stateful.
     */
    protected function setUp(): void
    {
        parent::setUp();

        config(['logging.channels.security' => config('logging.channels.null')]);

        $this->withHeaders([
            'Accept' => 'application/json',
            'Referer' => 'http://localhost:3000/',
            'Origin' => 'http://localhost:3000',
        ]);
    }
}
