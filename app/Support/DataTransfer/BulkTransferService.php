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

namespace App\Support\DataTransfer;

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductType;
use App\Models\Staff;
use App\Models\Supplier;
use App\Models\User;
use App\Support\SuperAdmin\SuperAdminControlResolver;
use App\Support\SuperAdmin\SuperAdminException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BulkTransferService
{
    public const ENTITIES = [
        'products' => [
            'label' => 'Products',
            'description' => 'Bulk upload or export products with type, category, code, barcode, and description.',
            'headers' => ['code', 'name', 'product_type_code', 'category_code', 'barcode', 'description', 'is_active'],
            'sample' => ['POP-101', 'Combed Poplin 40s', 'FAB', 'POP', '890100000101', 'Mercerized 40s cotton poplin', '1'],
        ],
        'suppliers' => [
            'label' => 'Suppliers',
            'description' => 'Bulk upload or export yarn, fabric, dye, and spare-parts suppliers.',
            'headers' => ['code', 'name', 'contact_person', 'phone', 'email', 'city', 'state', 'tax_number', 'is_active'],
            'sample' => ['SUP-101', 'Kaveri Yarns Pvt Ltd', 'Ramesh Kumar', '9876543210', 'sales@kaveriyarns.test', 'Tiruppur', 'Tamil Nadu', '33AAACW1234F1Z5', '1'],
        ],
        'customers' => [
            'label' => 'Customers',
            'description' => 'Bulk upload or export garment buyers, wholesalers, and export accounts.',
            'headers' => ['code', 'name', 'contact_person', 'phone', 'email', 'city', 'state', 'tax_number', 'is_active'],
            'sample' => ['CUS-101', 'Anand Apparels', 'Priya Nair', '9845012345', 'orders@anandapparels.test', 'Bengaluru', 'Karnataka', '29AABCU9603R1ZM', '1'],
        ],
        'categories' => [
            'label' => 'Categories',
            'description' => 'Bulk upload or export product categories linked to a product type code.',
            'headers' => ['code', 'name', 'product_type_code', 'is_active'],
            'sample' => ['CAT-POP', 'Poplin Fabrics', 'FAB', '1'],
        ],
        'staff' => [
            'label' => 'Staff',
            'description' => 'Bulk upload or export mill employees with designation, phone, and default salary.',
            'headers' => ['code', 'name', 'phone', 'designation', 'join_date', 'default_basic', 'default_allowances', 'is_active'],
            'sample' => ['EMP-101', 'Karthik Raja', '9894011223', 'Loom Operator', '2026-01-15', '18000.00', '2500.00', '1'],
        ],
    ];

    public function __construct(
        private readonly SpreadsheetWriter $writer,
        private readonly SpreadsheetReader $reader,
        private readonly SuperAdminControlResolver $controlResolver,
    ) {}

    public function downloadTemplate(string $entity, string $format = 'xlsx'): StreamedResponse|BinaryFileResponse
    {
        $meta = $this->entityMeta($entity);

        return $this->writer->download("{$entity}-template", $meta['headers'], [$meta['sample']], $format);
    }

    public function export(int $companyId, string $entity, string $format = 'xlsx'): StreamedResponse|BinaryFileResponse
    {
        $meta = $this->entityMeta($entity);
        $rows = match ($entity) {
            'products' => Product::query()
                ->forCompany($companyId)
                ->with(['productType', 'category'])
                ->orderBy('code')
                ->get()
                ->map(fn (Product $p): array => [
                    $p->code,
                    $p->name,
                    $p->productType?->code ?? '',
                    $p->category?->code ?? '',
                    $p->barcode ?? '',
                    $p->description ?? '',
                    $p->is_active ? '1' : '0',
                ])
                ->all(),
            'suppliers' => Supplier::query()
                ->forCompany($companyId)
                ->orderBy('code')
                ->get()
                ->map(fn (Supplier $s): array => [
                    $s->code, $s->name, $s->contact_person ?? '', $s->phone ?? '',
                    $s->email ?? '', $s->city ?? '', $s->state ?? '', $s->tax_number ?? '',
                    $s->is_active ? '1' : '0',
                ])
                ->all(),
            'customers' => Customer::query()
                ->forCompany($companyId)
                ->orderBy('code')
                ->get()
                ->map(fn (Customer $c): array => [
                    $c->code, $c->name, $c->contact_person ?? '', $c->phone ?? '',
                    $c->email ?? '', $c->city ?? '', $c->state ?? '', $c->tax_number ?? '',
                    $c->is_active ? '1' : '0',
                ])
                ->all(),
            'categories' => Category::query()
                ->forCompany($companyId)
                ->with('productType')
                ->orderBy('code')
                ->get()
                ->map(fn (Category $c): array => [
                    $c->code, $c->name, $c->productType?->code ?? '', $c->is_active ? '1' : '0',
                ])
                ->all(),
            'staff' => Staff::query()
                ->forCompany($companyId)
                ->orderBy('code')
                ->get()
                ->map(fn (Staff $s): array => [
                    $s->code, $s->name, $s->phone ?? '', $s->designation ?? '',
                    $s->join_date?->toDateString() ?? '', (string) $s->default_basic,
                    (string) $s->default_allowances, $s->is_active ? '1' : '0',
                ])
                ->all(),
        };

        return $this->writer->download("{$entity}-export", $meta['headers'], $rows, $format);
    }

    /**
     * @return array{created: int, updated: int, errors: list<string>}
     */
    public function import(int $companyId, string $entity, UploadedFile $file, User $actor): array
    {
        $this->entityMeta($entity);
        $records = $this->reader->read($file->getRealPath(), $file->getClientOriginalExtension());

        if ($records === []) {
            return ['created' => 0, 'updated' => 0, 'errors' => ['No data rows were found in the uploaded file.']];
        }

        $created = 0;
        $updated = 0;
        $errors = [];

        DB::transaction(function () use ($companyId, $entity, $records, &$created, &$updated, &$errors): void {
            foreach ($records as $index => $row) {
                $rowNum = $index + 2;
                try {
                    $wasCreated = match ($entity) {
                        'products' => $this->upsertProduct($companyId, $row),
                        'suppliers' => $this->upsertSupplier($companyId, $row),
                        'customers' => $this->upsertCustomer($companyId, $row),
                        'categories' => $this->upsertCategory($companyId, $row),
                        'staff' => $this->upsertStaff($companyId, $row),
                    };
                    $wasCreated ? $created++ : $updated++;
                } catch (\Throwable $e) {
                    $errors[] = "Row {$rowNum}: {$e->getMessage()}";
                }
            }
        });

        AuditLog::query()->create([
            'company_id' => $companyId,
            'user_id' => $actor->id,
            'action' => 'bulk_import',
            'auditable_type' => $entity,
            'auditable_id' => 0,
            'changed' => ['created' => $created, 'updated' => $updated, 'errors' => count($errors)],
        ]);

        return ['created' => $created, 'updated' => $updated, 'errors' => $errors];
    }

    /**
     * @param  array<string, string>  $row
     */
    private function upsertProduct(int $companyId, array $row): bool
    {
        $code = strtoupper(trim($row['code'] ?? ''));
        $name = trim($row['name'] ?? '');
        $typeCode = strtoupper(trim($row['product_type_code'] ?? ''));

        if ($code === '' || $name === '' || $typeCode === '') {
            throw new \InvalidArgumentException('code, name, and product_type_code are required.');
        }

        $controls = $this->controlResolver->productControlsFor($companyId);
        $existing = Product::query()->forCompany($companyId)->where('code', $code)->first();

        if ($existing === null && ! $controls['allow_company_create']) {
            throw new SuperAdminException('Product creation is disabled by Platform Support.');
        }
        if ($existing !== null && ! $controls['allow_company_edit']) {
            throw new SuperAdminException('Product editing is disabled by Platform Support.');
        }
        if (! empty($controls['sku_prefix']) && ! str_starts_with($code, strtoupper((string) $controls['sku_prefix']))) {
            throw new \InvalidArgumentException("Code '{$code}' must start with {$controls['sku_prefix']}.");
        }

        $type = ProductType::query()->forCompany($companyId)->where('code', $typeCode)->first();
        if ($type === null) {
            throw new \InvalidArgumentException("Product type '{$typeCode}' not found.");
        }

        $catCode = strtoupper(trim($row['category_code'] ?? ''));
        $categoryId = null;
        if ($catCode !== '') {
            $category = Category::query()->forCompany($companyId)
                ->where('product_type_id', $type->id)
                ->where('code', $catCode)
                ->first();
            if ($category === null) {
                throw new \InvalidArgumentException("Category '{$catCode}' not found under {$typeCode}.");
            }
            $categoryId = $category->id;
        } elseif ($controls['require_category']) {
            throw new \InvalidArgumentException('category_code is required by Platform Support.');
        }

        $barcode = trim($row['barcode'] ?? '') ?: null;
        if ($barcode === null && $controls['require_barcode']) {
            throw new \InvalidArgumentException('barcode is required by Platform Support.');
        }

        if ($existing === null) {
            $this->controlResolver->assertWithinQuota(
                $companyId,
                'max_products',
                Product::forCompany($companyId)->count(),
                'product',
            );
        }

        $payload = [
            'product_type_id' => $type->id,
            'category_id' => $categoryId,
            'name' => $name,
            'barcode' => $barcode,
            'description' => trim($row['description'] ?? '') ?: null,
            'is_active' => $this->toBool($row['is_active'] ?? '1'),
        ];

        if ($existing === null) {
            Product::query()->create($payload + ['company_id' => $companyId, 'code' => $code]);

            return true;
        }

        $existing->update($payload);

        return false;
    }

    /**
     * @param  array<string, string>  $row
     */
    private function upsertSupplier(int $companyId, array $row): bool
    {
        $code = strtoupper(trim($row['code'] ?? ''));
        $name = trim($row['name'] ?? '');
        if ($code === '' || $name === '') {
            throw new \InvalidArgumentException('code and name are required.');
        }

        $existing = Supplier::query()->forCompany($companyId)->where('code', $code)->first();
        $payload = [
            'name' => $name,
            'contact_person' => trim($row['contact_person'] ?? '') ?: null,
            'phone' => trim($row['phone'] ?? '') ?: null,
            'email' => trim($row['email'] ?? '') ?: null,
            'city' => trim($row['city'] ?? '') ?: null,
            'state' => trim($row['state'] ?? '') ?: null,
            'tax_number' => trim($row['tax_number'] ?? '') ?: null,
            'is_active' => $this->toBool($row['is_active'] ?? '1'),
        ];

        if ($existing === null) {
            Supplier::query()->create($payload + ['company_id' => $companyId, 'code' => $code]);

            return true;
        }

        $existing->update($payload);

        return false;
    }

    /**
     * @param  array<string, string>  $row
     */
    private function upsertCustomer(int $companyId, array $row): bool
    {
        $code = strtoupper(trim($row['code'] ?? ''));
        $name = trim($row['name'] ?? '');
        if ($code === '' || $name === '') {
            throw new \InvalidArgumentException('code and name are required.');
        }

        $existing = Customer::query()->forCompany($companyId)->where('code', $code)->first();
        $payload = [
            'name' => $name,
            'contact_person' => trim($row['contact_person'] ?? '') ?: null,
            'phone' => trim($row['phone'] ?? '') ?: null,
            'email' => trim($row['email'] ?? '') ?: null,
            'city' => trim($row['city'] ?? '') ?: null,
            'state' => trim($row['state'] ?? '') ?: null,
            'tax_number' => trim($row['tax_number'] ?? '') ?: null,
            'is_active' => $this->toBool($row['is_active'] ?? '1'),
        ];

        if ($existing === null) {
            Customer::query()->create($payload + ['company_id' => $companyId, 'code' => $code]);

            return true;
        }

        $existing->update($payload);

        return false;
    }

    /**
     * @param  array<string, string>  $row
     */
    private function upsertCategory(int $companyId, array $row): bool
    {
        $code = strtoupper(trim($row['code'] ?? ''));
        $name = trim($row['name'] ?? '');
        $typeCode = strtoupper(trim($row['product_type_code'] ?? ''));
        if ($code === '' || $name === '' || $typeCode === '') {
            throw new \InvalidArgumentException('code, name, and product_type_code are required.');
        }

        $type = ProductType::query()->forCompany($companyId)->where('code', $typeCode)->first();
        if ($type === null) {
            throw new \InvalidArgumentException("Product type '{$typeCode}' not found.");
        }

        $existing = Category::query()->forCompany($companyId)->where('code', $code)->first();
        $payload = [
            'product_type_id' => $type->id,
            'name' => $name,
            'is_active' => $this->toBool($row['is_active'] ?? '1'),
        ];

        if ($existing === null) {
            Category::query()->create($payload + ['company_id' => $companyId, 'code' => $code]);

            return true;
        }

        $existing->update($payload);

        return false;
    }

    /**
     * @param  array<string, string>  $row
     */
    private function upsertStaff(int $companyId, array $row): bool
    {
        $code = strtoupper(trim($row['code'] ?? ''));
        $name = trim($row['name'] ?? '');
        if ($code === '' || $name === '') {
            throw new \InvalidArgumentException('code and name are required.');
        }

        $existing = Staff::query()->forCompany($companyId)->where('code', $code)->first();
        $payload = [
            'name' => $name,
            'phone' => trim($row['phone'] ?? '') ?: null,
            'designation' => trim($row['designation'] ?? '') ?: null,
            'join_date' => trim($row['join_date'] ?? '') ?: null,
            'default_basic' => is_numeric($row['default_basic'] ?? '') ? (float) $row['default_basic'] : 0,
            'default_allowances' => is_numeric($row['default_allowances'] ?? '') ? (float) $row['default_allowances'] : 0,
            'is_active' => $this->toBool($row['is_active'] ?? '1'),
        ];

        if ($existing === null) {
            Staff::query()->create($payload + ['company_id' => $companyId, 'code' => $code]);

            return true;
        }

        $existing->update($payload);

        return false;
    }

    private function toBool(string $val): bool
    {
        return ! in_array(strtolower(trim($val)), ['0', 'false', 'no', 'inactive'], true);
    }

    /**
     * @return array{label: string, description: string, headers: list<string>, sample: list<string>}
     */
    private function entityMeta(string $entity): array
    {
        if (! isset(self::ENTITIES[$entity])) {
            abort(404);
        }

        return self::ENTITIES[$entity];
    }
}
