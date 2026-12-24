<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        $app = parent::createApplication();
        // config/database.php fixes the SQLite path, so without this tests would wipe the local database.
        $app['config']->set('database.connections.sqlite.database', ':memory:');

        return $app;
    }
}
