<?php

namespace Database\Seeders;

use App\Modules\Registrar\Enums\ClassSchedule;
use Database\Seeders\Curricula\CurriculumDataSeeder;

/**
 * BSIT, College Evening (5 years), curriculum year 2021-2022
 * (from the school's prospectus, "COURSES CURRICULUM EVENING.pdf").
 *
 *   php artisan db:seed --class=BsitEveningCurriculum2021Seeder
 */
class BsitEveningCurriculum2021Seeder extends CurriculumDataSeeder
{
    protected function program(): array
    {
        return ['code' => 'BSIT', 'name' => 'Bachelor of Science in Information Technology'];
    }

    protected function schedule(): ClassSchedule
    {
        return ClassSchedule::Evening;
    }

    protected function schoolYear(): string
    {
        return '2021-2022';
    }

    protected function electiveOptions(): array
    {
        return self::geElectiveOptions();
    }

    protected function curriculum(): array
    {
        return [
            'COL1' => [
                'first_semester' => [
                    ['ITCC 001', 'Introduction to Computing', 36, 18, 2, 1, []],
                    ['GECC 001', 'Understanding the Self', 54, 0, 3, 0, []],
                    ['GECC 002', 'Purposive Communication', 54, 0, 3, 0, []],
                    ['PWC 001', 'Peace Education and Spirituality', 54, 0, 3, 0, []],
                    ['GEPE 001', 'Movement Enhancement', 36, 0, 2, 0, []],
                    ['NSTP 001', 'National Service Training Program 1', 54, 0, 3, 0, []],
                ],
                'second_semester' => [
                    ['ITCC 002', 'Computer Programming 1', 36, 18, 2, 1, []],
                    ['GECC 003', 'Readings in Philippine History', 54, 0, 3, 0, []],
                    ['GECC 004', 'Mathematics in the Modern World', 54, 0, 3, 0, []],
                    ['GECC 005', 'Ethics', 54, 0, 3, 0, []],
                    ['GEPE 002', 'Fitness Exercises', 36, 0, 2, 0, ['GEPE 001']],
                    ['NSTP 002', 'National Service Training Program 2', 54, 0, 3, 0, []],
                ],
                'summer' => [
                    ['ITBC 002', 'Pre-Calculus', 54, 0, 3, 0, []],
                    ['ITBC 003', 'General Biology', 36, 18, 2, 1, []],
                    ['ITBC 004', 'General Chemistry', 36, 18, 2, 1, []],
                    ['ITCC 003', 'Computer Programming 2', 36, 18, 2, 1, ['ITCC 002']],
                    ['ITBC 005', 'Physics', 36, 18, 2, 1, []],
                ],
            ],
            'COL2' => [
                'first_semester' => [
                    ['ITCC 004', 'Data Structure and Algorithms', 36, 18, 2, 1, ['ITCC 003']],
                    ['ITDC 002', 'Object Oriented Programming', 36, 18, 2, 1, ['ITCC 003']],
                    ['GECC 007', 'The Contemporary World', 54, 0, 3, 0, []],
                    ['GECC 008', 'Science, Technology and Society', 54, 0, 3, 0, []],
                    ['PWC 002', 'Personality Development and Individual Responsibility', 54, 0, 3, 0, []],
                    ['GEPE 003', 'Dance Theatre', 36, 0, 2, 0, ['GEPE 002', 'GEPE 001']],
                ],
                'second_semester' => [
                    ['ITCC 005', 'Information Management 1', 36, 18, 2, 1, ['ITCC 003']],
                    ['ITPC 009', 'Discrete Mathematics', 54, 0, 3, 0, []],
                    ['GECC 006', 'Art Appreciation', 54, 0, 3, 0, []],
                    ['GECC 009', 'Life and Works of Rizal', 54, 0, 3, 0, []],
                    ['GEEL 001A', 'GE Elective 1', 54, 0, 3, 0, []],
                    ['GEPE 004', 'Sports Nutrition', 36, 0, 2, 0, ['GEPE 001', 'GEPE 002']],
                ],
                'summer' => [
                    ['ITPC 011', 'Quantitative Methods', 54, 0, 3, 0, []],
                    ['GEEL 002A', 'GE Elective 2', 54, 0, 3, 0, []],
                ],
            ],
            'COL3' => [
                'first_semester' => [
                    ['ITDC 001', 'Web Systems and Technologies', 36, 18, 2, 1, ['ITCC 001']],
                    ['ITPC 001', 'Networking 1', 36, 18, 2, 1, ['ITCC 004']],
                    ['ITDC 005', 'Operating Systems Application', 36, 18, 2, 1, ['ITCC 004']],
                    ['ITPC 021', 'Human Computer Interaction 1', 36, 18, 2, 1, ['ITCC 002']],
                ],
                'second_semester' => [
                    ['ITPC 003', 'Integrative Programming and Technologies 1', 36, 18, 2, 1, ['ITDC 002']],
                    ['ITCC 006', 'Application Development and Emerging Technology', 36, 18, 2, 1, ['ITCC 003']],
                    ['ITPC 017', 'Systems Administration and Maintainance 1', 36, 18, 2, 1, ['ITPC 001']],
                    ['PWCIT 005', 'Human Computer Interaction 2', 36, 18, 2, 1, ['ITPC 021']],
                ],
                'summer' => [
                    ['ITDC 003', 'Accounting Principles', 54, 0, 3, 0, []],
                    ['ITPC 002', 'Social and Professional Issues', 54, 0, 3, 0, ['ITCC 001']],
                ],
            ],
            'COL4' => [
                'first_semester' => [
                    ['ITDC 004', 'I.T Project Management', 54, 0, 3, 0, []],
                    ['ITPC 016', 'Information Management 2', 36, 18, 2, 1, ['ITCC 005']],
                    ['ITPC 006', 'Networking 2', 36, 18, 2, 1, ['ITPC 001']],
                    // As printed: ITPC 007 requires ITPC 016, which is in the same semester.
                    ['ITPC 007', 'Information Assurance and Security 1', 36, 18, 2, 1, ['ITPC 016']],
                    ['GEEL 003', 'The Entrepreneurial Mind', 54, 0, 3, 0, []],
                ],
                'second_semester' => [
                    ['ITDC 010', 'Systems Development', 36, 18, 2, 1, ['ITCC 005']],
                    ['ITPC 005', 'Systems Integration and Architecture 1', 36, 18, 2, 1, ['ITPC 003']],
                    ['PWCIT 004', 'Customer Relationships Development', 54, 0, 3, 0, []],
                    ['PWCIT 002', 'Technopreneurship', 36, 18, 2, 1, []],
                    ['PWC 003', 'Philwomenian Identity', 54, 0, 3, 0, []],
                ],
                'summer' => [
                    ['ITPC 019', 'Capstone Project & Research 1', 54, 0, 3, 0, []],
                    ['ITPC 008', 'Information Assurance and Security 2', 36, 18, 2, 1, ['ITPC 007']],
                ],
            ],
            'COL5' => [
                'first_semester' => [
                    ['ITPC 020', 'Capstone Project & Research 2', 36, 18, 2, 1, ['ITPC 019']],
                    ['ITEC 005', 'Elective 1', 36, 18, 2, 1, []],
                    ['ITEC 006', 'Elective 2', 36, 18, 2, 1, []],
                    ['ITEC 007', 'Elective 3', 36, 18, 2, 1, []],
                ],
                'second_semester' => [
                    ['ITPC 014', 'Practicum', 18, 90, 1, 5, []],
                    ['ITEC 008', 'Elective 4', 36, 18, 2, 1, []],
                    ['PWC 004', 'Institutional Management Enterprise', 54, 0, 3, 0, ['GEEL 003']],
                ],
            ],
        ];
    }
}
