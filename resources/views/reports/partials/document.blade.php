{{-- Corpo do relatório, igual na tela do painel e na impressão. Estilos: public/css/reports.css (tela) e reports/print (A4). --}}
@if ($document->highlights)
    <div class="rp-highlights">
        @foreach ($document->highlights as $highlight)
            <div @class(['rp-highlight', 'rp-highlight--alert' => $highlight['alert'] ?? false])>
                <div class="rp-highlight-label">{{ $highlight['label'] }}</div>
                <div class="rp-highlight-value">{{ $highlight['value'] }}</div>
                @if (filled($highlight['hint'] ?? null))
                    <div class="rp-highlight-hint">{{ $highlight['hint'] }}</div>
                @endif
            </div>
        @endforeach
    </div>
@endif

@if ($document->isEmpty())
    <p class="rp-empty">{{ $document->emptyMessage }}</p>
@endif

@foreach ($document->tables as $table)
    <section @class(['rp-section', 'rp-new-page' => $table->newPage && ! $loop->first])>
        @if ($table->title)
            <h2 class="rp-title">{{ $table->title }}</h2>
        @endif
        @if ($table->description)
            <p class="rp-description">{{ $table->description }}</p>
        @endif
        <div class="rp-scroll">
            <table class="rp-table">
                <thead>
                    <tr>
                        @foreach ($table->columns as $key => $label)
                            <th @class(['rp-num' => $table->isNumeric($key)])>{{ $label }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @forelse ($table->rows as $index => $row)
                        <tr @class(['rp-alert' => in_array($index, $table->alertRows, true)])>
                            @foreach ($table->columns as $key => $label)
                                <td @class(['rp-num' => $table->isNumeric($key)])>{{ $table->display($key, $row[$key] ?? null) }}</td>
                            @endforeach
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ count($table->columns) }}" class="rp-muted">{{ $table->empty }}</td>
                        </tr>
                    @endforelse
                </tbody>
                @if ($table->totals)
                    <tfoot>
                        <tr>
                            @foreach ($table->columns as $key => $label)
                                <td @class(['rp-num' => $table->isNumeric($key)])>{{ array_key_exists($key, $table->totals) ? $table->display($key, $table->totals[$key]) : '' }}</td>
                            @endforeach
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    </section>
@endforeach

@if ($document->note)
    <p class="rp-note">{{ $document->note }}</p>
@endif
