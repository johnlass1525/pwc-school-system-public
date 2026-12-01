<?php

namespace Database\Seeders;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Models\Subject;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * College subject listing from the old system (E:\LIST SUBJECTS.pdf, printed 2026-12-01, 2,453 subjects),
 * kept in database/data/college-subject-listing-2026-12-01.csv.
 *
 * - Subjects already in the system (same code, ignoring case and extra spaces) get the listing's title, subject
 *   group, category and class size; their department, units and hours are kept.
 * - New codes are added as College subjects. The listing has no units, so lec/lab units are 0 until set
 *   (Subjects page or the curriculum builder).
 * - Subjects not on the listing are left as they are.
 * - A code listed twice (GEHU 212A) takes the first row.
 * Safe to re-run.
 */
class CollegeSubjectListSeeder extends Seeder
{
    public const FILE = 'data/college-subject-listing-2026-12-01.csv';

    /** @var array{added: int, updated: int, unchanged: int} */
    public array $counts = ['added' => 0, 'updated' => 0, 'unchanged' => 0];

    public static function key(string $code): string
    {
        // Spaces matter ("BACC 108" Thesis 1 and "BACC108" Feasibility Study are different subjects); extra ones don't.
        return mb_strtoupper(trim(preg_replace('/\s+/', ' ', $code)));
    }

    /** @return array<string, array{code: string, title: string, category: ?string, group: ?string, min: ?int, max: ?int}> */
    public static function rows(): array
    {
        $handle = fopen(database_path(self::FILE), 'r');
        $header = fgetcsv($handle, escape: '\\');
        $rows = [];
        while (($line = fgetcsv($handle, escape: '\\')) !== false) {
            $r = array_combine($header, $line);
            $rows[self::key($r['code'])] ??= [
                'code' => $r['code'],
                'title' => $r['title'],
                'category' => $r['category'] !== '' ? $r['category'] : null,
                'group' => $r['group'] !== '' ? $r['group'] : null,
                'min' => $r['min_students'] !== '' ? (int) $r['min_students'] : null,
                'max' => $r['max_students'] !== '' ? (int) $r['max_students'] : null,
            ];
        }
        fclose($handle);

        return $rows;
    }

    public function run(): void
    {
        $existing = Subject::withTrashed()->get()->keyBy(fn (Subject $s) => self::key($s->code));

        DB::transaction(function () use ($existing) {
            foreach (self::rows() as $key => $row) {
                $values = [
                    'name' => mb_substr($row['title'], 0, 255),
                    'subject_group' => $row['group'] ? mb_substr($row['group'], 0, 100) : null,
                    'category' => $row['category'] ? mb_substr($row['category'], 0, 100) : null,
                    'min_students' => $row['min'],
                    'max_students' => $row['max'],
                ];

                if ($subject = $existing->get($key)) {
                    $subject->fill($values);
                    if ($subject->isDirty()) {
                        $subject->save();
                        $this->counts['updated']++;
                    } else {
                        $this->counts['unchanged']++;
                    }

                    continue;
                }

                Subject::query()->create([...$values, 'code' => $row['code'], 'department' => Department::College, 'is_active' => true]);
                $this->counts['added']++;
            }
        });

        $this->command?->info("Subjects: {$this->counts['added']} added, {$this->counts['updated']} updated, {$this->counts['unchanged']} unchanged.");
    }
}
