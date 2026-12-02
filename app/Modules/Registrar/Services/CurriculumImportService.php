<?php

namespace App\Modules\Registrar\Services;

use App\Modules\Registrar\Enums\ClassSchedule;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\CurriculumSubject;
use App\Modules\Registrar\Models\GradeLevel;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Models\Subject;
use Illuminate\Support\Facades\DB;

/**
 * Load a curriculum from the old system's printed curriculum (kept as CSV in database/data/curricula):
 * year, term (first_semester, second_semester, summer), subject code, title, lec/lab hours and units, prerequisites.
 * Subjects missing here are added as College subjects; subjects without units get the curriculum's hours and units.
 * Re-running updates the curriculum to the file (subjects not in it are removed).
 */
class CurriculumImportService
{
    /** @var array<int, string> notes for the person running it (e.g. a subject whose units differ) */
    public array $notes = [];

    /** @return array<int, array<string, string>> */
    public static function readCsv(string $path): array
    {
        $handle = fopen($path, 'r');
        $header = fgetcsv($handle, escape: '\\');
        $rows = [];
        while (($line = fgetcsv($handle, escape: '\\')) !== false) {
            $rows[] = array_combine($header, $line);
        }
        fclose($handle);

        return $rows;
    }

    /**
     * @param  array<int, array<string, string>>  $rows  from readCsv()
     * @param  array<string, array<int, string>>  $electiveOptions  slot code => option codes (e.g. GEEL 001A => [GEEL 001, ...])
     */
    public function import(Program $program, ClassSchedule $class, string $schoolYear, array $rows, array $electiveOptions = [], ?string $reference = null): Curriculum
    {
        $this->notes = [];

        return DB::transaction(function () use ($program, $class, $schoolYear, $rows, $electiveOptions, $reference) {
            $suggested = Curriculum::suggestCodeAndName($program, null, $schoolYear, $class);
            $curriculum = Curriculum::query()->firstOrCreate(
                ['program_id' => $program->id, 'class_schedule' => $class, 'effective_school_year' => $schoolYear, 'major' => null],
                ['code' => $suggested['code'], 'name' => $suggested['name'], 'reference' => $reference, 'is_active' => true],
            );

            $levels = GradeLevel::query()->where('department', Department::College)->pluck('id', 'code');
            $kept = [];
            $order = [];
            $lines = [];
            foreach ($rows as $row) {
                $subject = $this->subject($row);
                $termType = TermType::from($row['term']);
                $levelId = $levels['COL'.$row['year']];
                $key = "{$levelId}|{$termType->value}";
                $order[$key] = ($order[$key] ?? 0) + 1;

                $line = CurriculumSubject::query()->updateOrCreate(
                    ['curriculum_id' => $curriculum->id, 'subject_id' => $subject->id],
                    ['grade_level_id' => $levelId, 'term_type' => $termType, 'sort_order' => $order[$key]],
                );
                $kept[] = $line->id;
                $lines[] = [$line, $row];
            }

            CurriculumSubject::query()->where('curriculum_id', $curriculum->id)->whereNotIn('id', $kept)->get()->each->delete();

            // Prerequisites in the order printed, then elective options.
            foreach ($lines as [$line, $row]) {
                $codes = array_filter(array_map('trim', explode(',', (string) $row['prerequisites'])));
                $line->prerequisites()->detach();
                foreach ($codes as $code) {
                    if ($id = Subject::query()->where('code', $code)->value('id')) {
                        $line->prerequisites()->attach($id);
                    } else {
                        $this->notes[] = "{$row['code']}: prerequisite {$code} not found.";
                    }
                }
                $options = $electiveOptions[$row['code']] ?? [];
                $line->options()->sync(Subject::query()->whereIn('code', $options)->pluck('id')->all());
            }

            return $curriculum->load('subjects');
        });
    }

    /** The subject of a row: found by code (added if missing); units and hours filled in when it has none. */
    private function subject(array $row): Subject
    {
        $values = [
            'lec_hours' => (float) $row['lec_hours'], 'lab_hours' => (float) $row['lab_hours'],
            'lec_units' => (float) $row['lec_units'], 'lab_units' => (float) $row['lab_units'],
        ];
        $subject = Subject::query()->where('code', $row['code'])->first();
        if (! $subject) {
            $this->notes[] = "{$row['code']} {$row['title']}: added as a new subject.";

            return Subject::query()->create(['code' => $row['code'], 'name' => $row['title'], 'department' => Department::College, 'is_active' => true, ...$values]);
        }

        if ((float) $subject->lec_units + (float) $subject->lab_units <= 0) {
            $subject->fill($values)->save();
        } elseif ((float) $subject->lec_units !== $values['lec_units'] || (float) $subject->lab_units !== $values['lab_units']) {
            $this->notes[] = sprintf('%s: kept its units %s/%s (this curriculum says %s/%s).', $subject->code,
                (float) $subject->lec_units, (float) $subject->lab_units, $values['lec_units'], $values['lab_units']);
        }

        return $subject;
    }
}
