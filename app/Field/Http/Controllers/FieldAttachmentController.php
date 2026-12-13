<?php

namespace App\Field\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Core\Services\AttachmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

class FieldAttachmentController extends Controller
{
    public function __construct(private readonly AttachmentService $attachments) {}

    public function store(Request $request): JsonResponse
    {
        /** @var array{attachable_type: string, attachable_id: int, branch_id?: int|null} $validated */
        $validated = $request->validate([
            'file' => ['required', 'file', 'max:10240', 'mimetypes:'.implode(',', AttachmentService::ALLOWED_MIMES)],
            'attachable_type' => ['required', 'string', 'max:160'],
            'attachable_id' => ['required', 'integer', 'min:1'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
        ]);

        /** @var UploadedFile $file */
        $file = $request->file('file');

        /** @var User $user */
        $user = $request->user();

        $attachment = $this->attachments->store(
            file: $file,
            attachableType: $validated['attachable_type'],
            attachableId: (int) $validated['attachable_id'],
            branchId: isset($validated['branch_id']) ? (int) $validated['branch_id'] : null,
            uploader: $user,
        );

        return response()->json([
            'attachment' => [
                'id' => $attachment->id,
                'path' => $attachment->path,
                'thumbnail_path' => $attachment->thumbnail_path,
                'mime_type' => $attachment->mime_type,
                'size_bytes' => $attachment->size_bytes,
                'original_name' => $attachment->original_name,
            ],
        ], 201);
    }
}
