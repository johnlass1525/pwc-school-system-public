<?php

namespace App\Console\Commands;

use App\Modules\HR\Services\BiometricEnrollmentService;
use App\Modules\HR\Services\SecurityDutyImportService;
use App\Modules\HR\Services\SecurityMaintenanceImportService;
use Illuminate\Console\Command;
use mysqli;

class ImportSecurityMaintenance extends Command
{
    protected $signature = 'pwc:import-security-maintenance
        {legacy-root : Root folder of the legacy RFID application}
        {--apply : Save the import}
        {--rfid-only : Import card assignments for previously imported personnel}
        {--duties-only : Import legacy schedules, holidays and overtime approvals}';

    protected $description = 'Preview or import security and maintenance personnel and DTR history from the legacy RFID database';

    public function handle(SecurityMaintenanceImportService $importer, BiometricEnrollmentService $enrollments, SecurityDutyImportService $duties): int
    {
        if ($this->option('rfid-only') && $this->option('duties-only')) {
            $this->error('Choose only one import mode.');

            return self::FAILURE;
        }

        $root = realpath((string) $this->argument('legacy-root'));
        if ($root === false || ! is_file($root.'/include/connect.php')) {
            $this->error('The legacy RFID database connector was not found.');

            return self::FAILURE;
        }

        $conn = $this->connect($root);
        if ($conn === null) {
            $this->error('The legacy connector did not open a MySQL connection.');

            return self::FAILURE;
        }

        $conn->query("SET SESSION time_zone = '+08:00'");
        $conn->query('START TRANSACTION READ ONLY');
        if ($this->option('duties-only')) {
            $totals = $duties->import($conn, dryRun: ! $this->option('apply'));
            $conn->rollback();
            $this->info($this->option('apply') ? 'Duty import checked.' : 'Preview only. Add --apply to import.');
            $this->table(array_keys($totals), [array_values($totals)]);

            if ($totals['unmatched'] > 0) {
                $this->warn('Rows for personnel absent from the imported roster were skipped.');
            }

            return self::SUCCESS;
        }

        $profiles = $conn->query(
            'SELECT gm_id, gm_name, gm_type, gm_gender, status, created_at, rfid FROM guard_maintenance ORDER BY gm_id'
        )->fetch_all(MYSQLI_ASSOC);
        if ($this->option('rfid-only')) {
            $result = $this->importCards($profiles, $enrollments);
            $conn->rollback();

            return $result;
        }

        $cardCounts = array_count_values(array_filter(array_map('strval', array_column($profiles, 'rfid'))));
        $statement = $conn->prepare("SELECT inout_id, inout_all, log_type FROM timeinout
            WHERE all_id = ? OR ((all_id IS NULL OR all_id = '') AND rfid = ? AND ? <> '')
            ORDER BY inout_all, inout_id");

        $totals = ['created' => 0, 'matched' => 0, 'conflicts' => 0, 'photos' => 0, 'punches' => 0, 'unclassified' => 0, 'skipped_punches' => 0];
        foreach ($profiles as $profile) {
            $card = (string) $profile['rfid'];
            $fallback = ($cardCounts[$card] ?? 0) === 1 ? $card : '';
            $statement->execute([$profile['gm_id'], $fallback, $fallback]);
            $punches = $statement->get_result()->fetch_all(MYSQLI_ASSOC);
            $result = $importer->import($profile, $punches, $root.'/images/guard', dryRun: ! $this->option('apply'));
            foreach ($result as $key => $count) {
                $totals[$key] += $count;
            }
        }
        $conn->rollback();

        $this->info($this->option('apply') ? 'Import complete.' : 'Preview only. Add --apply to import.');
        $this->table(array_keys($totals), [array_values($totals)]);

        return $totals['conflicts'] === 0 ? self::SUCCESS : self::FAILURE;
    }

    /** @param list<array{gm_id: string, rfid: ?string, status: int|string}> $profiles */
    private function importCards(#[\SensitiveParameter] array $profiles, BiometricEnrollmentService $enrollments): int
    {
        $dryRun = ! $this->option('apply');
        $totals = [
            'assigned' => 0, 'unchanged' => 0, 'conflicts' => 0, 'inactive' => 0,
            'missing_profile' => 0, 'missing_card' => 0, 'invalid_card' => 0,
        ];
        $cards = array_map(fn (array $profile): string => strtoupper(trim((string) $profile['rfid'])), $profiles);
        $counts = array_count_values($cards);

        foreach ($profiles as $index => $profile) {
            $card = $cards[$index];
            $status = match (true) {
                (int) $profile['status'] !== 1 => 'inactive',
                $card === '' => 'missing_card',
                $counts[$card] > 1 => 'conflicts',
                default => $enrollments->importSecurityMaintenanceCard(trim($profile['gm_id']), $card, $dryRun),
            };
            $totals[$status]++;
        }

        $this->info($dryRun ? 'Preview only. Add --apply to assign the cards.' : 'RFID import complete.');
        $this->table(array_keys($totals), [array_values($totals)]);

        return $totals['conflicts'] + $totals['missing_profile'] + $totals['invalid_card'] === 0
            ? self::SUCCESS : self::FAILURE;
    }

    private function connect(string $root): ?mysqli
    {
        $original = [];
        foreach (['DB_HOST', 'DB_USER', 'DB_PASSWORD', 'DB_DATABASE', 'DB_PORT'] as $key) {
            $original[$key] = getenv($key);
            $legacy = getenv('RFID_'.$key);
            putenv($legacy === false ? $key : $key.'='.$legacy);
        }

        try {
            require $root.'/include/connect.php';

            return ($conn ?? null) instanceof mysqli ? $conn : null;
        } finally {
            foreach ($original as $key => $value) {
                putenv($value === false ? $key : $key.'='.$value);
            }
        }
    }
}
