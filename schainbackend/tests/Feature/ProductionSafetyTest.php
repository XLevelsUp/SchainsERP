<?php

namespace Tests\Feature;

use App\Support\ProductionSafety;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Production safety (2026-12-23), after the legacy site showed its SQL,
 * server paths and source code on error pages (Yii debug mode in production)
 * and kept its internals readable by anyone.
 */
class ProductionSafetyTest extends TestCase
{
    private function failingRoute(): string
    {
        Route::get('/api/zz-failing-query', function () {
            throw new QueryException('pgsql', 'SELECT * FROM "user_details" WHERE head_id = ?', [842], new \RuntimeException('syntax error'));
        });

        return '/api/zz-failing-query';
    }

    public function test_a_production_server_never_runs_in_debug_mode(): void
    {
        config(['app.debug' => true]);
        $this->app['env'] = 'production';
        ProductionSafety::apply($this->app);

        $this->assertFalse(config('app.debug'));
    }

    public function test_other_environments_keep_their_debug_setting(): void
    {
        config(['app.debug' => true]);
        ProductionSafety::apply($this->app); // testing

        $this->assertTrue(config('app.debug'));
    }

    public function test_an_error_shows_no_sql_paths_or_trace_without_debug(): void
    {
        config(['app.debug' => false]);

        $response = $this->getJson($this->failingRoute())->assertStatus(500);

        $this->assertSame(['message' => 'Server Error'], $response->json());
        $body = $response->getContent();
        foreach (['SELECT', 'user_details', 'pgsql', 'trace', 'file', base_path()] as $secret) {
            $this->assertStringNotContainsString($secret, $body);
        }
    }

    public function test_the_api_docs_are_hidden_on_a_production_server(): void
    {
        $this->app['env'] = 'production';
        config(['app.api_docs_public' => false]);

        $this->get('/api/documentation')->assertNotFound();
        $this->get('/docs')->assertNotFound();
    }

    public function test_the_api_docs_can_be_switched_on_in_production(): void
    {
        $this->app['env'] = 'production';
        config(['app.api_docs_public' => true]);

        $this->assertNotSame(404, $this->get('/api/documentation')->status());
    }
}
