<?php

namespace App\Modules\Registrar\Filament\Pages\Graduates;

use App\Modules\Registrar\Enums\GraduationHonor;
use App\Modules\Registrar\Filament\Pages\Reports\EnrollmentReport;
use App\Modules\Registrar\Services\GraduationService;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use UnitEnum;

/**
 * Registrar > Graduates (old system's GRADUATES menu): Graduates Management, Candidates for Graduation and Search
 * Records. Tables with a Print button like the Enrollment reports; listed in the sidebar by RegistrarMenu. Recording
 * or revoking a graduation needs registrar.documents.
 */
abstract class GraduatesReport extends EnrollmentReport
{
    protected static string|UnitEnum|null $navigationGroup = 'Registrar';

    protected static bool $shouldRegisterNavigation = false;

    private ?GraduationService $graduations = null;

    public static function canRecord(): bool
    {
        return (bool) auth()->user()?->can('registrar.documents');
    }

    protected function graduations(): GraduationService
    {
        return $this->graduations ??= app(GraduationService::class);
    }

    /** @return array<int, Component> date, honors, CHED Special Order no., remarks */
    protected static function graduationFields(): array
    {
        return [
            DatePicker::make('graduated_on')->label('Date of graduation')->required()->default(now()->toDateString()),
            Select::make('honor')->label('Honors')->options(GraduationHonor::class)->placeholder('None'),
            TextInput::make('special_order_no')->label('Special Order no. (CHED)')->maxLength(60),
            Textarea::make('remarks')->rows(2)->maxLength(1000),
        ];
    }
}
