<?php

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
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
