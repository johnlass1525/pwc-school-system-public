<?php

namespace Database\Seeders\Curricula;

use App\Modules\Registrar\Enums\ClassSchedule;
use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\TermType;
use App\Modules\Registrar\Models\Curriculum;
use App\Modules\Registrar\Models\CurriculumSubject;
use App\Modules\Registrar\Models\GradeLevel;
use App\Modules\Registrar\Models\Program;
use App\Modules\Registrar\Models\Subject;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Loads one curriculum (as printed on the school's prospectus) from plain data.
 * Subclasses only list the subjects. Safe to re-run: creates or updates the curriculum,
 * its subjects, prerequisites and elective options.
 */
abstract class CurriculumDataSeeder extends Seeder
{
    /** e.g. ['code' => 'BSIT', 'name' => 'Bachelor of Science in Information Technology'] */
    abstract protected function program(): array;

    abstract protected function schedule(): ClassSchedule;

    /** "2021-2022" */
    abstract protected function schoolYear(): string;

    /**
     * Year level code => term => rows of [code, title, lec hrs, lab hrs, lec units, lab units, prerequisites[]].
     *
     * @return array<string, array<string, array<int, array>>>
     */
    abstract protected function curriculum(): array;

    /** Elective slot code => options [code, title] (same hours/units as the slot). */
    protected function electiveOptions(): array
    {
        return [];
    }

    protected function major(): ?string
    {
        return null;
    }

    public function run(): void
    {
        DB::transaction(function () {
            $program = Program::query()->firstOrCreate(
                ['code' => $this->program()['code']],
                ['name' => $this->program()['name'], 'department' => Department::College],
            );

            $suggested = Curriculum::suggestCodeAndName($program, $this->major(), $this->schoolYear(), $this->schedule());
            $curriculum = Curriculum::query()->firstOrCreate(
                ['program_id' => $program->id, 'class_schedule' => $this->schedule(), 'effective_school_year' => $this->schoolYear(), 'major' => $this->major()],
                [...$suggested, 'is_active' => true],
            );

            $subjects = [];
            foreach ($this->curriculum() as $levelCode => $terms) {
                $level = GradeLevel::query()->where('code', $levelCode)->firstOrFail();

                foreach ($terms as $term => $rows) {
                    foreach ($rows as $order => [$code, $title, $lecHrs, $labHrs, $lecUnits, $labUnits]) {
                        $subjects[$code] = $this->subject($code, $title, $lecHrs, $labHrs, $lecUnits, $labUnits);

                        CurriculumSubject::query()->updateOrCreate(
                            ['curriculum_id' => $curriculum->id, 'subject_id' => $subjects[$code]->id],
                            ['grade_level_id' => $level->id, 'term_type' => TermType::from($term), 'sort_order' => $order + 1],
                        );
                    }
                }
            }

            // Prerequisites and elective options, once every subject exists.
            foreach ($this->curriculum() as $terms) {
                foreach ($terms as $rows) {
                    foreach ($rows as [$code, , , , , , $prerequisites]) {
                        $line = $curriculum->subjects()->where('subject_id', $subjects[$code]->id)->firstOrFail();

                        // Detach then attach keeps the printed order (pivot id = order).
                        $wanted = collect($prerequisites)->map(fn ($p) => $subjects[$p]->id)->all();
                        if ($line->prerequisites()->orderBy('curriculum_subject_prerequisites.id')->pluck('subjects.id')->all() !== $wanted) {
                            $line->prerequisites()->detach();
                            $line->prerequisites()->attach($wanted);
                        }

                        $options = collect($this->electiveOptions()[$code] ?? [])
                            ->map(fn ($o) => $this->subject($o[0], $o[1], 54, 0, 3, 0)->id)
                            ->all();
                        if ($line->options()->orderBy('curriculum_subject_options.id')->pluck('subjects.id')->all() !== $options) {
                            $line->options()->detach();
                            $line->options()->attach($options);
                        }
                    }
                }
            }
        });
    }

    private function subject(string $code, string $title, float $lecHrs, float $labHrs, float $lecUnits, float $labUnits): Subject
    {
        return Subject::query()->updateOrCreate(['code' => $code], [
            'name' => $title,
            'department' => Department::College,
            'lec_hours' => $lecHrs,
            'lab_hours' => $labHrs,
            'lec_units' => $lecUnits,
            'lab_units' => $labUnits,
            'subject_group' => static::group($code),
            'is_active' => true,
        ]);
    }

    /** Subject group from the code prefix (editable later under Subjects). */
    protected static function group(string $code): string
    {
        return match (strtok($code, ' ')) {
            'ITCC', 'ITBC' => 'Basic ITE Core Courses',
            'ITPC', 'ITDC' => 'Professional Courses',
            'ITEC' => 'Electives',
            'GECC' => 'General Education Courses',
            'GEEL' => 'GE Electives',
            'GEPE' => 'PE',
            'NSTP' => 'NSTP',
            default => 'Institutional and Institutional Professional Requirements', // PWC, PWCIT
        };
    }

    /** GE elective options shared by the school's curricula. */
    protected static function geElectiveOptions(): array
    {
        return [
            'GEEL 001A' => [
                ['GEEL 001', 'Gender and Society'],
                ['GEEL 001B', 'GE Elective 1 (Environmental Science)'],
                ['GEEL 001C', "GE Elective 1 (People and the Earth's Ecosystem)"],
            ],
            'GEEL 002A' => [
                ['GEEL 002', 'GE Elective 2 (Philippine Indigenous Communities)'],
                ['GEEL 002B', 'GE Elective 2 (Philippine Popular Culture)'],
                ['GEEL 002C', 'GE Elective 2 (Indigenous Creative Crafts)'],
            ],
        ];
    }
}
