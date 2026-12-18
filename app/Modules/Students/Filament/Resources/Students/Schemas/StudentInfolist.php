<?php

namespace App\Modules\Students\Filament\Resources\Students\Schemas;

use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class StudentInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Section::make('Student')
                    ->columnSpan(2)
                    ->columns(3)
                    ->schema([
                        TextEntry::make('student_no')->label(fn ($record) => $record->is_temporary ? 'Temporary ID' : 'Student no.')->weight('bold')->copyable()
                            ->helperText(fn ($record) => $record->is_temporary ? 'Not enrolled yet: the official student number is issued on enrollment.'
                                : ($record->temporary_no ? "Temporary ID was {$record->temporary_no}" : null)),
                        TextEntry::make('lrn')->label('LRN')->placeholder('-'),
                        TextEntry::make('status')->badge(),
                        TextEntry::make('full_name')->label('Name')->columnSpan(2),
                        TextEntry::make('sex'),
                        TextEntry::make('nationality')->placeholder('Filipino'),
                        TextEntry::make('birthdate')->date('F j, Y')->placeholder('-'),
                        TextEntry::make('age')
                            ->state(fn ($record) => $record->birthdate?->age)
                            ->placeholder('-'),
                    ]),
                Section::make()
                    ->columnSpan(1)
                    ->schema([
                        ImageEntry::make('photo_path')
                            ->hiddenLabel()
                            ->disk('public')
                            ->circular()
                            ->imageSize(140)
                            ->placeholder('No photo'),
                    ]),
                // School record: changed only through Admission > Change critical info.
                Section::make('School record')
                    ->columnSpan(1)
                    ->schema([
                        TextEntry::make('program.code')->label('Course / strand')->placeholder('-')
                            ->formatStateUsing(fn ($record) => "{$record->program->code} - {$record->program->name}"),
                        TextEntry::make('curriculum.label')->label('Curriculum')->placeholder('-'),
                        TextEntry::make('gradeLevel.name')->label('Year level')->placeholder('-'),
                        TextEntry::make('regularity')->badge()->placeholder('-'),
                        TextEntry::make('entry_status')->label('Entry status')->badge()->placeholder('-'),
                        TextEntry::make('entryTerm.name')->label('Admitted in')->placeholder('-'),
                        TextEntry::make('last_school')->label('Last school attended')->placeholder('-')
                            ->visible(fn ($record) => filled($record->last_school)),
                    ]),
                Section::make('Contact')
                    ->columnSpan(2)
                    ->columns(2)
                    ->schema([
                        TextEntry::make('address')->placeholder('-')->columnSpanFull(),
                        TextEntry::make('contact_no')->label('Contact no.')->placeholder('-'),
                        TextEntry::make('email')->placeholder('-'),
                    ]),
                Section::make('DepEd learner information')
                    ->columnSpanFull()
                    ->columns(['default' => 1, 'md' => 4])
                    ->collapsible()
                    ->collapsed()
                    ->schema([
                        TextEntry::make('birthplace')->label('Place of birth')->placeholder('-'),
                        TextEntry::make('mother_tongue')->label('Mother tongue')->placeholder('-'),
                        TextEntry::make('ethnic_group')->label('IP (ethnic group)')->placeholder('-'),
                        TextEntry::make('religion')->placeholder('-'),
                        TextEntry::make('house_street')->label('House # / Street')->placeholder('-'),
                        TextEntry::make('barangay')->placeholder('-'),
                        TextEntry::make('city')->label('Municipality / City')->placeholder('-'),
                        TextEntry::make('province')->placeholder('-'),
                        TextEntry::make('last_school_deped_id')->label('Last school ID')->placeholder('-'),
                        TextEntry::make('last_school_address')->label('Last school address')->placeholder('-')->columnSpan(['md' => 2]),
                        TextEntry::make('last_school_average')->label('General average there')->placeholder('-'),
                    ]),
            ]);
    }
}
