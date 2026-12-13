<?php

use App\Field\Contracts\FieldCommandHandler;
use App\Field\Models\IdempotencyKey;
use App\Field\Services\FieldCommandRegistry;
use App\Models\User;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

it('serves the field PWA shell at /field and nested SPA routes', function (): void {
    $this->withoutVite();

    $this->get('/field')
        ->assertOk()
        ->assertSee('id="field-app"', false)
        ->assertSee('Haji Buno OCCD — Field App');

    $this->get('/field/queue')
        ->assertOk()
        ->assertSee('id="field-app"', false);
});

it('authenticates field users via Sanctum tokens and supports me and logout', function (): void {
    $user = User::factory()->create([
        'email' => 'van1@hboccd.local',
        'password' => 'secret-password',
    ]);

    $this->postJson('/api/field/v1/auth/login', [
        'email' => 'van1@hboccd.local',
        'password' => 'wrong-password',
    ])->assertUnprocessable();

    $loginResponse = $this->postJson('/api/field/v1/auth/login', [
        'email' => 'van1@hboccd.local',
        'password' => 'secret-password',
        'device_name' => 'android-tablet-1',
    ])->assertOk();

    $token = $loginResponse->json('token');

    expect($token)->toBeString()->not->toBeEmpty()
        ->and($loginResponse->json('user.email'))->toBe('van1@hboccd.local');

    $this->withToken($token)
        ->getJson('/api/field/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('user.id', $user->id);

    $this->withToken($token)
        ->postJson('/api/field/v1/auth/logout')
        ->assertNoContent();

    expect($user->tokens()->count())->toBe(0);
});

it('requires authentication for POST /api/field/v1/sync', function (): void {
    $this->postJson('/api/field/v1/sync', [
        'commands' => [],
    ])->assertUnauthorized();
});

it('applies commands, deduplicates retries by client UUID, and rejects unknown or hijacked keys', function (): void {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $executions = 0;

    app(FieldCommandRegistry::class)->register('test.counter', new class($executions) implements FieldCommandHandler
    {
        public function __construct(private int &$executions) {}

        public function handle(User $user, array $payload): array
        {
            $this->executions++;

            return [
                'count' => $this->executions,
                'tag' => $payload['tag'] ?? null,
            ];
        }
    });

    $pingUuid = (string) Str::uuid();
    $counterUuid = (string) Str::uuid();
    $unknownUuid = (string) Str::uuid();

    $first = $this->actingAs($user, 'sanctum')
        ->postJson('/api/field/v1/sync', [
            'commands' => [
                ['uuid' => $pingUuid, 'type' => 'ping', 'payload' => ['message' => 'hello']],
                ['uuid' => $counterUuid, 'type' => 'test.counter', 'payload' => ['tag' => 'a']],
                ['uuid' => $unknownUuid, 'type' => 'nonexistent.command', 'payload' => []],
            ],
        ])
        ->assertOk();

    expect($first->json('results.0.uuid'))->toBe($pingUuid)
        ->and($first->json('results.0.status'))->toBe('applied')
        ->and($first->json('results.0.data.pong'))->toBeTrue()
        ->and($first->json('results.1.status'))->toBe('applied')
        ->and($first->json('results.1.data.count'))->toBe(1)
        ->and($first->json('results.2.status'))->toBe('rejected')
        ->and($first->json('results.2.reason'))->toContain('Unsupported command type')
        ->and($executions)->toBe(1)
        ->and(IdempotencyKey::query()->where('key', $unknownUuid)->exists())->toBeFalse();

    $retry = $this->actingAs($user, 'sanctum')
        ->postJson('/api/field/v1/sync', [
            'commands' => [
                ['uuid' => $counterUuid, 'type' => 'test.counter', 'payload' => ['tag' => 'a']],
            ],
        ])
        ->assertOk();

    expect($retry->json('results.0.status'))->toBe('duplicate')
        ->and($retry->json('results.0.data.count'))->toBe(1)
        ->and($executions)->toBe(1);

    $hijack = $this->actingAs($otherUser, 'sanctum')
        ->postJson('/api/field/v1/sync', [
            'commands' => [
                ['uuid' => $counterUuid, 'type' => 'test.counter', 'payload' => ['tag' => 'b']],
            ],
        ])
        ->assertOk();

    expect($hijack->json('results.0.status'))->toBe('rejected')
        ->and($hijack->json('results.0.reason'))->toContain('another user');
});

it('replays responses via the idempotent middleware when Idempotency-Key header is retried', function (): void {
    $user = User::factory()->create();
    $hits = 0;

    Route::middleware(['auth:sanctum', 'idempotent:test.http'])
        ->post('/api/field/v1/_test-idempotent', function () use (&$hits) {
            $hits++;

            return response()->json(['hit' => $hits], 201);
        });

    $key = (string) Str::uuid();

    $this->actingAs($user, 'sanctum')
        ->withHeader('Idempotency-Key', 'not-a-uuid')
        ->postJson('/api/field/v1/_test-idempotent')
        ->assertUnprocessable();

    $first = $this->actingAs($user, 'sanctum')
        ->withHeader('Idempotency-Key', $key)
        ->postJson('/api/field/v1/_test-idempotent')
        ->assertCreated();

    $second = $this->actingAs($user, 'sanctum')
        ->withHeader('Idempotency-Key', $key)
        ->postJson('/api/field/v1/_test-idempotent')
        ->assertCreated()
        ->assertHeader('X-Idempotent-Replay', 'true');

    expect($first->json('hit'))->toBe(1)
        ->and($second->json('hit'))->toBe(1)
        ->and($hits)->toBe(1);
});
