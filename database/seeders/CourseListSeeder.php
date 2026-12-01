<?php

namespace Database\Seeders;

use App\Modules\Registrar\Enums\ClassSchedule;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Models\Program;
use Illuminate\Database\Seeder;

/**
 * Courses from the old system's course listing (E:\COURSES.pdf, printed 2026-12-01, 123 courses), kept in
 * database/data/courses-2026-12-01.csv: code, name, major, classification, college offering, class.
 *
 * - College, TVET and Lithan courses are College programs. The listing's Senior High seamless courses are not
 *   added: Senior High offers only Academics and Tech Pro (private or public).
 * - "BFA ID" is listed twice (Industrial Design, Interior Design): "BFA ID (INDUSTRIAL)" / "BFA ID (INTERIOR)".
 * - Courses already here (same code, ignoring case / extra spaces) get the list's name and details; whether they are
 *   active is left as it is. Safe to re-run.
 */
class CourseListSeeder extends Seeder
{
    public const FILE = 'data/courses-2026-12-01.csv';

    /** @var array{added: int, updated: int, skipped: int} */
    public array $counts = ['added' => 0, 'updated' => 0, 'skipped' => 0];

    /** @return array<int, array<string, string>> */
    public static function rows(): array
    {
        $handle = fopen(database_path(self::FILE), 'r');
        $header = fgetcsv($handle, escape: '\\');
        $rows = [];
        while (($line = fgetcsv($handle, escape: '\\')) !== false) {
            $rows[] = array_combine($header, $line);
        }
        fclose($handle);

        return $rows;
    }

    private static function key(string $code): string
    {
        return mb_strtoupper(trim(preg_replace('/\s+/', ' ', $code)));
    }

    public function run(): void
    {
        $existing = Program::withTrashed()->get()->keyBy(fn (Program $p) => self::key($p->code));

        foreach (self::rows() as $row) {
            $department = Department::from($row['department']);
            // Senior High offers only Academics and Tech Pro: the listing's Senior High courses are not added.
            if ($department === Department::SeniorHigh) {
                $this->counts['skipped']++;

                continue;
            }
            $values = [
                'name' => $row['name'],
                'major' => $row['major'] !== '' ? $row['major'] : null,
                'classification' => $row['classification'] ?: null,
                'offering' => $row['offering'] ?: null,
                'class_schedule' => ClassSchedule::tryFrom($row['class_schedule']),
                'department' => $department,
            ];

            if ($program = $existing->get(self::key($row['code']))) {
                $program->fill($values)->save();
                $this->counts['updated']++;

                continue;
            }

            Program::query()->create([...$values, 'code' => $row['code'], 'is_active' => $department !== Department::SeniorHigh]);
            $this->counts['added']++;
        }

        $this->command?->info("Courses: {$this->counts['added']} added, {$this->counts['updated']} updated, {$this->counts['skipped']} Senior High skipped.");
    }
}
