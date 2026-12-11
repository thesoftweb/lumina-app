<?php

namespace App\Reports;

use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Excel do relatório: uma aba por tabela, ou uma aba só para as tabelas que compartilham $sheet. */
class Spreadsheet
{
    public static function download(ReportDocument $document, string $filename): StreamedResponse
    {
        return response()->streamDownload(function () use ($document): void {
            $writer = new Writer;
            $writer->openToFile('php://output');
            $bold = (new Style)->setFontBold();
            $first = true;

            foreach (self::sheets($document) as $name => $tables) {
                if ($first) {
                    $writer->getCurrentSheet()->setName($name);
                    $first = false;
                } else {
                    $writer->addNewSheetAndMakeItCurrent()->setName($name);
                }

                $head = $tables[0];
                $group = $head->groupLabel;
                $writer->addRow(Row::fromValues([...($group ? [$group] : []), ...array_values($head->columns)], $bold));

                foreach ($tables as $table) {
                    foreach ($table->rows as $row) {
                        $writer->addRow(Row::fromValues([...($group ? [$table->title] : []), ...self::values($table, $row)]));
                    }

                    if ($table->totals) {
                        $writer->addRow(Row::fromValues([...($group ? [$table->title] : []), ...self::values($table, $table->totals)], $bold));
                    }
                }
            }

            $writer->close();
        }, $filename.'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /** @return array<string, list<ReportTable>> */
    private static function sheets(ReportDocument $document): array
    {
        $sheets = [];

        foreach ($document->tables as $index => $table) {
            $name = self::sheetName($table->sheet ?? $table->title ?? $document->title, $index);
            $sheets[$name][] = $table;
        }

        return $sheets ?: [self::sheetName($document->title, 0) => [new ReportTable(null, ['info' => $document->title], [['info' => $document->emptyMessage]])]];
    }

    /** O Excel aceita até 31 caracteres e não aceita alguns símbolos no nome da aba. */
    private static function sheetName(string $name, int $index): string
    {
        $clean = trim(str_replace(['\\', '/', '?', '*', '[', ']', ':'], ' ', $name));

        return mb_substr($clean !== '' ? $clean : 'Planilha '.($index + 1), 0, 31);
    }

    /** @return list<mixed> */
    private static function values(ReportTable $table, array $row): array
    {
        return array_map(function (string $key) use ($table, $row): mixed {
            $value = $row[$key] ?? null;

            return match (true) {
                $value === null => '',
                $table->isNumeric($key) && is_numeric($value) => $table->formats[$key] === ReportTable::PERCENT ? round((float) $value, 4) : (float) $value,
                is_bool($value) => $value ? 'Sim' : 'Não',
                default => (string) $value,
            };
        }, array_keys($table->columns));
    }
}
