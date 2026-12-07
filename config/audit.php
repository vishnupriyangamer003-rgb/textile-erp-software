<?php

use App\Models\Attachment;
use App\Models\AttributeOption;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Department;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptAllocation;
use App\Models\GoodsReceiptItem;
use App\Models\GoodsReceiptPackage;
use App\Models\Inspection;
use App\Models\InspectionResult;
use App\Models\InventoryPackage;
use App\Models\Product;
use App\Models\ProductAttribute;
use App\Models\ProductAttributeValue;
use App\Models\ProductType;
use App\Models\ProductUnitConversion;
use App\Models\ProductUnitSetting;
use App\Models\ProductVariant;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\QualityCriterion;
use App\Models\QualityDisposition;
use App\Models\QualityStandard;
use App\Models\Section;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\UnitCategory;
use App\Models\UnitConversion;

return [

    /*
    |--------------------------------------------------------------------------
    | Auditable models
    |--------------------------------------------------------------------------
    | Every class listed here gets the AuditObserver attached on boot, so any
    | create / update / delete is written to `audit_logs` with before/after
    | values (PLAN Phase 2 "audit log service wired globally"). Add a class
    | here as soon as it becomes business-relevant.
    */
    'auditable' => [
        // Phase 1 — organisation
        Company::class,
        Branch::class,
        Department::class,
        Section::class,
        // Phase 2 — dynamic masters
        ProductType::class,
        Category::class,
        Product::class,
        ProductAttribute::class,
        AttributeOption::class,
        ProductAttributeValue::class,
        ProductVariant::class,
        Supplier::class,
        Customer::class,
        // Phase 3 — units & packaging
        UnitCategory::class,
        Unit::class,
        UnitConversion::class,
        ProductUnitSetting::class,
        ProductUnitConversion::class,
        InventoryPackage::class,
        // Phase 5 — purchase & GRN
        PurchaseOrder::class,
        PurchaseOrderItem::class,
        GoodsReceipt::class,
        GoodsReceiptItem::class,
        GoodsReceiptAllocation::class,
        GoodsReceiptPackage::class,
        // Phase 6 — quality & attachments
        QualityStandard::class,
        QualityCriterion::class,
        Inspection::class,
        InspectionResult::class,
        QualityDisposition::class,
        Attachment::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Redacted keys
    |--------------------------------------------------------------------------
    | Attribute names whose values are never written to the audit trail.
    */
    'redact' => [
        'password',
        'password_confirmation',
        'remember_token',
        'email_verified_at',
    ],

    /*
    |--------------------------------------------------------------------------
    | Storage
    |--------------------------------------------------------------------------
    | `auditable_type` uses morph map keys (short, stable class names) when set.
    | Set to false to store the fully qualified class name instead.
    */
    'morph_map' => [
        Company::class => 'company',
        Branch::class => 'branch',
        Department::class => 'department',
        Section::class => 'section',
        ProductType::class => 'product_type',
        Category::class => 'category',
        Product::class => 'product',
        ProductAttribute::class => 'product_attribute',
        AttributeOption::class => 'attribute_option',
        ProductAttributeValue::class => 'product_attribute_value',
        ProductVariant::class => 'product_variant',
        Supplier::class => 'supplier',
        Customer::class => 'customer',
        UnitCategory::class => 'unit_category',
        Unit::class => 'unit',
        UnitConversion::class => 'unit_conversion',
        ProductUnitSetting::class => 'product_unit_setting',
        ProductUnitConversion::class => 'product_unit_conversion',
        InventoryPackage::class => 'inventory_package',
        PurchaseOrder::class => 'purchase_order',
        PurchaseOrderItem::class => 'purchase_order_item',
        GoodsReceipt::class => 'goods_receipt',
        GoodsReceiptItem::class => 'goods_receipt_item',
        GoodsReceiptAllocation::class => 'goods_receipt_allocation',
        GoodsReceiptPackage::class => 'goods_receipt_package',
        QualityStandard::class => 'quality_standard',
        QualityCriterion::class => 'quality_criterion',
        Inspection::class => 'inspection',
        InspectionResult::class => 'inspection_result',
        QualityDisposition::class => 'quality_disposition',
        Attachment::class => 'attachment',
    ],
];
