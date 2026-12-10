<?php

namespace App\Modules\Registrar\Enums;

use Filament\Support\Contracts\HasLabel;

/** Latin honors (College) and DepEd honors (Senior High, Junior High, Elementary) printed on graduation records. */
enum GraduationHonor: string implements HasLabel
{
    case SummaCumLaude = 'summa_cum_laude';
    case MagnaCumLaude = 'magna_cum_laude';
    case CumLaude = 'cum_laude';
    case WithHighestHonors = 'with_highest_honors';
    case WithHighHonors = 'with_high_honors';
    case WithHonors = 'with_honors';

    public function getLabel(): string
    {
        return match ($this) {
            self::SummaCumLaude => 'Summa Cum Laude',
            self::MagnaCumLaude => 'Magna Cum Laude',
            self::CumLaude => 'Cum Laude',
            self::WithHighestHonors => 'With Highest Honors',
            self::WithHighHonors => 'With High Honors',
            self::WithHonors => 'With Honors',
        };
    }
}
