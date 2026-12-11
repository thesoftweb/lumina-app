@php
    $companyContacts = collect([
        $company?->tax_id ? "CNPJ {$company->tax_id}" : null,
        $company?->inep_code ? "INEP {$company->inep_code}" : null,
        $company?->phone,
        $company?->email,
    ])->filter()->implode(' · ');
    $logo = $company?->logoDataUri();
@endphp
<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $document->title }}{{ $document->subtitle ? ' - '.$document->subtitle : '' }}</title>
    @include('documents.issued.fonts')
    <style>
        :root { --ink: #111827; --muted: #6b7280; --line: #cbd5e1; --band: #f1f5f9; --accent: #0369a1; --alert: #fef2f2; --alert-ink: #b91c1c; }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Inter Variable', Inter, "Segoe UI", Arial, Helvetica, sans-serif; font-size: 10.5px; line-height: 1.35; color: var(--ink); background: #e2e8f0; }
        .toolbar { position: sticky; top: 0; z-index: 10; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; padding: 12px 16px; background: #0f172a; color: #f8fafc; }
        .toolbar strong { display: block; font-size: 14px; }
        .toolbar span { font-size: 12px; color: #cbd5e1; }
        .toolbar-actions { display: flex; gap: 8px; }
        .toolbar button { border: 0; border-radius: 8px; padding: 9px 16px; font: inherit; font-size: 13px; font-weight: 600; line-height: 1; cursor: pointer; background: #334155; color: #f8fafc; }
        .toolbar button.primary { background: #0ea5e9; color: #0f172a; }
        .sheet { width: {{ $document->landscape ? '297mm' : '210mm' }}; min-height: {{ $document->landscape ? '210mm' : '297mm' }}; margin: 24px auto; padding: 12mm; background: #fff; box-shadow: 0 10px 30px rgba(15, 23, 42, .15); }
        .doc-header { display: flex; align-items: flex-start; justify-content: space-between; gap: 16px; padding-bottom: 8px; margin-bottom: 12px; border-bottom: 2px solid var(--ink); }
        .school { display: flex; align-items: center; gap: 12px; }
        .school-logo { flex-shrink: 0; max-width: 56px; max-height: 56px; object-fit: contain; }
        .school-name { font-size: 14px; font-weight: 700; text-transform: uppercase; }
        .school-info { margin-top: 2px; font-size: 9px; color: var(--muted); }
        .doc-title { text-align: right; }
        .doc-title h1 { font-size: 15px; letter-spacing: .04em; text-transform: uppercase; color: var(--accent); }
        .doc-title div { font-size: 10px; }
        .rp-highlights { display: grid; grid-template-columns: repeat(auto-fit, minmax(120px, 1fr)); gap: 6px; margin-bottom: 12px; }
        .rp-highlight { padding: 6px 8px; border: 1px solid var(--line); border-radius: 4px; }
        .rp-highlight--alert { border-color: var(--alert-ink); background: var(--alert); }
        .rp-highlight-label, .rp-highlight-hint { font-size: 8.5px; color: var(--muted); text-transform: uppercase; letter-spacing: .04em; }
        .rp-highlight-hint { text-transform: none; letter-spacing: 0; }
        .rp-highlight-value { font-size: 13px; font-weight: 700; }
        .rp-section { margin-bottom: 14px; }
        .rp-title { padding: 4px 8px; font-size: 10px; letter-spacing: .06em; text-transform: uppercase; background: var(--band); border: 1px solid var(--line); border-bottom: 0; }
        .rp-description { padding: 4px 8px; font-size: 9.5px; color: var(--muted); border: 1px solid var(--line); border-bottom: 0; }
        .rp-table { width: 100%; border-collapse: collapse; }
        .rp-table th, .rp-table td { padding: 3px 6px; border: 1px solid var(--line); text-align: left; vertical-align: top; }
        .rp-table th { font-size: 8.5px; letter-spacing: .04em; text-transform: uppercase; color: var(--muted); background: #fff; }
        .rp-table thead { display: table-header-group; }
        .rp-table tr { break-inside: avoid; }
        .rp-table tfoot td { font-weight: 700; background: var(--band); }
        .rp-num { text-align: right !important; white-space: nowrap; }
        .rp-alert td { background: var(--alert); color: var(--alert-ink); font-weight: 600; }
        .rp-muted, .rp-empty, .rp-note { color: var(--muted); }
        .rp-empty { padding: 16px 0; font-size: 12px; }
        .rp-note { margin-top: 8px; font-size: 9px; }
        .doc-footer { display: flex; justify-content: space-between; margin-top: 14px; padding-top: 6px; font-size: 8.5px; color: var(--muted); border-top: 1px solid var(--line); }
        @page { size: A4 {{ $document->landscape ? 'landscape' : 'portrait' }}; margin: 10mm; }
        @media print {
            body { background: #fff; }
            .toolbar { display: none; }
            .sheet { width: auto; min-height: 0; margin: 0; padding: 0; box-shadow: none; }
            .rp-new-page { break-before: page; }
            .rp-title, .rp-table tfoot td, .rp-alert td, .rp-highlight--alert { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        }
        @media screen and (max-width: 840px) {
            .sheet { width: auto; min-height: 0; margin: 0; padding: 16px; box-shadow: none; }
            .rp-scroll { overflow-x: auto; }
        }
    </style>
</head>

<body>
    <div class="toolbar">
        <div>
            <strong>{{ $document->title }}</strong>
            <span>Para gerar o PDF, escolha "Salvar como PDF" no destino da impressão.</span>
        </div>
        <div class="toolbar-actions">
            <button type="button" onclick="window.close()">Fechar</button>
            <button type="button" class="primary" onclick="window.print()">Imprimir / Salvar em PDF</button>
        </div>
    </div>

    <main class="sheet">
        <header class="doc-header">
            <div class="school">
                @if ($logo)
                    <img class="school-logo" src="{{ $logo }}" alt="Logo {{ $company->name }}">
                @endif
                <div>
                    <div class="school-name">{{ $company?->name ?? 'Instituição de ensino' }}</div>
                    @if ($companyContacts)
                        <div class="school-info">{{ $companyContacts }}</div>
                    @endif
                </div>
            </div>
            <div class="doc-title">
                <h1>{{ $document->title }}</h1>
                @if ($document->subtitle)
                    <div>{{ $document->subtitle }}</div>
                @endif
            </div>
        </header>

        @include('reports.partials.document', ['document' => $document])

        <footer class="doc-footer">
            <span>Gerado em {{ now()->format('d/m/Y') }} às {{ now()->format('H:i') }} por {{ $generatedBy }}</span>
            <span>{{ $company?->name }}</span>
        </footer>
    </main>

    @if ($autoPrint)
        <script>
            window.addEventListener('load', () => document.fonts.ready.then(() => window.print()));
        </script>
    @endif
</body>

</html>
