<?php

namespace App\Modules\Accounts\Http\Controllers;

use App\Models\User;
use App\Modules\Accounts\Services\LoginActivityReport;
use Filament\Facades\Filament;
use Filament\Support\Facades\FilamentTimezone;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use OwenIt\Auditing\Models\Audit;

class LoginActivityPrintController
{
    public function __invoke(Request $request, string $account): Response
    {
        $viewer = $request->user();
        abort_unless($viewer instanceof User && $viewer->canAccessPanel(Filament::getPanel('admin')), 403);
        $isOwnAccount = (string) $viewer->getKey() === $account;
        abort_unless($isOwnAccount || $viewer->hasRole('super_admin'), 403);

        $selected = $isOwnAccount ? $viewer : User::query()->findOrFail($account);
        $filters = Validator::validate($request->query(), [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'kind' => ['nullable', Rule::in(array_keys(LoginActivityReport::ACTIVITY_TYPES))],
        ]);

        $query = LoginActivityReport::queryFor($viewer)->where('user_id', $selected->getKey());
        LoginActivityReport::filterType($query, $filters['kind'] ?? null);
        LoginActivityReport::filterDates($query, $filters);

        return response()->view('hr::documents.hr-report', [
            'title' => 'Login Activity',
            'compactTable' => true,
            'columns' => [
                'date' => 'Date and time', 'event' => 'Activity', 'module' => 'Module',
                'target' => 'Page or record', 'fields' => 'Fields changed',
            ],
            'rows' => $query->lazyByIdDesc(200)->map(fn (Audit $audit): array => [
                'date' => $audit->created_at?->setTimezone(FilamentTimezone::get())->format(LoginActivityReport::DATE_TIME_FORMAT),
                'event' => LoginActivityReport::eventLabel($audit->event),
                'module' => LoginActivityReport::module($audit),
                'target' => LoginActivityReport::target($audit),
                'fields' => LoginActivityReport::changedFields($audit),
            ]),
            'filterLabels' => array_filter([
                'Account' => $selected->name.' ('.$selected->username.')',
                'From date' => $filters['from'] ?? null,
                'To date' => $filters['to'] ?? null,
                'Activity type' => LoginActivityReport::ACTIVITY_TYPES[$filters['kind'] ?? ''] ?? 'All activity types',
            ]),
        ])->header('Cache-Control', 'private, no-store');
    }
}
