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

    /**
     * Ids of every category below this one (cycle guard for re-parenting).
     * Iterative on purpose: a deep tree must not recurse per level.
     *
     * @return array<int, int>
     */
    public function descendantIds(): array
    {
        $ids = [];
        $frontier = [$this->id];

        while ($frontier !== []) {
            $children = static::query()
                ->whereIn('parent_id', $frontier)
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->diff($ids)
                ->reject(fn (int $id) => $id === $this->id)
                ->values()
                ->all();

            if ($children === []) {
                break;
            }

            $ids = array_merge($ids, $children);
            $frontier = $children;
        }

        return $ids;
    }

    /** "Fibre → Cotton → Combed" — breadcrumb for pickers and reports. */
    public function path(): string
    {
        $names = [$this->name];
        $seen = [$this->id => true];
        $parent = $this->parent;

        while ($parent !== null && ! isset($seen[$parent->id])) {
            $seen[$parent->id] = true;
            array_unshift($names, $parent->name);
            $parent = $parent->parent;
        }

        return implode(' → ', $names);
    }

    /**
     * Build `id => "Root → Child → Leaf"` for every category in a company in
     * one query so lists and pickers avoid N+1 lazy loading on deep trees.
     *
     * @return array<int, string>
     */
    public static function pathMapForCompany(?int $companyId): array
    {
        $all = static::query()
            ->forCompany($companyId)
            ->get(['id', 'parent_id', 'name'])
            ->keyBy('id');

        $paths = [];

        foreach ($all as $id => $row) {
            $names = [$row->name];
            $seen = [$id => true];
            $parentId = $row->parent_id;

            while ($parentId !== null && $all->has($parentId) && ! isset($seen[$parentId])) {
                $seen[$parentId] = true;
                $parent = $all->get($parentId);
                array_unshift($names, $parent->name);
                $parentId = $parent->parent_id;
            }

            $paths[$id] = implode(' → ', $names);
        }

        return $paths;
    }
}
