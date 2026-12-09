<?php

namespace App\Models\SuperAdmin;

use App\Models\Company;
use App\Models\Concerns\CompanyScoped;
use App\Models\SuperAdmin\Concerns\UsesSuperAdminConnection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class XTenantBranding extends Model
{
    use CompanyScoped;
    use UsesSuperAdminConnection;

    protected $table = 'x_tenant_branding';

    protected $fillable = [
        'company_id',
        'display_name',
        'tagline',
        'logo_path',
        'primary_color',
        'accent_color',
        'footer_text',
        'updated_by',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
