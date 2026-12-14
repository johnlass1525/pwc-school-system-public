<?php

namespace App\Modules\Students\Filament\Pages\Admission;

use App\Modules\Students\Models\Student;
use Filament\Forms\Components\Select;

/** A searchable student picker (student no. or name) for the Admission pages that work on one student. */
trait PicksStudent
{
    protected function studentSelect(): Select
    {
        return Select::make('student_id')
            ->label('Student')
            ->placeholder('Search student no. or name')
            ->searchable()
            ->live()
            ->getSearchResultsUsing(fn (string $search) => Student::query()
                ->where(fn ($q) => $q->where('student_no', 'like', "%{$search}%")->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('first_name', 'like', "%{$search}%"))
                ->orderBy('last_name')->orderBy('first_name')->limit(25)->get()
                ->mapWithKeys(fn (Student $s) => [$s->id => "{$s->student_no} - {$s->full_name}"])->all())
            ->getOptionLabelUsing(fn ($value) => ($s = Student::query()->find($value)) ? "{$s->student_no} - {$s->full_name}" : null);
    }

    protected function student(): ?Student
    {
        $id = $this->data['student_id'] ?? null;

        return $id ? Student::query()->with(['program', 'gradeLevel'])->find($id) : null;
    }
}
