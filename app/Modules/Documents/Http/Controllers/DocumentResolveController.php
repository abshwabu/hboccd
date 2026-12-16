<?php

namespace App\Modules\Documents\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Documents\Models\PrintLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DocumentResolveController extends Controller
{
    public function __construct(
        private readonly AccessServiceContract $access,
    ) {}

    /**
     * Permission-checked deep-link endpoint encoded in every printable document's QR code.
     */
    public function show(Request $request, string $type, int $id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! $this->access->can($user, 'reporting.reports.view')) {
            abort(403, 'You do not have permission to view this document.');
        }

        $logs = PrintLog::query()
            ->where('document_id', $id)
            ->orderByDesc('copy_number')
            ->get();

        return response()->json([
            'document_type' => $type,
            'document_id' => $id,
            'print_count' => $logs->count(),
            'last_printed_at' => $logs->first()?->printed_at->toIso8601String(),
        ]);
    }
}
