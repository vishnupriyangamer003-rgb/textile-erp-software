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

namespace App\Models\SuperAdmin;

use App\Models\Company;
use App\Models\Concerns\CompanyScoped;
use App\Models\SuperAdmin\Concerns\UsesSuperAdminConnection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class XDashboardWidget extends Model
{
    use CompanyScoped;
    use UsesSuperAdminConnection;

    public const TONES = ['info', 'success', 'warning', 'brand'];

    /** Phase 29 — dashboard layout builder areas. */
    public const AREAS = ['kpi', 'widget'];

    protected $table = 'x_dashboard_widgets';

    protected $fillable = [
        'company_id',
        'title',
        'body',
        'tone',
        'link_label',
        'link_url',
        'sort_order',
        'is_active',
        'is_visible',
        'column_span',
        'area',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active' => 'boolean',
            'is_visible' => 'boolean',
            'column_span' => 'integer',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
