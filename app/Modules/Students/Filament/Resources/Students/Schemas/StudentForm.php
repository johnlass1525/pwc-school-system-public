<?php

namespace App\Modules\Students\Filament\Resources\Students\Schemas;

use App\Modules\Students\Enums\GuardianRelationship;
use App\Modules\Students\Enums\Sex;
use App\Modules\Students\Enums\StudentStatus;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class StudentForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Section::make('Personal information')
                    ->columnSpan(2)
                    ->columns(4)
                    ->schema([
                        TextInput::make('last_name')->required()->maxLength(100)->columnSpan(2),
                        TextInput::make('first_name')->required()->maxLength(100)->columnSpan(2),
                        TextInput::make('middle_name')->maxLength(100)->columnSpan(2),
                        TextInput::make('suffix')->maxLength(10)->placeholder('Jr., III'),
                        Select::make('sex')->options(Sex::class)->required(),
                        DatePicker::make('birthdate')->maxDate(now())->columnSpan(2),
                        TextInput::make('lrn')
                            ->label('LRN')
                            ->helperText('12-digit DepEd Learner Reference Number')
                            ->regex('/^\d{12}$/')
                            ->unique(ignoreRecord: true)
                            ->columnSpan(2),
                    ]),

                Section::make('Record')
                    ->columnSpan(1)
                    ->schema([
                        TextInput::make('student_no')
                            ->label('Student no.')
                            ->disabled()
                            ->dehydrated(false)
                            ->placeholder('Issued on save'),
                        Select::make('status')
                            ->options(StudentStatus::class)
                            ->default(StudentStatus::Active)
                            ->required()
                            ->hiddenOn('create'),
                        FileUpload::make('photo_path')
                            ->label('Photo')
                            ->image()
                            ->avatar()
                            ->disk('public')
                            ->directory('student-photos')
                            ->maxSize(2048),
                    ]),

                Section::make('Contact')
                    ->columnSpan(2)
                    ->columns(2)
                    ->schema([
                        TextInput::make('address')->maxLength(255)->columnSpanFull(),
                        TextInput::make('contact_no')->label('Contact no.')->tel()->maxLength(30),
                        TextInput::make('email')->email()->maxLength(255),
                    ]),

                // Guardians are entered here only when registering; afterwards use the Guardians tab.
                Section::make('Parents / guardians')
                    ->columnSpanFull()
                    ->visibleOn('create')
                    ->schema([
                        Repeater::make('guardians')
                            ->hiddenLabel()
                            ->defaultItems(0)
                            ->addActionLabel('Add parent / guardian')
                            ->schema([
                                Grid::make(6)->schema([
                                    TextInput::make('last_name')->required()->maxLength(100)->columnSpan(2),
                                    TextInput::make('first_name')->required()->maxLength(100)->columnSpan(2),
                                    Select::make('relationship')
                                        ->options(GuardianRelationship::class)
                                        ->required()
                                        ->columnSpan(2),
                                    TextInput::make('contact_no')->label('Contact no.')->tel()->maxLength(30)->columnSpan(2),
                                    TextInput::make('occupation')->maxLength(100)->columnSpan(2),
                                    Toggle::make('is_primary')->label('Primary contact')->inline(false),
                                ]),
                            ]),
                    ]),
            ]);
    }
}
