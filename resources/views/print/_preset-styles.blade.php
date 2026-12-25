{{--
Copyright (c) 2026 Vishnupriyan R.
All Rights Reserved.
Developer: Vishnupriyan R
Website: https://vishnupriyanweb.free.nf/
Email: vishnupriyanrenganathan@gmail.com
Mobile: +91 9629760070
Unauthorized copying, redistribution, modification,
or commercial exploitation without written permission
is prohibited, except where permitted by applicable law.
--}}
{{--
    Phase 18 — the 4 printable document presets.

    ONE stylesheet shared by the Super-Admin live preview and all four print
    views (GRN receipt, dispatch bill, PO slip, job card), so what the
    customizer shows is exactly what the printer produces.

    Expects: $tpl = resolved template array from
             App\Support\SuperAdmin\SuperAdminDocumentTemplateResolver::forCompany()
--}}
@php
    $paper = $tpl['paper_size'] ?? 'A4';
    $accent = $tpl['accent_color'] ?? '#4f46e5';
@endphp
<style>
    /* ================= shared document shell ================= */
    :root { --tpl-accent: {{ $accent }}; --tpl-line: #d1d5db; }
    body.tpl-doc {
        margin: 0; padding: 16px; background: #e5e7eb; color: #111827; font-size: 13px;
        font-family: ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
    }
    .tpl-sheet {
        background: #fff; margin: 0 auto; padding: 24px 26px; position: relative;
        box-shadow: 0 2px 10px rgba(0, 0, 0, .12);
    }
    .paper-A4 .tpl-sheet { width: 210mm; min-height: 275mm; }
    .paper-A5 .tpl-sheet { width: 148mm; min-height: 195mm; font-size: 12px; padding: 18px 16px; }
    .paper-80mm .tpl-sheet { width: 80mm; min-height: 170mm; font-size: 11px; padding: 10px 8px; }

    .tpl-head { display: flex; justify-content: space-between; gap: 16px; align-items: flex-start; }
    .tpl-brand { display: flex; gap: 10px; align-items: center; min-width: 0; }
    .tpl-logo {
        width: 42px; height: 42px; border-radius: 8px; background: var(--tpl-accent); color: #fff;
        display: grid; place-items: center; font-weight: 800; font-size: 19px; flex: none;
    }
    .tpl-company { font-weight: 800; font-size: 15px; line-height: 1.2; }
    .tpl-sub { font-size: 11px; color: #6b7280; }
    .tpl-titleblock { text-align: right; }
    .tpl-doctype { font-size: 10px; letter-spacing: .16em; text-transform: uppercase; color: #6b7280; font-weight: 700; }
    .tpl-docno { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 20px; font-weight: 800; }
    .tpl-meta { display: flex; gap: 6px; flex-wrap: wrap; margin-top: 10px; }
    .tpl-pill {
        display: inline-block; padding: 2px 9px; border-radius: 999px; background: #f3f4f6;
        border: 1px solid var(--tpl-line); font-size: 10px; font-weight: 700;
        text-transform: uppercase; letter-spacing: .06em;
    }

    .tpl-gst {
        margin-top: 12px; padding: 8px 10px; border: 1px dashed #9ca3af;
        display: flex; flex-wrap: wrap; gap: 16px; font-size: 11px;
    }
    .tpl-gst strong { font-weight: 700; }

    .tpl-parties { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-top: 14px; }
    .tpl-box { border: 1px solid var(--tpl-line); padding: 8px 10px; }
    .tpl-box h4 {
        margin: 0 0 6px; font-size: 10px; text-transform: uppercase;
        letter-spacing: .1em; color: #6b7280;
    }
    .tpl-box p { margin: 2px 0; font-size: 12px; }

    /* linked-document chain — only the Detailed Audit preset shows it */
    .tpl-trace, .tpl-qa { display: none; }
    .tpl-trace { margin-top: 14px; }
    .tpl-trace h4, .tpl-qa h4 {
        margin: 0 0 8px; font-size: 10px; text-transform: uppercase;
        letter-spacing: .12em; color: #6b7280;
    }
    .tpl-chain { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; font-size: 11px; }
    .tpl-chain .node {
        border: 1px solid var(--tpl-line); background: #f9fafb; padding: 4px 8px;
        font-family: ui-monospace, monospace; font-weight: 700;
    }
    .tpl-chain .arrow { color: #9ca3af; font-weight: 800; }
    .tpl-qa {
        margin-top: 14px; border: 1px solid var(--tpl-line); background: #f9fafb;
        padding: 8px 10px; font-size: 11px;
    }
    .tpl-qa .verdict { font-weight: 800; }

    .tpl-table { width: 100%; border-collapse: collapse; margin-top: 14px; font-size: 12px; }
    .tpl-table th, .tpl-table td { border: 1px solid var(--tpl-line); padding: 6px 8px; text-align: left; }
    .tpl-table th {
        background: #f3f4f6; font-size: 10px; text-transform: uppercase; letter-spacing: .06em;
    }
    .tpl-table .num { text-align: right; font-variant-numeric: tabular-nums; }
    .tpl-table tfoot td { font-weight: 800; background: #f9fafb; }

    .tpl-note {
        margin-top: 12px; font-size: 11px; color: #374151; background: #f9fafb;
        border-left: 3px solid var(--tpl-accent); padding: 7px 10px;
    }
    .tpl-foot { margin-top: 18px; display: flex; justify-content: space-between; align-items: flex-end; gap: 16px; }
    .tpl-terms { font-size: 10px; color: #6b7280; max-width: 55%; }
    .tpl-sign { display: flex; gap: 20px; }
    .tpl-sign span {
        border-top: 1px solid #111827; padding-top: 4px; font-size: 10px;
        text-align: center; min-width: 108px; display: inline-block;
    }
    .tpl-qr { text-align: center; }
    .tpl-qr .bars { display: flex; align-items: flex-end; justify-content: center; gap: 1px; height: 32px; }
    .tpl-qr .bar { background: #111827; display: inline-block; height: 100%; }
    .tpl-qr .qrlabel { font-size: 9px; font-family: ui-monospace, monospace; letter-spacing: .1em; margin-top: 3px; }

    /* ================= preset 1 — classic_a4 ================= */
    .preset-classic_a4 .tpl-sheet { border: 2px solid #111827; border-radius: 0; }
    .preset-classic_a4 .tpl-titleblock { border: 2px solid #111827; padding: 6px 12px; }
    .preset-classic_a4 .tpl-meta {
        background: #f3f4f6; border: 1px solid var(--tpl-line); padding: 6px 8px; border-radius: 4px;
    }
    .preset-classic_a4 .tpl-logo { border-radius: 4px; }
    .preset-classic_a4 .tpl-foot { border-top: 2px solid #111827; padding-top: 10px; }

    /* ================= preset 2 — modern_minimal_saas ================= */
    .preset-modern_minimal_saas .tpl-sheet { border: 0; border-radius: 16px; padding: 34px 36px; }
    .preset-modern_minimal_saas .tpl-head { border-bottom: 3px solid var(--tpl-accent); padding-bottom: 16px; }
    .preset-modern_minimal_saas .tpl-logo { border-radius: 999px; }
    .preset-modern_minimal_saas .tpl-meta { gap: 8px; }
    .preset-modern_minimal_saas .tpl-pill { background: color-mix(in srgb, var(--tpl-accent) 12%, #fff); border-color: transparent; color: var(--tpl-accent); }
    .preset-modern_minimal_saas .tpl-box { border: 0; background: #f8fafc; border-radius: 12px; }
    .preset-modern_minimal_saas .tpl-table th { background: var(--tpl-accent); color: #fff; border: 0; }
    .preset-modern_minimal_saas .tpl-table td { border: 0; border-bottom: 1px solid #e5e7eb; }
    .preset-modern_minimal_saas .tpl-table tr:nth-child(even) td { background: #f8fafc; }
    .preset-modern_minimal_saas .tpl-table tfoot td { background: color-mix(in srgb, var(--tpl-accent) 10%, #fff); border: 0; }
    .preset-modern_minimal_saas .tpl-note { border-radius: 10px; border-left-width: 4px; }
    .preset-modern_minimal_saas .tpl-foot { border-top: 1px solid #e5e7eb; padding-top: 12px; }
    .preset-modern_minimal_saas .tpl-sign span { border-top: 2px solid var(--tpl-accent); }

    /* ================= preset 3 — thermal_80mm ================= */
    .preset-thermal_80mm body.tpl-doc,
    body.tpl-doc.preset-thermal_80mm { background: #fff; padding: 6px; }
    .preset-thermal_80mm .tpl-sheet {
        border: 0; box-shadow: none; padding: 6px 4px; font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
    }
    .preset-thermal_80mm .tpl-head { flex-direction: column; text-align: center; gap: 6px; }
    .preset-thermal_80mm .tpl-brand { flex-direction: column; gap: 4px; }
    .preset-thermal_80mm .tpl-logo { width: 34px; height: 34px; font-size: 15px; border-radius: 0; background: #111827; }
    .preset-thermal_80mm .tpl-titleblock { text-align: center; }
    .preset-thermal_80mm .tpl-docno { font-size: 16px; }
    .preset-thermal_80mm .tpl-meta { justify-content: center; }
    .preset-thermal_80mm .tpl-pill { border: 0; background: transparent; padding: 0; }
    .preset-thermal_80mm .tpl-pill::before { content: "[ "; }
    .preset-thermal_80mm .tpl-pill::after { content: " ]"; }
    .preset-thermal_80mm .tpl-gst { border-style: dashed; flex-direction: column; gap: 2px; text-align: center; }
    .preset-thermal_80mm .tpl-parties { grid-template-columns: 1fr; gap: 6px; }
    .preset-thermal_80mm .tpl-box { border: 0; border-top: 1px dashed #111827; border-bottom: 1px dashed #111827; padding: 6px 2px; }
    .preset-thermal_80mm .tpl-table { margin-top: 8px; }
    .preset-thermal_80mm .tpl-table thead { display: none; }
    .preset-thermal_80mm .tpl-table,
    .preset-thermal_80mm .tpl-table tbody,
    .preset-thermal_80mm .tpl-table tr,
    .preset-thermal_80mm .tpl-table td { display: block; width: 100%; border: 0; }
    .preset-thermal_80mm .tpl-table tr { border-bottom: 1px dashed #111827; padding: 5px 0; }
    .preset-thermal_80mm .tpl-table td { padding: 1px 0; text-align: left !important; }
    .preset-thermal_80mm .tpl-table td::before { content: attr(data-label) ": "; font-weight: 700; }
    .preset-thermal_80mm .tpl-table tfoot td { background: transparent; border-top: 3px double #111827; }
    .preset-thermal_80mm .tpl-note { border-left: 0; border-top: 1px dashed #111827; border-bottom: 1px dashed #111827; background: transparent; text-align: center; }
    .preset-thermal_80mm .tpl-foot { flex-direction: column; align-items: center; gap: 10px; border-top: 1px dashed #111827; padding-top: 8px; }
    .preset-thermal_80mm .tpl-terms { max-width: 100%; text-align: center; }
    .preset-thermal_80mm .tpl-sign { gap: 10px; }
    .preset-thermal_80mm .tpl-sign span { border-top: 1px dashed #111827; min-width: 64px; }

    /* ================= preset 4 — detailed_traceability ================= */
    .preset-detailed_traceability .tpl-sheet { border: 1px solid #111827; outline: 3px double #111827; outline-offset: -7px; }
    .preset-detailed_traceability .tpl-trace,
    .preset-detailed_traceability .tpl-qa { display: block; }
    .preset-detailed_traceability .tpl-table th { background: #111827; color: #fff; border-color: #111827; }
    .preset-detailed_traceability .tpl-meta { border-bottom: 1px solid #111827; padding-bottom: 8px; }
    .preset-detailed_traceability .tpl-foot { border-top: 3px double #111827; padding-top: 10px; }

    /* ================= print ================= */
    @page { size: {{ $paper === '80mm' ? '80mm auto' : $paper }}; margin: {{ $paper === '80mm' ? '4mm' : '10mm' }}; }
    @media print {
        body.tpl-doc { background: #fff; padding: 0; }
        .no-print { display: none !important; }
        .tpl-sheet { box-shadow: none; margin: 0; width: auto !important; min-height: 0 !important; }
    }
</style>
