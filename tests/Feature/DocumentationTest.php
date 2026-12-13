<?php

it('provides README.md with quick setup, docs/ARCHITECTURE.md, and docs/DECISIONS.md with all seeded decisions and assumptions', function (): void {
    $readme = (string) file_get_contents(base_path('README.md'));
    $architecture = (string) file_get_contents(base_path('docs/ARCHITECTURE.md'));
    $decisions = (string) file_get_contents(base_path('docs/DECISIONS.md'));

    expect($readme)->toContain('Quick Setup (5 Commands)')
        ->and($readme)->toContain('docs/ARCHITECTURE.md')
        ->and($readme)->toContain('docs/DECISIONS.md');

    foreach (['Modular Monolith', 'Contracts', 'Domain Events', 'Offline Sync', 'IdempotencyService'] as $section) {
        expect($architecture)->toContain($section);
    }

    foreach (['D1', 'D2', 'D4', 'D11', 'D13', 'D16', 'D19'] as $decision) {
        expect($decisions)->toContain("**{$decision} ");
    }

    foreach (['A1', 'A2', 'A4', 'A5', 'A7', 'A8', 'A12'] as $assumption) {
        expect($decisions)->toContain("**{$assumption} ");
    }
});
