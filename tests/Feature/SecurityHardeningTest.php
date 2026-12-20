<?php

use App\Models\User;
use App\Modules\Core\Database\Seeders\BranchSeeder;
use App\Modules\Core\Database\Seeders\RolesAndPermissionsSeeder;
use App\Modules\Core\Models\AuditLog;
use App\Modules\Core\Models\Branch;
use App\Support\Exceptions\ImmutableDocumentException;
use App\Support\Security\UploadValidator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed([BranchSeeder::class, RolesAndPermissionsSeeder::class]);
});

test('automated route sweep denies unauthenticated access on all protected API and document routes', function (): void {
    $checked = 0;

    foreach (Route::getRoutes() as $route) {
        $uri = $route->uri();
        $middleware = $route->gatherMiddleware();

        if (str_starts_with($uri, 'api/field/v1/') && in_array('auth:sanctum', $middleware, true)) {
            $method = in_array('GET', $route->methods(), true) ? 'GET' : 'POST';
            $testUri = preg_replace('/\{[^}]+\}/', '1', $uri) ?? $uri;
            $response = $this->json($method, '/'.$testUri);
            expect($response->status())->toBe(401, "Route [{$method} /{$uri}] must reject unauthenticated requests.");
            $checked++;
        }
    }

    expect($checked)->toBeGreaterThan(0);

    // Unprivileged user receives 403 on permission-protected document deep-link
    $unprivileged = User::factory()->create();
    $this->actingAs($unprivileged)->getJson('/admin/documents/sales-invoice/1')->assertForbidden();
});

test('security headers and httpOnly session cookie controls are enforced', function (): void {
    $response = $this->get('/');

    $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
    $response->assertHeader('X-Content-Type-Options', 'nosniff');
    $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    expect($response->headers->get('Content-Security-Policy'))->toContain("default-src 'self'");
    expect(config('session.http_only'))->toBeTrue();
});

test('strict upload validator rejects PHP/executable payloads and accepts clean PDFs/images', function (): void {
    /** @var UploadValidator $validator */
    $validator = app(UploadValidator::class);

    $phpFile = UploadedFile::fake()->createWithContent('shell.php', '<?php system("id"); ?>');
    expect(fn () => $validator->assertValid($phpFile))->toThrow(DomainException::class);

    $disguisedPhp = UploadedFile::fake()->createWithContent('fake.jpg', '<?php echo "evil"; ?>');
    expect(fn () => $validator->assertValid($disguisedPhp))->toThrow(DomainException::class);

    $cleanPdf = UploadedFile::fake()->createWithContent('receipt.pdf', '%PDF-1.4 clean receipt content');
    $validator->assertValid($cleanPdf);
    expect(true)->toBeTrue();
});

test('audit_logs table is strictly append-only and records Auditable mutations', function (): void {
    $branch = Branch::query()->where('code', 'SHA')->firstOrFail();
    $branch->update(['name' => 'Shashemene Main']);

    /** @var AuditLog|null $log */
    $log = AuditLog::query()->latest('id')->first();
    expect($log)->not->toBeNull();
    expect(fn () => $log?->update(['action' => 'tampered']))->toThrow(ImmutableDocumentException::class);
    expect(fn () => $log?->delete())->toThrow(ImmutableDocumentException::class);
});
