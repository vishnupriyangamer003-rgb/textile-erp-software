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

class Supplier extends Model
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
        'payment_terms',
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

    /** Purchase orders (M5). Kept as a plain relation name from day one. */
    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class);
    }

    /** Goods receipts (M5), including standalone GRNs without a PO. */
    public function goodsReceipts(): HasMany
    {
        return $this->hasMany(GoodsReceipt::class);
    }

    /**
     * True once purchase orders or goods receipts reference this supplier —
     * delete is blocked so historical documents stay intact; deactivate instead.
     */
    public function hasChildren(): bool
    {
        return (class_exists(PurchaseOrder::class) && $this->purchaseOrders()->exists())
            || (class_exists(GoodsReceipt::class) && $this->goodsReceipts()->exists());
    }

    /** One-line address for pickers and documents. */
    public function addressLine(): string
    {
        return collect([$this->address, $this->city, $this->state, $this->pincode, $this->country])
            ->filter()
            ->implode(', ');
    }
}
