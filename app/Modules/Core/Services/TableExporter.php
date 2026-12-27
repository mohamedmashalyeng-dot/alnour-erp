<?php

namespace App\Modules\Core\Services;

use App\Modules\Core\Support\Money;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Cell\EmptyCell;
use OpenSpout\Common\Entity\Cell\NumericCell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Color;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * One exporter for every list / statement screen: Excel (.xlsx, streamed), CSV (UTF-8 with BOM) and PDF.
 *
 * A "spec" is what a screen hands over:
 *   title    string                 shown as the document title and the sheet name (translated here)
 *   columns  list<[label, type]>    type: text | int | num | money | percent | date
 *   rows     iterable|Closure       each row is a list aligned with the columns; money is in minor units,
 *                                   percent in basis points (1500 = 15%)
 *   totals   list|null              optional last row, rendered in bold
 *   meta     list<string>           optional lines under the title (branch, period, filters)
 *
 * Text is never turned into a formula: XLSX text goes in as an explicit string cell and CSV text that starts
 * with = + - @ is prefixed (same rule as ReportExporter::safe()).
 */
class TableExporter
{
    public const FORMATS = ['xlsx', 'csv', 'pdf'];

    public function __construct(private PdfRenderer $pdf) {}

    public function download(string $format, array $spec): StreamedResponse
    {
        return match ($format) {
            'xlsx' => $this->xlsx($spec),
            'csv' => $this->csv($spec),
            'pdf' => $this->pdf($spec),
            default => abort(404),
        };
    }

    public function xlsx(array $spec): StreamedResponse
    {
        $columns = $this->columns($spec);
        $title = __((string) $spec['title']);

        return response()->streamDownload(function () use ($spec, $columns, $title) {
            $writer = new XlsxWriter;
            foreach ($this->widths($columns) as $i => $width) {
                $writer->getOptions()->setColumnWidth($width, $i + 1);
            }
            $writer->openToFile('php://output');
            $sheet = $writer->getCurrentSheet();
            $sheet->setName($this->sheetName($title));
            $sheet->setSheetView((new SheetView)->withRightToLeft(app()->getLocale() === 'ar')->withFreezeRow(2));

            $head = (new Style)->withFontBold(true)->withFontColor(Color::WHITE)->withBackgroundColor(Color::rgb(20, 23, 28));
            $writer->addRow(new Row(array_map(fn ($c) => new StringCell(__($c[0]), $head), $columns)));

            $money = '#,##0'.(Money::decimals() > 0 ? '.'.str_repeat('0', Money::decimals()) : '');
            $formats = ['money' => $money, 'int' => '#,##0', 'num' => '#,##0.00', 'percent' => '0.00'];
            $styles = [];
            foreach ($columns as $i => $c) {
                $styles[$i] = isset($formats[$c[1]]) ? (new Style)->withFormat($formats[$c[1]]) : null;
            }
            $bold = (new Style)->withFontBold(true)->withBackgroundColor(Color::rgb(241, 245, 249));

            foreach ($this->rows($spec) as $row) {
                $writer->addRow(new Row($this->cells($columns, $row, $styles)));
            }
            if (! empty($spec['totals'])) {
                $writer->addRow(new Row($this->cells($columns, $spec['totals'], array_fill(0, count($columns), $bold))));
            }
            $writer->close();
        }, $this->filename($title, 'xlsx'), ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    public function csv(array $spec): StreamedResponse
    {
        $columns = $this->columns($spec);
        $title = __((string) $spec['title']);

        return response()->streamDownload(function () use ($spec, $columns, $title) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel shows Arabic correctly
            fputcsv($out, array_map(fn ($c) => self::safe(__($c[0])), $columns), ',', '"', '\\');
            foreach ($this->rows($spec) as $row) {
                fputcsv($out, $this->plain($columns, $row, numeric: true), ',', '"', '\\');
            }
            if (! empty($spec['totals'])) {
                fputcsv($out, $this->plain($columns, $spec['totals'], numeric: true), ',', '"', '\\');
            }
            fclose($out);
        }, $this->filename($title, 'csv'), ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function pdf(array $spec): StreamedResponse
    {
        $columns = $this->columns($spec);
        $title = __((string) $spec['title']);
        $rows = [];
        foreach ($this->rows($spec) as $row) {
            $rows[] = $this->plain($columns, $row, numeric: false);
        }
        $html = view('documents.table', [
            'title' => $title,
            'company' => app(Settings::class)->get('company_name'),
            'meta' => array_map(fn ($m) => (string) $m, $spec['meta'] ?? []),
            'headings' => array_map(fn ($c) => __($c[0]), $columns),
            'rows' => $rows,
            'totals' => ! empty($spec['totals']) ? $this->plain($columns, $spec['totals'], numeric: false) : null,
            'numeric' => array_map(fn ($c) => in_array($c[1], ['int', 'num', 'money', 'percent'], true), $columns),
            'printedAt' => now()->format('Y-m-d H:i'),
        ])->render();
        $bytes = $this->pdf->render($html, $title, count($columns) > 6 ? 'A4-L' : 'A4');
        $name = $this->filename($title, 'pdf');

        return response()->streamDownload(function () use ($bytes) {
            echo $bytes;
        }, $name, ['Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store']);
    }

    /** Prevent CSV formula injection: text starting with = + - @ tab or CR is prefixed with an apostrophe. */
    public static function safe(string $v): string
    {
        return $v !== '' && in_array($v[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$v : $v;
    }

    /** @return list<array{0:string,1:string}> */
    private function columns(array $spec): array
    {
        return array_values(array_map(fn ($c) => [(string) $c[0], (string) ($c[1] ?? 'text')], $spec['columns']));
    }

    private function rows(array $spec): iterable
    {
        $rows = $spec['rows'];

        return $rows instanceof \Closure ? $rows() : $rows;
    }

    /** @param  array<int, ?Style>  $styles */
    private function cells(array $columns, array $row, array $styles): array
    {
        $cells = [];
        foreach ($columns as $i => $c) {
            $v = array_values($row)[$i] ?? null;
            $style = $styles[$i] ?? null;
            if ($v === null || $v === '') {
                $cells[] = new EmptyCell(null, $style);

                continue;
            }
            $cells[] = match ($c[1]) {
                'money' => new NumericCell((float) Money::toDecimal((int) $v), $style),
                'percent' => new NumericCell(round(((int) $v) / 100, 2), $style),
                'int' => new NumericCell((int) $v, $style),
                'num' => new NumericCell((float) $v, $style),
                default => new StringCell((string) $v, $style),
            };
        }

        return $cells;
    }

    /** @return list<string|int|float> for CSV (numeric: machine-readable) and PDF (human readable) */
    private function plain(array $columns, array $row, bool $numeric): array
    {
        $out = [];
        $values = array_values($row);
        foreach ($columns as $i => $c) {
            $v = $values[$i] ?? null;
            if ($v === null || $v === '') {
                $out[] = '';

                continue;
            }
            $out[] = match ($c[1]) {
                'money' => $numeric ? Money::toDecimal((int) $v) : Money::format((int) $v, false),
                'percent' => $numeric ? (string) round(((int) $v) / 100, 2) : number_format(((int) $v) / 100, 2).'%',
                'int' => $numeric ? (int) $v : number_format((int) $v),
                'num' => $numeric ? (float) $v : number_format((float) $v, 2),
                default => $numeric ? self::safe((string) $v) : (string) $v,
            };
        }

        return $out;
    }

    /** @return list<float> column widths from the headings (rows may be a one-shot generator, so they are not scanned) */
    private function widths(array $columns): array
    {
        $widths = [];
        foreach ($columns as $i => $c) {
            $base = mb_strlen(__($c[0])) + 4;
            $widths[$i] = (float) match ($c[1]) {
                'money', 'int', 'num', 'percent' => max($base, 14),
                'date' => max($base, 12),
                default => max($base, 18),
            };
        }

        return $widths;
    }

    private function sheetName(string $title): string
    {
        $name = trim(preg_replace('/[\\\\\/\?\*\[\]:]/u', ' ', $title));

        return mb_substr($name !== '' ? $name : 'Sheet1', 0, 31);
    }

    private function filename(string $title, string $ext): string
    {
        $slug = Str::slug($title);
        $slug = $slug !== '' ? $slug : 'export';

        return $slug.'-'.now()->format('Ymd-His').'.'.$ext;
    }
}
