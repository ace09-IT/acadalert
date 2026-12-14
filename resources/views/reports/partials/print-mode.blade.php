{{-- Print styles for every end-of-term report preview (Academic Head, Admin,
     Counselor). The Print button now opens the generated PDF directly, so this
     block is kept as a fallback for Ctrl+P on the HTML preview page. --}}
<style>
@media print {
    @page { margin: 12mm; }

    /* Hide application chrome and interactive controls. */
    nav.navbar,
    #sidebar-wrapper,
    #sidebar-backdrop,
    footer,
    [data-page-header],
    .alert-dismissible,
    .btn,
    form,
    .no-print {
        display: none !important;
    }

    /* Let the report use the full page. */
    #wrapper { display: block !important; }
    #page-content-wrapper {
        padding-top: 0 !important;
        min-height: 0 !important;
        width: 100% !important;
    }
    #page-content-wrapper > .container-fluid { padding: 0 !important; }

    /* Ink-friendly palette in both light and dark themes. */
    :root, [data-bs-theme] { color-scheme: light !important; }
    body {
        background: #fff !important;
        color: #000 !important;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }
    .card, .card-body, .table, .table td, .table th, .list-group-item {
        background: #fff !important;
        color: #000 !important;
        border-color: #999 !important;
    }
    .card-header {
        background: #f1f3f5 !important;
        color: #000 !important;
        border-color: #999 !important;
    }
    .badge {
        background: #fff !important;
        color: #000 !important;
        border: 1px solid #6c757d !important;
    }
    a { color: #000 !important; text-decoration: none !important; }

    /* Keep report blocks intact across page breaks (rows stay atomic). */
    .card, tr, img { break-inside: avoid; page-break-inside: avoid; }
    h1, h2, h3, h4, h5, h6 { break-after: avoid; page-break-after: avoid; }
}
</style>