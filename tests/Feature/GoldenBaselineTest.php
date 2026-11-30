<?php

namespace Tests\Feature;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Jauntin\SavingQuote\Models\QuoteProgress;
use Tests\SavingQuoteTestCase;

/**
 * Snapshot of package behaviour consumers see. Guards framework upgrades.
 * Delete tests/fixtures/golden.json and rerun to regenerate after an intended change.
 */
class GoldenBaselineTest extends SavingQuoteTestCase
{
    private const FIXTURE = __DIR__.'/../fixtures/golden.json';

    private const DATA = ['excludedActivities' => true, 'averageDailyAttendance' => 40];

    public function test_behaviour_matches_golden_baseline(): void
    {
        $actual = [
            'http' => $this->httpSnapshot(),
            'routes' => $this->routesSnapshot(),
            'schema' => $this->schemaSnapshot(),
            'config' => config('saving-quote'),
            'migrations' => [
                'rollback' => $this->artisan('migrate:rollback')->run(),
                'migrate' => $this->artisan('migrate')->run(),
                'schema_after_remigrate' => $this->schemaSnapshot(),
            ],
        ];
        $json = json_encode($actual, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;

        if (! file_exists(self::FIXTURE)) {
            file_put_contents(self::FIXTURE, $json);
            $this->markTestIncomplete('Golden fixture written. Rerun to compare.');
        }

        $this->assertSame(file_get_contents(self::FIXTURE), $json);
    }

    /** @return array<string, array{status: int, body: mixed}> */
    private function httpSnapshot(): array
    {
        $posts = [
            'create_minimal' => ['email' => 'a@jauntin.com', 'data' => self::DATA],
            'create_with_additional' => ['email' => 'a@jauntin.com', 'additionalEmails' => ['b@jauntin.com', 'c@jauntin.com'], 'data' => self::DATA],
            'create_empty' => [],
            'create_bad_email' => ['email' => 'a', 'data' => self::DATA],
            'create_bad_data' => ['email' => 'a@jauntin.com', 'data' => ['averageDailyAttendance' => 200]],
            'create_too_many_additional' => ['email' => 'a@jauntin.com', 'additionalEmails' => ['b@j.com', 'c@j.com', 'd@j.com', 'e@j.com', 'f@j.com'], 'data' => self::DATA],
            'create_duplicate_additional' => ['email' => 'a@jauntin.com', 'additionalEmails' => ['b@jauntin.com', 'b@jauntin.com'], 'data' => self::DATA],
            'create_additional_same_as_primary' => ['email' => 'a@jauntin.com', 'additionalEmails' => ['a@jauntin.com'], 'data' => self::DATA],
            'create_additional_invalid' => ['email' => 'a@jauntin.com', 'additionalEmails' => ['nope'], 'data' => self::DATA],
            'create_additional_not_array' => ['email' => 'a@jauntin.com', 'additionalEmails' => 'b@jauntin.com', 'data' => self::DATA],
        ];

        $out = [];
        foreach ($posts as $name => $payload) {
            $out[$name] = $this->snap($this->postJson('/api/v1/quote/progress', $payload));
        }

        $valid = $this->store(['data' => self::DATA, 'additional_emails' => ['b@jauntin.com']]);
        $out['get_valid'] = $this->snap($this->getJson("/api/v1/quote/progress/{$valid->id}"));
        $out['get_valid_opened_at_set'] = ['status' => 0, 'body' => $valid->fresh()?->opened_at !== null];
        $out['get_missing'] = $this->snap($this->getJson('/api/v1/quote/progress/missing'));
        $expired = $this->store(['data' => self::DATA, 'expire_at' => Carbon::now()->subMinute()]);
        $out['get_expired'] = $this->snap($this->getJson("/api/v1/quote/progress/{$expired->id}"));
        $invalid = $this->store(['data' => ['averageDailyAttendance' => 200]]);
        $out['get_invalid_stored_data'] = $this->snap($this->getJson("/api/v1/quote/progress/{$invalid->id}"));

        return $out;
    }

    /** @return array{status: int, body: mixed} */
    private function snap(TestResponse $response): array
    {
        return ['status' => $response->getStatusCode(), 'body' => json_decode((string) $response->getContent(), true)];
    }

    /** @param array<string, mixed> $attributes */
    private function store(array $attributes): QuoteProgress
    {
        $quote = new QuoteProgress([
            'email' => 'a@jauntin.com',
            'expire_at' => Carbon::now()->addWeek(),
            ...$attributes,
        ]);
        $quote->save();

        return $quote;
    }

    /** @return list<array<string, mixed>> */
    private function routesSnapshot(): array
    {
        $routes = [];
        foreach (Route::getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'api/v1/quote')) {
                $routes[] = [
                    'methods' => $route->methods(),
                    'uri' => $route->uri(),
                    'name' => $route->getName(),
                    'action' => $route->getActionName(),
                    'middleware' => $route->middleware(),
                ];
            }
        }

        return $routes;
    }

    /** @return list<array<string, mixed>> */
    private function schemaSnapshot(): array
    {
        return array_map(
            fn (array $c) => ['name' => $c['name'], 'type' => $c['type'], 'nullable' => $c['nullable'], 'default' => $c['default']],
            Schema::getColumns('quote_progresses'),
        );
    }
}
