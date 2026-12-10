<?php

namespace App\Modules\Registrar\Filament\Pages\Graduates;

use App\Modules\Registrar\Enums\Department;
use App\Modules\Registrar\Enums\GraduationHonor;
use App\Modules\Registrar\Models\Graduation;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Graduates > Search Records: find graduates of any year by student ID, name or Special Order number, with a range of
 * graduation years, course and honors; read-only, with Print (e.g. the list of graduates of a batch).
 */
class SearchGraduateRecords extends GraduatesReport
{
    protected static ?string $title = 'Search Records';

    protected static ?string $slug = 'graduates/search';

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => Graduation::query()->with(['student', 'program']))
            ->defaultSort('graduated_on', 'desc')
            ->paginated([15, 30, 50, 100])->defaultPaginationPageOption(30)
            ->searchPlaceholder('Student ID, name or S.O. no.')
            ->emptyStateHeading('No graduate found')
            ->columns(GraduatesManagement::graduateColumns())
            ->filters([
                Filter::make('years')
                    ->schema([
                        TextInput::make('from')->label('Graduated from (year)')->numeric()->minValue(1900)->maxValue(9999),
                        TextInput::make('to')->label('to')->numeric()->minValue(1900)->maxValue(9999),
                    ])
                    ->columns(2)
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn (Builder $q, $from) => $q->where('graduated_on', '>=', "{$from}-01-01"))
                        ->when($data['to'] ?? null, fn (Builder $q, $to) => $q->where('graduated_on', '<=', "{$to}-12-31")))
                    ->indicateUsing(fn (array $data) => filled($data['from'] ?? null) || filled($data['to'] ?? null)
                        ? 'Graduated '.trim(($data['from'] ?? '…').' to '.($data['to'] ?? '…')) : null),
                GraduatesManagement::graduationProgramFilter(),
                SelectFilter::make('department')->options(Department::class),
                SelectFilter::make('honor')->label('Honors')->options(GraduationHonor::class),
            ]);
    }
}
