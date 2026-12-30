<?php

namespace Tests;

use App\Support\CompanyContext;
use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

abstract class TestCase extends BaseTestCase
{
    /** The company the first migration makes; what a test creates belongs to it. */
    protected const COMPANY = 1;

    protected function setUp(): void
    {
        CompanyContext::set(self::COMPANY);
        parent::setUp();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        CompanyContext::set(null);
    }

    /**
     * PostgreSQL refuses a row without a company (company_id is required).
     * SQLite can't add a required column to an existing table, so triggers
     * do it here: a save that forgets the company fails the test.
     */
    protected function refreshApplication()
    {
        parent::refreshApplication();

        Event::listen(MigrationsEnded::class, function (MigrationsEnded $event) {
            if ($event->method !== 'up') {
                return;
            }
            foreach ([...CompanyContext::TABLES, 'admins'] as $table) {
                DB::statement(
                    "CREATE TRIGGER IF NOT EXISTS {$table}_needs_company BEFORE INSERT ON {$table}
                     WHEN NEW.company_id IS NULL BEGIN SELECT RAISE(ABORT, '{$table}: company_id is missing'); END",
                );
            }
        });
    }
}
