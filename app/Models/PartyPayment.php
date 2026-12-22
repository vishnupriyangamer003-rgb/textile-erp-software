<?php

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PartyPayment extends Model
{
    use CompanyScoped;

    public const TYPE_RECEIPT = 'receipt';

    public const TYPE_PAYOUT = 'payout';

    public const MODES = ['cash', 'bank', 'upi', 'cheque', 'neft'];

    protected $fillable = [
        'company_id',
        'payment_type',
        'payment_number',
        'payment_date',
        'customer_id',
        'supplier_id',
        'invoice_id',
        'amount',
        'mode',
        'reference',
        'notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'payment_date' => 'date',
            'amount' => 'decimal:2',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
