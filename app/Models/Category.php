<?php

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Category extends Model
{
    use CompanyScoped;

    protected $fillable = [
        'company_id',
        'product_type_id',
        'parent_id',
        'name',
        'code',
        'description',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'product_type_id' => 'integer',
            'parent_id' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function productType(): BelongsTo
    {
        return $this->belongsTo(ProductType::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(Category::class, 'parent_id');
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    /** Root categories are the ones the tree is built from. */
    public function scopeRoots($query)
    {
        return $query->whereNull('parent_id');
    }

    public function hasChildren(): bool
    {
        return $this->children()->exists() || $this->products()->exists();
    }

    /** "Fibre → Cotton → Combed" — breadcrumb for pickers and reports. */
    public function path(): string
    {
        $names = [$this->name];
        $parent = $this->parent;

        while ($parent !== null) {
            array_unshift($names, $parent->name);
            $parent = $parent->parent;
        }

        return implode(' → ', $names);
    }
}
