<?php

namespace App\Models\SuperAdmin;

use App\Models\Company;
use App\Models\Concerns\CompanyScoped;
use App\Models\SuperAdmin\Concerns\UsesSuperAdminConnection;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class XProductControl extends Model
{
    use CompanyScoped;
    use UsesSuperAdminConnection;

    protected $table = 'x_product_controls';

    protected $fillable = [
        'company_id',
        'allow_company_create',
        'allow_company_edit',
        'allow_company_delete',
        'allow_custom_products',
        'require_barcode',
        'require_category',
        'sku_prefix',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'allow_company_create' => 'boolean',
            'allow_company_edit' => 'boolean',
            'allow_company_delete' => 'boolean',
            'allow_custom_products' => 'boolean',
            'require_barcode' => 'boolean',
            'require_category' => 'boolean',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
