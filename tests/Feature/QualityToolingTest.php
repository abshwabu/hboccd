<?php

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Monolog\Formatter\JsonFormatter;

it('attaches X-Request-Id header to responses and preserves valid incoming request ids', function (): void {
    $generated = $this->get('/up')->assertOk();
    $generatedId = $generated->headers->get('X-Request-Id');

    expect($generatedId)->toBeString()->not->toBeEmpty();

    $preserved = $this->withHeader('X-Request-Id', 'req-custom-12345')
        ->get('/up')
        ->assertOk();

    expect($preserved->headers->get('X-Request-Id'))->toBe('req-custom-12345');
});

it('configures structured JSON logging and includes request_id in log records', function (): void {
    expect(config('logging.channels.json.formatter'))->toBe(JsonFormatter::class)
        ->and(config('logging.channels.stderr.formatter'))->toBe(JsonFormatter::class);

    $logPath = storage_path('logs/test-json-'.uniqid().'.log');
    config()->set('logging.channels.json_test', [
        'driver' => 'single',
        'path' => $logPath,
        'level' => 'debug',
        'formatter' => JsonFormatter::class,
        'replace_placeholders' => true,
    ]);

    Route::get('/api/_test-json-log', function () {
        Log::channel('json_test')->info('Structured log verification', ['branch' => 'shashemene']);

        return response()->json(['ok' => true]);
    });

    try {
        $this->withHeader('X-Request-Id', 'req-log-test-99')
            ->getJson('/api/_test-json-log')
            ->assertOk();

        $line = trim((string) file_get_contents($logPath));
        $decoded = json_decode($line, true, 512, JSON_THROW_ON_ERROR);

        expect($decoded)->toBeArray()
            ->and($decoded['message'])->toBe('Structured log verification')
            ->and($decoded['context']['branch'])->toBe('shashemene')
            ->and($decoded['extra']['request_id'])->toBe('req-log-test-99');
    } finally {
        @unlink($logPath);
    }
});

it('returns clean structured JSON envelopes for /api errors with request_id', function (): void {
    $notFound = $this->withHeader('X-Request-Id', 'req-404-test')
        ->getJson('/api/field/v1/does-not-exist')
        ->assertNotFound();

    expect($notFound->json())->toMatchArray([
        'message' => 'Resource not found.',
        'error' => 'not_found',
        'request_id' => 'req-404-test',
    ]);

    $unauth = $this->withHeader('X-Request-Id', 'req-401-test')
        ->getJson('/api/field/v1/auth/me')
        ->assertUnauthorized();

    expect($unauth->json())->toMatchArray([
        'error' => 'unauthenticated',
        'request_id' => 'req-401-test',
    ]);

    Route::get('/api/_test-server-error', function (): never {
        throw new RuntimeException('Sensitive internal detail');
    });

    config()->set('app.debug', false);

    $serverError = $this->withHeader('X-Request-Id', 'req-500-test')
        ->getJson('/api/_test-server-error')
        ->assertStatus(500);

    expect($serverError->json())->toBe([
        'message' => 'Internal server error.',
        'error' => 'server_error',
        'request_id' => 'req-500-test',
    ]);
});

it('defines GitHub Actions CI workflow with Pint, Larastan, and MySQL 8 Pest tests', function (): void {
    $ci = (string) file_get_contents(base_path('.github/workflows/ci.yml'));

    expect($ci)->toContain('composer lint')
        ->and($ci)->toContain('composer analyse')
        ->and($ci)->toContain('mysql:8.0')
        ->and($ci)->toContain('DB_CONNECTION: mysql')
        ->and($ci)->toContain('composer test');
});
