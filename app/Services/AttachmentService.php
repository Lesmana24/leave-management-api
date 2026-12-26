<?php

namespace App\Services;

use App\Models\LeaveRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class AttachmentService
{
    public function diskName(): string
    {
        return (string) config('leave.attachment.disk', 'private_attachments');
    }

    /**
     * @return array{path: string, original_name: string, mime: string, size: int}
     */
    public function store(UploadedFile $file): array
    {
        $extension = strtolower($file->getClientOriginalExtension() ?: $file->guessExtension() ?: 'bin');
        $filename = Str::uuid()->toString().'.'.$extension;
        $storedPath = $file->storeAs('', $filename, $this->diskName());

        return [
            'path' => $storedPath,
            'original_name' => $file->getClientOriginalName(),
            'mime' => $file->getMimeType() ?: 'application/octet-stream',
            'size' => (int) $file->getSize(),
        ];
    }

    public function delete(?string $path): void
    {
        if ($path === null || $path === '') {
            return;
        }

        $disk = Storage::disk($this->diskName());

        if ($disk->exists($path)) {
            $disk->delete($path);
        }
    }

    public function streamDownload(LeaveRequest $leaveRequest): StreamedResponse
    {
        $disk = Storage::disk($this->diskName());

        if (! $disk->exists($leaveRequest->attachment_path)) {
            throw new NotFoundHttpException('Attachment file not found.');
        }

        $safeFilename = str_replace(['"', "\r", "\n", '/', '\\'], '_', $leaveRequest->attachment_original_name);

        return $disk->download(
            $leaveRequest->attachment_path,
            $safeFilename,
            [
                'Content-Type' => $leaveRequest->attachment_mime,
                'X-Content-Type-Options' => 'nosniff',
            ],
        );
    }
}
