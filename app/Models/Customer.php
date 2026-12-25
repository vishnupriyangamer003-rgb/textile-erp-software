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
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Customer extends Model
{
    use CompanyScoped;
    use SoftDeletes;

    protected $fillable = [
        'company_id',
        'code',
        'name',
        'contact_person',
        'phone',
        'email',
        'address',
        'city',
        'state',
        'pincode',
        'country',
        'tax_number',
        'notes',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** Sales orders (M7). */
    public function salesOrders(): HasMany
    {
        return $this->hasMany(SalesOrder::class);
    }

    /**
     * True once orders reference this customer — delete blocked, deactivate instead.
     * Inert until M8 lands: `SalesOrder` does not exist yet, so the guard stays
     * `false` and the delete succeeds (asserted by CustomerMasterTest).
     */
    public function hasChildren(): bool
    {
        return class_exists(SalesOrder::class) && $this->salesOrders()->exists();
    }

    /** One-line address for pickers and documents. */
    public function addressLine(): string
    {
        return collect([$this->address, $this->city, $this->state, $this->pincode, $this->country])
            ->filter()
            ->implode(', ');
    }
}
