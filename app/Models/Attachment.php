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

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Attachment extends Model
{
    use CompanyScoped;
    use SoftDeletes;

    public const CATEGORY_TEST_CERTIFICATE = 'test_certificate';

    public const CATEGORY_DEFECT_PHOTO = 'defect_photo';

    public const CATEGORY_SPEC_SHEET = 'spec_sheet';

    public const CATEGORY_DOCUMENT = 'document';

    public const CATEGORY_CUSTOMER_PO = 'customer_po';

    public const CATEGORY_DISPATCH_DOC = 'dispatch_doc';

    /** @var array<string, string> */
    public const CATEGORIES = [
        self::CATEGORY_TEST_CERTIFICATE => 'Test certificate',
        self::CATEGORY_DEFECT_PHOTO => 'Defect photo',
        self::CATEGORY_SPEC_SHEET => 'Spec sheet',
        self::CATEGORY_DOCUMENT => 'Supporting document',
        self::CATEGORY_CUSTOMER_PO => 'Customer PO',
        self::CATEGORY_DISPATCH_DOC => 'Dispatch challan / note',
    ];

    protected $fillable = [
        'company_id',
        'attachable_type',
        'attachable_id',
        'disk',
        'path',
        'original_name',
        'mime_type',
        'size_bytes',
        'category',
        'caption',
        'uploaded_by',
    ];

    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function attachable(): MorphTo
    {
        return $this->morphTo();
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function isImage(): bool
    {
        return str_starts_with((string) $this->mime_type, 'image/');
    }

    public function humanSize(): string
    {
        $bytes = (int) $this->size_bytes;

        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 1).' MB';
        }

        if ($bytes >= 1024) {
            return number_format($bytes / 1024, 1).' KB';
        }

        return $bytes.' B';
    }
}
