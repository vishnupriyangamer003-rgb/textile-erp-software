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

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection(config('superadmin.connection'))->create('x_document_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('doc_type', 40);
            $table->string('template_preset', 40)->default('classic_a4');
            $table->string('paper_size', 10)->default('A4');
            $table->string('accent_color', 16)->default('#4f46e5');
            $table->boolean('show_qr_barcode')->default(true);
            $table->boolean('show_signature_box')->default(true);
            $table->boolean('show_batch_lot')->default(true);
            $table->boolean('show_gst_header_fields')->default(false);
            $table->string('header_note', 255)->nullable();
            $table->string('footer_terms', 500)->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            // One template row per company per document scope (exact doc_type or the 'all' fallback).
            $table->unique(['company_id', 'doc_type'], 'xdt_company_doc_uniq');
            $table->index(['company_id', 'doc_type'], 'xdt_company_doc_idx');
        });
    }

    public function down(): void
    {
        Schema::connection(config('superadmin.connection'))->dropIfExists('x_document_templates');
    }
};
