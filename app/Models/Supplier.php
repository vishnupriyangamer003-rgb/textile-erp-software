<?php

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

    /**
     * True once orders reference this supplier — delete blocked, deactivate instead.
     * Inert until M5 lands: `PurchaseOrder` does not exist yet, so the guard
     * stays `false` and the delete succeeds (asserted by SupplierMasterTest).
     */
    public function hasChildren(): bool
    {
        return class_exists(PurchaseOrder::class) && $this->purchaseOrders()->exists();
    }

    /** One-line address for pickers and documents. */
    public function addressLine(): string
    {
        return collect([$this->address, $this->city, $this->state, $this->pincode, $this->country])
            ->filter()
            ->implode(', ');
    }
}
