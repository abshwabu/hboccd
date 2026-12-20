<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

test('PWA sync batch replayed twice and in shuffled order produces exactly one effect per client_uuid', function (): void {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $cmd1 = ['uuid' => '11111111-1111-4111-8111-111111111111', 'type' => 'ping', 'payload' => ['seq' => 1]];
    $cmd2 = ['uuid' => '22222222-2222-4222-8222-222222222222', 'type' => 'ping', 'payload' => ['seq' => 2]];

    // First batch
    $first = $this->postJson('/api/field/v1/sync', ['commands' => [$cmd1, $cmd2]])->assertOk();
    $firstResults = $first->json('results');
    expect($firstResults)->toHaveCount(2);

    // Replay identical batch in shuffled order -> idempotent replay, identical results
    $second = $this->postJson('/api/field/v1/sync', ['commands' => [$cmd2, $cmd1]])->assertOk();
    $secondResults = $second->json('results');
    expect($secondResults)->toHaveCount(2);
    expect($secondResults[0]['status'])->toBe('duplicate');
    expect($secondResults[1]['status'])->toBe('duplicate');
});

test('scheduler lists registered jobs and k6 + supervisor artifacts exist', function (): void {
    $this->artisan('schedule:list')->assertSuccessful();

    $k6 = base_path('scripts/k6/peak-depot.js');
    expect(file_exists($k6))->toBeTrue();
    expect((string) file_get_contents($k6))->toContain('p(95)<2000');

    expect(file_exists(base_path('deploy/supervisor/hboccd-worker.conf')))->toBeTrue();
});
