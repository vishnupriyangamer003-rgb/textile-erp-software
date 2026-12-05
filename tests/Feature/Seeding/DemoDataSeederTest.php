<?php

namespace Tests\Feature\Seeding;

use App\Models\Company;
use App\Models\InventoryPackage;
use App\Models\PackageMovement;
use App\Models\Product;
use App\Models\ProductUnitConversion;
use App\Models\ProductUnitSetting;
use App\Models\User;
use App\Support\Units\PackageService;
use App\Support\Units\UnitConversionException;
use App\Support\Units\UnitConverter;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;
use Tests\TestCase;

/**
 * Understandable dummy data (owner request: "while running the migration, make
 * the data understandable").
 *
 * Covers DemoDataSeeder — unit roles, product-specific conversions, the four
 * package stories — its idempotency, and the local `migrate` hook in
 * AppServiceProvider, which must be inert during tests.
 */
class DemoDataSeederTest extends TestCase
{
    use RefreshDatabase;

    // ------------------------------------------------- the migrate hook

    public function test_migrating_alone_creates_no_demo_rows_during_tests(): void
    {
        // RefreshDatabase has just migrated the in-memory database: if the
        // "seed after migrate" hook ever fired under tests, this would not be 0.
        $this->assertSame(0, Company::count());
        $this->assertSame(0, InventoryPackage::count());
        $this->assertSame(0, ProductUnitSetting::count());
        $this->assertSame(0, ProductUnitConversion::count());
    }

    public function test_the_migrate_hook_is_inert_when_the_event_arrives_in_a_test(): void
    {
        // Simulate the hook firing inside the test process: the
        // runningUnitTests()/environment guard must refuse to seed.
        foreach (['migrate', 'migrate:fresh', 'migrate:refresh'] as $command) {
            Event::dispatch(new CommandFinished($command, new ArrayInput([]), new NullOutput, 0));
            Event::dispatch(new CommandFinished($command, new ArrayInput([]), new NullOutput, 1));
        }

        $this->assertSame(0, InventoryPackage::count());

        // An unrelated command must never trigger seeding either.
        Event::dispatch(new CommandFinished('route:list', new ArrayInput([]), new NullOutput, 0));
        Event::dispatch(new CommandFinished('migrate:rollback', new ArrayInput([]), new NullOutput, 0));

        $this->assertSame(0, InventoryPackage::count());
    }

    // ------------------------------------------------------ unit roles

    public function test_unit_roles_explain_which_unit_each_product_is_measured_in(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(3, ProductUnitSetting::count());

        $poplin = $this->setting('POP1');
        $yarn = $this->setting('COM40');

        // fabric: metres everywhere…
        $this->assertSame('M', $poplin->stockUnit?->code);
        $this->assertSame('M', $poplin->purchaseUnit?->code);
        // …yarn: bought and stocked by weight but produced in cones.
        $this->assertSame('KG', $yarn->stockUnit?->code);
        $this->assertSame('KG', $yarn->purchaseUnit?->code);
        $this->assertSame('CONE', $yarn->productionUnit?->code);
    }

    // --------------------------------------- product-specific conversions

    public function test_product_conversions_are_the_documented_escape_hatch(): void
    {
        $this->seed(DatabaseSeeder::class);

        $poplin = $this->product('POP1');
        $converter = app(UnitConverter::class);

        // With the product: 1 roll = 45 m (an override row supplies the link).
        $this->assertSame(45.0, $converter->factor('ROLL', 'M', $poplin));
        $this->assertEqualsWithDelta(90.0, $converter->convert(2, 'ROLL', 'M', $poplin), 0.000001);
        $this->assertTrue($converter->canConvert('ROLL', 'M', $poplin));

        // Without it the packaging category still converts to nothing —
        // the override is product specific, exactly as documented.
        $this->assertFalse($converter->canConvert('ROLL', 'M'));
        $this->expectException(UnitConversionException::class);
        $converter->convert(1, 'ROLL', 'M');
    }

    public function test_conversion_factors_read_naturally_in_the_table(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(3, ProductUnitConversion::count());

        $yarn = $this->product('COM40');
        $baleToKg = ProductUnitConversion::query()
            ->where('product_id', $yarn->id)
            ->whereHas('fromUnit', fn ($query) => $query->where('code', 'BALE'))
            ->firstOrFail();

        $this->assertEqualsWithDelta(25.0, (float) $baleToKg->factor, 0.000001);
        $this->assertTrue($baleToKg->is_active);
        $this->assertNotEmpty($baleToKg->note);
    }

    // ------------------------------------------------- package stories

    public function test_four_package_stories_cover_the_documented_operations(): void
    {
        $this->seed(DatabaseSeeder::class);

        $service = app(PackageService::class);

        $this->assertSame(7, InventoryPackage::count());

        // statuses: 3 open, 3 closed, 1 rejected
        $this->assertSame(3, InventoryPackage::query()->where('status', InventoryPackage::STATUS_OPEN)->count());
        $this->assertSame(3, InventoryPackage::query()->where('status', InventoryPackage::STATUS_CLOSED)->count());
        $this->assertSame(1, InventoryPackage::query()->where('status', InventoryPackage::STATUS_REJECTED)->count());

        // every journal reconciles with its available quantity
        foreach (InventoryPackage::all() as $package) {
            $this->assertTrue($service->reconciles($package), "journal of {$package->package_code} does not reconcile");
        }

        // story A maths: 45.5 received − 10.25 issued + 2.5 returned − 5 offcut
        $this->assertEqualsWithDelta(
            32.75,
            InventoryPackage::query()->where('package_code', 'R-0001')->value('available_quantity'),
            0.000001,
        );

        // story B maths: split 20 + 25.5, then merged back into one 45.5 m part
        $this->assertEqualsWithDelta(
            45.5,
            InventoryPackage::query()->where('package_code', 'R-0004')->value('available_quantity'),
            0.000001,
        );

        // story C maths: a standard 25 kg bale with 5 kg issued
        $this->assertEqualsWithDelta(
            20.0,
            InventoryPackage::query()->where('package_code', 'B-0001')->value('available_quantity'),
            0.000001,
        );

        // aggregate == Σ open+closed+rejected packages of the product
        $company = Company::query()->firstOrFail();
        $poplin = $this->product('POP1');
        $this->assertEqualsWithDelta(83.25, $service->aggregateAvailable($company->id, $poplin->id), 0.000001);

        // the journal shows (almost) every documented movement type
        $expected = [
            PackageMovement::TYPE_RECEIPT,
            PackageMovement::TYPE_CREATE,
            PackageMovement::TYPE_PARTIAL_ISSUE,
            PackageMovement::TYPE_RETURN,
            PackageMovement::TYPE_SPLIT,
            PackageMovement::TYPE_OFFCUT,
            PackageMovement::TYPE_MERGE,
            PackageMovement::TYPE_RELABEL,
            PackageMovement::TYPE_CLOSE,
            PackageMovement::TYPE_REJECT,
        ];

        $actual = PackageMovement::query()->distinct()->pluck('movement_type')->all();

        foreach ($expected as $type) {
            $this->assertContains($type, $actual, "movement type {$type} missing from the demo journal");
        }

        // `transfer` is deliberately absent: godown/location FKs arrive in Phase 4.
        $this->assertNotContains(PackageMovement::TYPE_TRANSFER, $actual);
    }

    public function test_the_package_story_is_attributed_to_the_root_user(): void
    {
        $this->seed(DatabaseSeeder::class);

        $rootId = User::query()->where('username', 'root')->value('id');

        $this->assertNotNull($rootId, 'root login missing');
        $this->assertSame(
            (int) $rootId,
            (int) PackageMovement::query()->whereNotNull('user_id')->distinct()->value('user_id'),
            'every demo journal row should be attributed to the root user',
        );
        $this->assertSame(0, PackageMovement::query()->whereNull('user_id')->count());
    }

    // ------------------------------------------------------ idempotency

    public function test_seeding_twice_changes_nothing(): void
    {
        $this->seed(DatabaseSeeder::class);

        $before = [
            'settings' => ProductUnitSetting::count(),
            'conversions' => ProductUnitConversion::count(),
            'packages' => InventoryPackage::count(),
            'movements' => PackageMovement::count(),
        ];

        $this->seed(DemoDataSeeder::class);
        $this->seed(DemoDataSeeder::class);

        $this->assertSame($before, [
            'settings' => ProductUnitSetting::count(),
            'conversions' => ProductUnitConversion::count(),
            'packages' => InventoryPackage::count(),
            'movements' => PackageMovement::count(),
        ]);
    }

    // ---------------------------------------------------------- helpers

    private function product(string $code): Product
    {
        return Product::query()->where('code', $code)->firstOrFail();
    }

    private function setting(string $productCode): ProductUnitSetting
    {
        return ProductUnitSetting::query()
            ->where('product_id', $this->product($productCode)->id)
            ->firstOrFail();
    }
}
