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

namespace Tests\Feature\Units;

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\InventoryPackage;
use App\Models\PackageMovement;
use App\Models\Product;
use App\Models\ProductType;
use App\Models\Unit;
use App\Models\User;
use App\Support\Units\PackageException;
use App\Support\Units\PackageService;
use Database\Seeders\UnitCatalogueSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * PackageService contract (PLAN Phase 3 task 3.3, doc §6.3/§6.4):
 * variable-quantity rolls, partial issue, split/offcut lineage, transfer,
 * merge, relabelling, closure — each journaled, each reconciling
 * (Σ packages = aggregate balance, Σ movement deltas = availability).
 */
class PackageServiceTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Product $product;

    private PackageService $service;

    private int $userId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(UnitCatalogueSeeder::class);

        $this->userId = User::factory()->create()->id;

        $this->company = Company::create(['name' => 'Alpha Mills', 'code' => 'AAA']);
        $type = ProductType::create(['company_id' => $this->company->id, 'code' => 'FAB', 'name' => 'Fabric']);
        $this->product = Product::create([
            'company_id' => $this->company->id,
            'product_type_id' => $type->id,
            'code' => 'POP1',
            'name' => 'Cotton Poplin',
        ]);

        $this->service = app(PackageService::class);
    }

    private function unit(string $code): Unit
    {
        return Unit::where('code', $code)->firstOrFail();
    }

    private function makePackage(float $quantity = 45.5, array $overrides = []): InventoryPackage
    {
        return $this->service->create(array_merge([
            'company_id' => $this->company->id,
            'package_code' => 'R-'.uniqid(),
            'package_type_id' => $this->unit('ROLL')->id,
            'product_id' => $this->product->id,
            'stock_unit_id' => $this->unit('M')->id,
            'quantity_type' => InventoryPackage::QUANTITY_ACTUAL,
            'original_quantity' => $quantity,
        ], $overrides));
    }

    // ------------------------------------------------------------- creation

    public function test_create_stores_original_and_available_and_journals_the_birth(): void
    {
        $package = $this->makePackage(45.5);

        $this->assertSame(45.5, $package->original_quantity);
        $this->assertSame(45.5, $package->available_quantity);
        $this->assertSame(InventoryPackage::STATUS_OPEN, $package->status);
        $this->assertSame('actual', $package->quantity_type);

        $movement = $package->movements()->firstOrFail();
        $this->assertSame(PackageMovement::TYPE_CREATE, $movement->movement_type);
        $this->assertSame(0.0, $movement->available_before);
        $this->assertSame(45.5, $movement->available_after);

        $this->assertTrue($this->service->reconciles($package));
    }

    public function test_standard_packages_keep_their_declared_quantity(): void
    {
        $package = $this->makePackage(25, [
            'package_type_id' => $this->unit('BAG')->id,
            'quantity_type' => InventoryPackage::QUANTITY_STANDARD,
            'standard_quantity' => 25,
        ]);

        $this->assertSame(InventoryPackage::QUANTITY_STANDARD, $package->quantity_type);
        $this->assertSame(25.0, $package->standard_quantity);
        $this->assertTrue($this->service->reconciles($package));
    }

    public function test_package_codes_are_generated_sequentially_when_omitted(): void
    {
        $first = $this->makePackage(10, ['package_code' => null]);
        $second = $this->makePackage(20, ['package_code' => null]);

        $this->assertMatchesRegularExpression('/^PKG-\d{6}$/', $first->package_code);
        $this->assertNotSame($first->package_code, $second->package_code);

        $this->expectException(QueryException::class);
        $this->makePackage(30, ['package_code' => $first->package_code]);
    }

    public function test_a_package_needs_a_positive_quantity(): void
    {
        $this->expectException(PackageException::class);
        $this->expectExceptionMessage('greater than zero');

        $this->makePackage(0);
    }

    public function test_a_package_type_must_be_packaging_and_the_stock_unit_a_measurement(): void
    {
        try {
            $this->makePackage(10, ['package_type_id' => $this->unit('KG')->id]);
            $this->fail('kg used as a package type should be refused');
        } catch (PackageException $exception) {
            $this->assertStringContainsString('not a package type', $exception->getMessage());
        }

        try {
            $this->makePackage(10, ['stock_unit_id' => $this->unit('BALE')->id]);
            $this->fail('a bale used as a stock unit should be refused');
        } catch (PackageException $exception) {
            $this->assertStringContainsString('not a measurement unit', $exception->getMessage());
        }
    }

    // -------------------------------------------------------- partial issue

    public function test_partial_issue_of_a_variable_roll_leaves_the_correct_remainder(): void
    {
        $package = $this->makePackage(45.5);

        $this->service->partialIssue($package, 10.25, $this->userId, 'SO-114');

        $this->assertSame(35.25, $package->fresh()->available_quantity);

        $issue = $package->movements()->orderByDesc('id')->firstOrFail();
        $this->assertSame(PackageMovement::TYPE_PARTIAL_ISSUE, $issue->movement_type);
        $this->assertSame(10.25, $issue->quantity);
        $this->assertSame(45.5, $issue->available_before);
        $this->assertSame(35.25, $issue->available_after);
        $this->assertEquals($this->userId, $issue->user_id);
        $this->assertSame('SO-114', $issue->reference);

        $this->assertTrue($this->service->reconciles($package->fresh()));
    }

    public function test_over_issue_is_refused_and_never_goes_negative(): void
    {
        $package = $this->makePackage(45.5);

        try {
            $this->service->partialIssue($package, 50);
            $this->fail('issuing more than the package holds should be refused');
        } catch (PackageException $exception) {
            $this->assertStringContainsString('45.5 available', $exception->getMessage());
            $this->assertStringContainsString('cannot issue 50', $exception->getMessage());
        }

        $this->assertSame(45.5, $package->fresh()->available_quantity);
        $this->assertSame(1, $package->movements()->count());
    }

    public function test_zero_or_negative_issue_is_refused(): void
    {
        $package = $this->makePackage(45.5);

        $this->expectException(PackageException::class);

        $this->service->partialIssue($package, 0);
    }

    public function test_return_gives_quantity_back_but_never_past_the_original(): void
    {
        $package = $this->makePackage(45.5);
        $this->service->partialIssue($package, 20);

        $this->service->returnQuantity($package->fresh(), 5);
        $this->assertSame(30.5, $package->fresh()->available_quantity);

        $this->expectException(PackageException::class);
        $this->expectExceptionMessage('original quantity is 45.5');

        $this->service->returnQuantity($package->fresh(), 20);
    }

    // ----------------------------------------------------- split & offcut

    public function test_split_creates_children_and_keeps_the_lineage_sum_intact(): void
    {
        $parent = $this->makePackage(45.5);

        $children = $this->service->split($parent, [
            ['quantity' => 20],
            ['quantity' => 25.5],
        ]);

        $this->assertCount(2, $children);
        $this->assertSame(0.0, $parent->fresh()->available_quantity);

        foreach ($children as $child) {
            $this->assertSame($parent->id, $child->parent_package_id);
            $this->assertSame('split', $child->lineage);
            $this->assertSame($parent->product_id, $child->product_id);
        }

        // Σ children == original quantity of the parent (lineage integrity)
        $this->assertSame(45.5, array_sum(array_map(fn ($c) => $c->available_quantity, $children)));
        $this->assertTrue($this->service->reconciles($parent->fresh()));
    }

    public function test_split_beyond_the_available_quantity_is_refused(): void
    {
        $parent = $this->makePackage(45.5);

        $this->expectException(PackageException::class);
        $this->expectExceptionMessage('cannot take');

        $this->service->split($parent, [['quantity' => 46]]);
    }

    public function test_offcut_registers_the_remainder_as_a_new_package(): void
    {
        $roll = $this->makePackage(45.5);
        $this->service->partialIssue($roll, 40, null, 'SO-200');

        $offcut = $this->service->offcut($roll->fresh(), 5.5);

        $roll = $roll->fresh();
        $this->assertSame(0.0, $roll->available_quantity);
        $this->assertSame($roll->id, $offcut->parent_package_id);
        $this->assertSame('offcut', $offcut->lineage);
        $this->assertSame(5.5, $offcut->available_quantity);

        $this->assertSame(PackageMovement::TYPE_OFFCUT, $roll->movements()->orderByDesc('id')->firstOrFail()->movement_type);
        $this->assertSame(PackageMovement::TYPE_OFFCUT, $offcut->movements()->firstOrFail()->movement_type);

        // the whole lineage still reconciles against its movement journals
        $this->assertTrue($this->service->reconciles($roll));
        $this->assertTrue($this->service->reconciles($offcut));
    }

    // ------------------------------------------------- aggregate reconciliation

    public function test_package_quantities_reconcile_with_the_aggregate_balance(): void
    {
        // doc §6.3: rolls of 48 m, 52 m and 45.5 m for one product
        $a = $this->makePackage(48, ['package_code' => 'R48']);
        $b = $this->makePackage(52, ['package_code' => 'R52']);
        $c = $this->makePackage(45.5, ['package_code' => 'R455']);

        $this->assertSame(145.5, $this->service->aggregateAvailable($this->company->id, $this->product->id));

        $this->service->partialIssue($a, 8);
        $this->service->partialIssue($b, 2);

        $aggregate = $this->service->aggregateAvailable($this->company->id, $this->product->id);
        $this->assertSame(135.5, $aggregate);

        // Σ packages == aggregate, always
        $sum = InventoryPackage::query()->where('product_id', $this->product->id)->sum('available_quantity');
        $this->assertSame($aggregate, round((float) $sum, 6));

        // split keeps the aggregate constant (quantity moves, never disappears)
        $children = $this->service->split($c->fresh(), [['quantity' => 45.5]]);
        $this->assertSame(135.5, $this->service->aggregateAvailable($this->company->id, $this->product->id));
        $this->assertTrue($this->service->reconciles($children[0]));
    }

    // ----------------------------------------------------------- transfer

    public function test_transfer_moves_location_without_touching_quantity(): void
    {
        $package = $this->makePackage(45.5);

        $this->service->transfer($package, 3, 12, $this->userId, 'Moved to bay 12');

        $fresh = $package->fresh();
        $this->assertSame(3, $fresh->godown_id);
        $this->assertSame(12, $fresh->location_id);
        $this->assertSame(45.5, $fresh->available_quantity);

        $movement = $fresh->movements()->orderByDesc('id')->firstOrFail();
        $this->assertSame(PackageMovement::TYPE_TRANSFER, $movement->movement_type);
        $this->assertStringContainsString('godown 3 / location 12', $movement->note);
        $this->assertStringContainsString('Moved to bay 12', $movement->note);
        $this->assertTrue($this->service->reconciles($fresh));
    }

    // -------------------------------------------------------------- merge

    public function test_merge_joins_identical_packages_and_keeps_sums(): void
    {
        $target = $this->makePackage(45.5, ['package_code' => 'T1']);
        $source = $this->makePackage(20, ['package_code' => 'S1']);

        $this->service->merge($target, $source);

        $target = $target->fresh();
        $source = $source->fresh();

        $this->assertSame(65.5, $target->available_quantity);
        $this->assertSame(65.5, $target->original_quantity);
        $this->assertSame(0.0, $source->available_quantity);
        $this->assertSame(InventoryPackage::STATUS_CLOSED, $source->status);

        $this->assertSame(65.5, $this->service->aggregateAvailable($this->company->id, $this->product->id));
        $this->assertTrue($this->service->reconciles($target));
        $this->assertTrue($this->service->reconciles($source));
    }

    public function test_merge_is_refused_across_products_and_into_itself(): void
    {
        $target = $this->makePackage(45.5);

        $type = ProductType::create(['company_id' => $this->company->id, 'code' => 'YRN', 'name' => 'Yarn']);
        $other = Product::create([
            'company_id' => $this->company->id,
            'product_type_id' => $type->id,
            'code' => 'YR1',
            'name' => 'Carded Yarn',
        ]);
        $foreign = $this->makePackage(20, ['product_id' => $other->id]);

        try {
            $this->service->merge($target, $foreign);
            $this->fail('merging two different products should be refused');
        } catch (PackageException $exception) {
            $this->assertStringContainsString('product_id differs', $exception->getMessage());
        }

        $this->expectException(PackageException::class);
        $this->service->merge($target, $target);
    }

    // --------------------------------------------------- relabel & statuses

    public function test_relabel_changes_the_code_and_clashes_are_refused(): void
    {
        $package = $this->makePackage(45.5);
        $other = $this->makePackage(10);

        $this->service->relabel($package, 'NEW-CODE');
        $this->assertSame('NEW-CODE', $package->fresh()->package_code);
        $this->assertSame(PackageMovement::TYPE_RELABEL, $package->movements()->orderByDesc('id')->firstOrFail()->movement_type);

        try {
            $this->service->relabel($package->fresh(), $other->package_code);
            $this->fail('a duplicate code must be refused');
        } catch (PackageException $exception) {
            $this->assertStringContainsString('already exists', $exception->getMessage());
        }
    }

    public function test_closed_packages_cannot_be_issued(): void
    {
        $package = $this->makePackage(45.5);
        $this->service->close($package, $this->userId);

        $this->assertSame(InventoryPackage::STATUS_CLOSED, $package->fresh()->status);

        $this->expectException(PackageException::class);
        $this->expectExceptionMessage('only open packages');

        $this->service->partialIssue($package->fresh(), 1);
    }

    public function test_rejection_requires_a_reason_and_is_journaled(): void
    {
        $package = $this->makePackage(45.5);

        try {
            $this->service->reject($package, '   ');
            $this->fail('rejecting without a reason must be refused');
        } catch (PackageException $exception) {
            $this->assertStringContainsString('requires a reason', $exception->getMessage());
        }

        $this->service->reject($package->fresh(), 'Water damage in transit');

        $fresh = $package->fresh();
        $this->assertSame(InventoryPackage::STATUS_REJECTED, $fresh->status);
        $this->assertSame('Water damage in transit', $fresh->movements()->orderByDesc('id')->firstOrFail()->note);
    }

    // ------------------------------------------------ immutability & audit

    public function test_movements_are_append_only_and_survive_no_update_column(): void
    {
        $this->assertFalse(Schema::hasColumn('package_movements', 'updated_at'));

        $package = $this->makePackage(45.5);
        $this->service->partialIssue($package, 5);

        // the journal cannot be dropped with the package either (restrict FK)
        $this->expectException(QueryException::class);
        $package->fresh()->delete();
    }

    public function test_package_changes_are_audited(): void
    {
        $package = $this->makePackage(45.5);
        $this->service->partialIssue($package, 5);

        $audits = AuditLog::query()->where('auditable_type', 'inventory_package')->get();

        $this->assertCount(2, $audits); // created + quantity update
        $this->assertSame('created', $audits->first()->action);
        $update = $audits->last();
        $this->assertSame('updated', $update->action);
        $this->assertArrayHasKey('available_quantity', $update->changed);
    }

    public function test_packages_are_company_scoped(): void
    {
        $this->makePackage(45.5);

        $this->assertSame(1, InventoryPackage::forCompany($this->company->id)->count());
        $this->assertSame(0, InventoryPackage::forCompany(null)->count());
        $this->assertSame(0, InventoryPackage::forCompany($this->company->id + 1)->count());
    }
}
