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

use App\Models\ApprovalRequest;
use App\Models\Attachment;
use App\Models\AttributeOption;
use App\Models\BomHeader;
use App\Models\BomItem;
use App\Models\BomItemFormulaMapping;
use App\Models\BomItemSubstitution;
use App\Models\BomVersion;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Department;
use App\Models\Dispatch;
use App\Models\DispatchItem;
use App\Models\DocumentSequence;
use App\Models\Formula;
use App\Models\FormulaCalculationSnapshot;
use App\Models\FormulaCondition;
use App\Models\FormulaTest;
use App\Models\FormulaType;
use App\Models\FormulaVariable;
use App\Models\FormulaVersion;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptAllocation;
use App\Models\GoodsReceiptItem;
use App\Models\GoodsReceiptPackage;
use App\Models\Inspection;
use App\Models\InspectionResult;
use App\Models\InventoryPackage;
use App\Models\Invoice;
use App\Models\PartyPayment;
use App\Models\Product;
use App\Models\ProductAttribute;
use App\Models\ProductAttributeValue;
use App\Models\ProductionConsumptionRecord;
use App\Models\ProductionCostSheet;
use App\Models\ProductionMaterialIssue;
use App\Models\ProductionMaterialRequirement;
use App\Models\ProductionMaterialReturn;
use App\Models\ProductionOrder;
use App\Models\ProductionOrderSalesOrderLink;
use App\Models\ProductionOrderStage;
use App\Models\ProductionOutput;
use App\Models\ProductionOutputAllocation;
use App\Models\ProductionRoute;
use App\Models\ProductionRouteStage;
use App\Models\ProductionStage;
use App\Models\ProductionStageAssignment;
use App\Models\ProductionStageRejection;
use App\Models\ProductionStageTransfer;
use App\Models\ProductType;
use App\Models\ProductUnitConversion;
use App\Models\ProductUnitSetting;
use App\Models\ProductVariant;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\QualityCriterion;
use App\Models\QualityDisposition;
use App\Models\QualityStandard;
use App\Models\SalesAllocation;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\SalesProductionRequirement;
use App\Models\Section;
use App\Models\Staff;
use App\Models\StaffExpense;
use App\Models\StaffSalary;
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
        // Phase 7 — formula & BOM (FormulaCalculationSnapshot is append-only/excluded)
        FormulaType::class,
        Formula::class,
        FormulaVersion::class,
        FormulaVariable::class,
        FormulaCondition::class,
        FormulaTest::class,
        BomHeader::class,
        BomVersion::class,
        BomItem::class,
        BomItemFormulaMapping::class,
        BomItemSubstitution::class,
        // Phase 8 - sales
        SalesOrder::class,
        SalesOrderItem::class,
        SalesAllocation::class,
        SalesProductionRequirement::class,
        Dispatch::class,
        DispatchItem::class,
        // Phase 9 - production
        ProductionOrder::class,
        ProductionOrderSalesOrderLink::class,
        ProductionMaterialRequirement::class,
        ProductionMaterialIssue::class,
        ProductionMaterialReturn::class,
        ProductionConsumptionRecord::class,
        ProductionOutput::class,
        ProductionOutputAllocation::class,
        ProductionStage::class,
        ProductionOrderStage::class,
        // Phase 10 - routes & WIP (ProductionStageEntry is the append-only
        // ledger and ProductionStageBalance is derived, exactly like
        // stock_movements / stock_balances: both deliberately excluded)
        ProductionRoute::class,
        ProductionRouteStage::class,
        ProductionStageAssignment::class,
        ProductionStageTransfer::class,
        ProductionStageRejection::class,
        // Phase 11 - controls (ExportJob & ErpNotification are operational logs)
        DocumentSequence::class,
        ApprovalRequest::class,
        // Phase 22 - staff, payroll and HR expenses
        Staff::class,
        StaffSalary::class,
        StaffExpense::class,
        // Finance - GST invoices, party payments and batch costing
        Invoice::class,
        PartyPayment::class,
        ProductionCostSheet::class,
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
        FormulaType::class => 'formula_type',
        Formula::class => 'formula',
        FormulaVersion::class => 'formula_version',
        FormulaVariable::class => 'formula_variable',
        FormulaCondition::class => 'formula_condition',
        FormulaTest::class => 'formula_test',
        FormulaCalculationSnapshot::class => 'formula_calculation_snapshot',
        BomHeader::class => 'bom_header',
        BomVersion::class => 'bom_version',
        BomItem::class => 'bom_item',
        BomItemFormulaMapping::class => 'bom_item_formula_mapping',
        BomItemSubstitution::class => 'bom_item_substitution',
        SalesOrder::class => 'sales_order',
        SalesOrderItem::class => 'sales_order_item',
        SalesAllocation::class => 'sales_allocation',
        SalesProductionRequirement::class => 'sales_production_requirement',
        Dispatch::class => 'dispatch',
        DispatchItem::class => 'dispatch_item',
        ProductionOrder::class => 'production_order',
        ProductionOrderSalesOrderLink::class => 'production_order_sales_order_link',
        ProductionMaterialRequirement::class => 'production_material_requirement',
        ProductionMaterialIssue::class => 'production_material_issue',
        ProductionMaterialReturn::class => 'production_material_return',
        ProductionConsumptionRecord::class => 'production_consumption_record',
        ProductionOutput::class => 'production_output',
        ProductionOutputAllocation::class => 'production_output_allocation',
        ProductionStage::class => 'production_stage',
        ProductionOrderStage::class => 'production_order_stage',
        ProductionRoute::class => 'production_route',
        ProductionRouteStage::class => 'production_route_stage',
        ProductionStageAssignment::class => 'production_stage_assignment',
        ProductionStageTransfer::class => 'production_stage_transfer',
        ProductionStageRejection::class => 'production_stage_rejection',
        DocumentSequence::class => 'document_sequence',
        ApprovalRequest::class => 'approval_request',
        Staff::class => 'staff',
        StaffSalary::class => 'staff_salary',
        StaffExpense::class => 'staff_expense',
        Invoice::class => 'invoice',
        PartyPayment::class => 'party_payment',
        ProductionCostSheet::class => 'production_cost_sheet',
    ],
];
