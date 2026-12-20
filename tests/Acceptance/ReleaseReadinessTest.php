<?php

test('all UAT scripts, release checklist, changelog, and shell scripts are present and syntax-valid', function (): void {
    $requiredFiles = [
        'CHANGELOG.md',
        'docs/RELEASE_CHECKLIST.md',
        'docs/OPERATIONS.md',
        'docs/GO_LIVE.md',
        'docs/uat/storekeeper.md',
        'docs/uat/cashier.md',
        'docs/uat/salesman.md',
        'docs/uat/supervisor.md',
        'docs/uat/finance.md',
        'docs/uat/hr.md',
        'docs/uat/owner.md',
        'docs/uat/defects-log.md',
        'scripts/k6/peak-depot.js',
        'scripts/backup-nightly.sh',
        'scripts/restore-drill.sh',
        'scripts/cutover-rollback.sh',
        'deploy/supervisor/hboccd-worker.conf',
    ];

    foreach ($requiredFiles as $file) {
        expect(file_exists(base_path($file)))->toBeTrue("Missing release artifact: {$file}");
    }

    // Verify bash syntax on all operational shell scripts
    foreach (['scripts/backup-nightly.sh', 'scripts/restore-drill.sh', 'scripts/cutover-rollback.sh'] as $script) {
        $output = [];
        $code = 0;
        exec('bash -n '.escapeshellarg(base_path($script)).' 2>&1', $output, $code);
        expect($code)->toBe(0, "Shell syntax error in {$script}: ".implode("\n", $output));
    }
});
