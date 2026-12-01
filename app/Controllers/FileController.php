<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\FileResponse;
use App\Core\HttpException;
use App\Core\Logger;
use App\Core\Response;
use App\Models\Assignment;
use App\Models\AssignmentFile;
use App\Policies\AssignmentPolicy;
use App\Services\FileStorage;

/**
 * /skedari/{lloji}/{id} — private files, streamed only after the same policy
 * check as the page they belong to. Someone else's file is a 404, exactly
 * like a file that does not exist.
 *
 *   /skedari/detyre/12   material attached to an assignment
 */
final class FileController extends PortalController
{
    /** GET /skedari/{type}/{id} */
    public function download(string $type, int $id): Response
    {
        return match ($type) {
            'detyre' => $this->assignmentFile($id),
            default  => throw new HttpException(404),
        };
    }

    private function assignmentFile(int $id): Response
    {
        $file = AssignmentFile::find($id);
        $assignment = $file !== null ? Assignment::find((int) $file['assignment_id']) : null;
        AssignmentPolicy::authorize(AssignmentPolicy::views($this->user(), $assignment));

        return $this->stream('assignments', $file);
    }

    private function stream(string $area, array $file): Response
    {
        if (!FileStorage::exists($area, $file['stored_name'])) {
            Logger::warning('A stored file is missing on disk.', ['area' => $area, 'id' => $file['id']]);
            throw new HttpException(404);
        }

        return new FileResponse(FileStorage::path($area, $file['stored_name']), $file['original_name'], $file['mime_type']);
    }
}
