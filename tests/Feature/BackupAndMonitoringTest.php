<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('health endpoint returns ok with database, disk, and failed_jobs metrics', function (): void {
    $response = $this->getJson('/api/health');

    $response->assertOk()
        ->assertJsonPath('status', 'ok')
        ->assertJsonPath('database', 'ok')
        ->assertJsonPath('failed_jobs_count', 0);

    expect($response->json('disk_free_mb'))->toBeInt()->toBeGreaterThan(0);
});

test('backup, quarterly restore drill scripts, and OPERATIONS.md exist with required controls', function (): void {
    $backup = (string) file_get_contents(base_path('scripts/backup-nightly.sh'));
    expect($backup)->toContain('aes-256-cbc')
        ->toContain('mtime +30')
        ->toContain('mtime +365')
        ->toContain('rclone sync');

    $drill = (string) file_get_contents(base_path('scripts/restore-drill.sh'));
    expect($drill)->toContain('ledger:verify')
        ->toContain('journal_lines');

    $ops = (string) file_get_contents(base_path('docs/OPERATIONS.md'));
    expect($ops)->toContain('4 hours')
        ->toContain('/api/health')
        ->toContain('Quarterly Restore Drill');
});
