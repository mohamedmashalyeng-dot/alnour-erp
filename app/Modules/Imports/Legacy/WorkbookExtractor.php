<?php

namespace App\Modules\Imports\Legacy;

use DateTimeInterface;
use OpenSpout\Reader\XLSX\Reader;

/**
 * Streams an .xlsx workbook (no formulas are executed) and writes one compact JSON file per sheet.
 *
 * - A sheet's first single-value row is its title (e.g. the branch name), the next row with 3+ values its header.
 * - Inventory sheets (date columns after "المخزن") keep the descriptive columns, plus the quantity sold over
 *   the daily columns (_sold) and the last sale date (_last_sale); the thousands of daily cells are not kept.
 * - Other sheets keep every non-empty cell keyed by its header.
 *
 * Big workbooks take minutes; the JSON is cached so the import can be re-run quickly.
 */
class WorkbookExtractor
{
    /** @return list<array{file:string, sheet:string, rows:int}> */
    public function extract(string $xlsx, string $outDir): array
    {
        if (! is_dir($outDir)) {
            mkdir($outDir, 0775, true);
        }
        $norm = fn ($c) => $c instanceof DateTimeInterface ? $c->format('Y-m-d') : (is_string($c) ? trim($c) : $c);
        $reader = new Reader();
        $reader->open($xlsx);
        $written = [];
        $n = 0;
        foreach ($reader->getSheetIterator() as $sheet) {
            $n++;
            $title = null;
            $header = null;
            $dateCols = [];
            $rows = [];
            foreach ($sheet->getRowIterator() as $rowNo => $row) {
                $cells = array_map($norm, $row->toArray());
                $nonEmpty = array_filter($cells, fn ($v) => $v !== '' && $v !== null);
                if ($header === null) {
                    if (count($nonEmpty) === 1 && $title === null) {
                        $title = (string) reset($nonEmpty);
                    } elseif (count($nonEmpty) >= 3) {
                        $header = $cells;
                        foreach ($cells as $i => $h) {
                            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $h)) {
                                $dateCols[$i] = (string) $h;
                            }
                        }
                    }

                    continue;
                }
                if (count($nonEmpty) < 2) {
                    continue;
                }
                $rec = ['_row' => $rowNo];
                if ($dateCols) {
                    $first = min(array_keys($dateCols));
                    foreach ($cells as $i => $v) {
                        if ($i < $first && (string) ($header[$i] ?? '') !== '' && $v !== '' && $v !== null) {
                            $rec[(string) $header[$i]] = $v;
                        }
                    }
                    $sold = 0.0;
                    $last = null;
                    foreach ($dateCols as $i => $d) {
                        $v = $cells[$i] ?? '';
                        // daily sales are numbers, or small sums typed as formulas ("=1+6+1")
                        $q = is_numeric($v) ? (float) $v
                            : (is_string($v) && preg_match('/^=\s*([\d+\-*\/(). ]+)$/', $v, $m) ? ArithmeticEvaluator::evaluate($m[1]) : null);
                        if ($q !== null) {
                            $sold += $q;
                            $last = $d;
                        }
                    }
                    $rec['_sold'] = $sold;
                    $rec['_last_sale'] = $last;
                } else {
                    foreach ($cells as $i => $v) {
                        if ($v !== '' && $v !== null) {
                            $rec[(string) ($header[$i] ?? '') !== '' ? (string) $header[$i] : "col$i"] = $v;
                        }
                    }
                }
                $rows[] = $rec;
            }
            $file = sprintf('%s/%02d.json', $outDir, $n);
            file_put_contents($file, json_encode(['sheet' => $sheet->getName(), 'title' => $title, 'rows' => $rows],
                JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
            $written[] = ['file' => $file, 'sheet' => $sheet->getName(), 'rows' => count($rows)];
        }
        $reader->close();

        return $written;
    }
}
