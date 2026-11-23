<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Modules\Core\Permissions;
use App\Modules\Imports\Legacy\AlNourImporter;
use App\Modules\Imports\Legacy\WorkbookExtractor;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Auth;

/**
 * One-off migration of Al Nour Optical's Excel workbooks into the ERP.
 *
 *   php artisan erp:import-alnour --workbook="Al Nour.xlsx" --inventory="جرد النور.xlsx"
 *
 * Reading the big inventory workbook takes several minutes; the extracted JSON is cached under
 * storage/app/private/legacy-import so a re-run is quick. Safe to re-run: nothing is imported twice.
 */
class ImportAlNour extends Command
{
    protected $signature = 'erp:import-alnour
        {--workbook= : invoices/expenses workbook (.xlsx)}
        {--inventory= : stock workbook (.xlsx)}
        {--cache= : folder for the extracted sheets (default storage/app/private/legacy-import)}
        {--user= : email of the administrator recorded as the importer}';

    protected $description = 'Import Al Nour Optical\'s old Excel workbooks (products, stock, customers, prescriptions, archive).';

    public function handle(WorkbookExtractor $extractor, AlNourImporter $importer): int
    {
        $user = $this->option('user')
            ? User::where('email', $this->option('user'))->first()
            : User::role(Permissions::SUPER_ADMIN_ROLE)->orderBy('id')->first();
        if (! $user) {
            $this->error('No administrator found. Create one with: php artisan erp:create-admin');

            return self::FAILURE;
        }
        Auth::login($user);

        $cache = $this->option('cache') ?: storage_path('app/private/legacy-import');
        $sheets = [];
        foreach (['workbook' => 'workbook', 'inventory' => 'inventory'] as $opt => $dir) {
            $file = $this->option($opt);
            $target = "$cache/$dir";
            if ($file) {
                if (! is_file($file)) {
                    $this->error("File not found: $file");

                    return self::FAILURE;
                }
                if (! glob("$target/*.json")) {
                    $this->info("Reading $file (this can take several minutes)…");
                    foreach ($extractor->extract($file, $target) as $s) {
                        $this->line("  {$s['sheet']}: {$s['rows']} rows");
                    }
                }
            }
            foreach (glob("$target/*.json") ?: [] as $json) {
                $sheet = json_decode(file_get_contents($json), true);
                $sheets[$sheet['sheet']] = $sheet;
            }
        }
        if (! $sheets) {
            $this->error('Nothing to import: pass --workbook and/or --inventory.');

            return self::FAILURE;
        }

        $started = microtime(true);
        $report = $importer->run($sheets, fn ($m) => $this->info($m));

        foreach ($report as $group => $lines) {
            $this->newLine();
            $this->line("<options=bold>$group</>");
            foreach ($lines as $label => $n) {
                $this->line(sprintf('  %-55s %s', $label, is_int($n) ? number_format($n) : $n));
            }
        }
        if ($importer->warnings) {
            $this->newLine();
            $this->warn(count($importer->warnings).' rows were not imported, e.g.:');
            foreach (array_slice($importer->warnings, 0, 10) as $w) {
                $this->line('  - '.$w);
            }
        }
        $this->newLine();
        $this->info(sprintf('Done in %.0f s.', microtime(true) - $started));

        return self::SUCCESS;
    }
}
