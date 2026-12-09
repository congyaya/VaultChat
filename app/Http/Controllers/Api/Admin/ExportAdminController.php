<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\ExportRequest;
use App\Services\Admin\ExportService;
use Illuminate\Http\JsonResponse;

// Legal-hold conversation export (password-protected ZIP + SHA-256 checksum).
class ExportAdminController extends Controller
{
    public function __construct(private readonly ExportService $exports) {}

    public function store(ExportRequest $request): JsonResponse
    {
        $result = $this->exports->run($request->user(), $request->validated());
        $export = $result['export'];

        return $this->ok([
            'export_id' => $export->id,
            'status' => $export->status,
            'message_count' => $export->message_count,
            'checksum_sha256' => $export->checksum_sha256,
            'file_path' => $export->file_path,
            // The archive password is returned exactly once and never stored in clear.
            'archive_password' => $result['password'],
        ], 'Export created.', 201);
    }
}
