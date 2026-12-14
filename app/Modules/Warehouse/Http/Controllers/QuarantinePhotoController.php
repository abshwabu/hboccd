<?php

namespace App\Modules\Warehouse\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Core\Contracts\AccessServiceContract;
use App\Modules\Core\Contracts\AttachmentServiceContract;
use App\Modules\Warehouse\Models\QuarantineCase;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

class QuarantinePhotoController extends Controller
{
    public function __construct(
        private readonly AccessServiceContract $access,
        private readonly AttachmentServiceContract $attachments,
    ) {}

    public function store(Request $request, int $caseId): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var QuarantineCase $case */
        $case = QuarantineCase::withoutGlobalScopes()->findOrFail($caseId);

        if (! $this->access->can($user, 'warehouse.stock.view', $case->branch_id)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $request->validate([
            'file' => ['required', 'file', 'image', 'max:10240'],
        ]);

        /** @var UploadedFile $file */
        $file = $request->file('file');

        $attachment = $this->attachments->store(
            file: $file,
            attachableType: $case->getMorphClass(),
            attachableId: $case->id,
            branchId: $case->branch_id,
            uploader: $user,
        );

        return response()->json([
            'data' => [
                'attachment_id' => (int) $attachment->getKey(),
                'quarantine_case_id' => $case->id,
            ],
        ], 201);
    }
}
