<?php

/*
Copyright (c) 2026 Vishnupriyan R.
All Rights Reserved.
Developer: Vishnupriyan R
Website: https://vishnupriyanweb.free.nf/
Email: vishnupriyanrenganathan@gmail.com
Mobile: +91 9629760070
Unauthorized copying, redistribution, modification,
or commercial exploitation without written permission
is prohibited, except where permitted by applicable law.
*/

namespace App\Support\Controls;

use App\Models\Attachment;
use App\Models\User;
use App\Support\SuperAdmin\UsageMeterService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Single service for attaching and detaching supporting files across modules
 * (PLAN §2.1 "Attach & Drop Support"). Files are stored on a private disk and
 * DB metadata is soft-deleted on detach so audit history is preserved and no
 * silent overwrites or orphan blobs occur.
 */
class AttachmentService
{
    public const MAX_SIZE_BYTES = 10485760; // 10 MB

    /** @var array<int, string> */
    public const ALLOWED_MIMES = [
        'application/pdf',
        'image/jpeg',
        'image/png',
        'image/webp',
        'text/plain',
        'text/csv',
        'application/vnd.ms-excel',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    ];

    /**
     * Store a file on disk and attach its metadata row to `$target`.
     *
     * @throws AttachmentException
     */
    public function attach(
        Model $target,
        UploadedFile $file,
        User $actor,
        ?string $category = null,
        ?string $caption = null,
        string $disk = 'local',
    ): Attachment {
        $companyId = (int) $target->getAttribute('company_id');

        if ($companyId <= 0) {
            throw new AttachmentException('Cannot attach a file to a record without a company.');
        }

        if (! $file->isValid()) {
            throw new AttachmentException('The uploaded file could not be read.');
        }

        $size = (int) $file->getSize();
        if ($size <= 0 || $size > self::MAX_SIZE_BYTES) {
            throw new AttachmentException('File size must be between 1 byte and 10 MB.');
        }

        $mime = (string) ($file->getMimeType() ?: $file->getClientMimeType());
        if (! in_array($mime, self::ALLOWED_MIMES, true)) {
            throw new AttachmentException("Unsupported file type '{$mime}'. Allowed: PDF, JPG, PNG, WebP, TXT, CSV, XLS/XLSX.");
        }

        $morphKey = $target->getMorphClass();
        $ext = strtolower($file->getClientOriginalExtension() ?: ($file->guessExtension() ?: 'bin'));
        $directory = "attachments/{$companyId}/{$morphKey}/{$target->getKey()}";
        $filename = Str::uuid()->toString().'.'.$ext;

        $storedPath = Storage::disk($disk)->putFileAs($directory, $file, $filename);

        if ($storedPath === false) {
            throw new AttachmentException('Could not save the file to storage.');
        }

        try {
            $attachment = DB::transaction(function () use ($target, $companyId, $morphKey, $disk, $storedPath, $file, $mime, $size, $category, $caption, $actor): Attachment {
                return Attachment::create([
                    'company_id' => $companyId,
                    'attachable_type' => $morphKey,
                    'attachable_id' => $target->getKey(),
                    'disk' => $disk,
                    'path' => $storedPath,
                    'original_name' => Str::limit($file->getClientOriginalName(), 250, ''),
                    'mime_type' => $mime,
                    'size_bytes' => $size,
                    'category' => $category !== null && trim($category) !== '' ? trim($category) : null,
                    'caption' => $caption !== null && trim($caption) !== '' ? trim($caption) : null,
                    'uploaded_by' => $actor->id,
                ]);
            });

            // Phase 28.2 — advisory metering only (never gates the upload).
            app(UsageMeterService::class)->increment(
                $companyId,
                UsageMeterService::METRIC_ATTACHMENTS_MB,
                max(1, (int) ceil($size / 1048576)),
            );

            return $attachment;
        } catch (Throwable $exception) {
            Storage::disk($disk)->delete($storedPath);

            throw $exception;
        }
    }

    /**
     * Soft-detach an attachment so audit history stays intact.
     */
    public function detach(Attachment $attachment): void
    {
        $attachment->delete();
    }
}
