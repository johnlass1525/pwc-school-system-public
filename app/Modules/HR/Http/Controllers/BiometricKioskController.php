<?php

namespace App\Modules\HR\Http\Controllers;

use App\Modules\HR\Services\BiometricAttendanceService;
use App\Modules\HR\Services\FutronicScanner;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class BiometricKioskController
{
    public function show(Request $request, BiometricAttendanceService $attendance): View
    {
        abort_unless(FutronicScanner::isLocalWorkstation($request->server('REMOTE_ADDR')), 403);

        return view('hr::biometrics.kiosk', [
            'punch' => $request->session()->get('punch'),
            'recentTaps' => $attendance->recentTaps(),
        ]);
    }

    public function punch(Request $request, BiometricAttendanceService $attendance): JsonResponse|RedirectResponse
    {
        abort_unless(FutronicScanner::isLocalWorkstation($request->server('REMOTE_ADDR')), 403);
        $data = $request->validate(['card_code' => ['required', 'string', 'max:64']]);
        $punch = $attendance->punch($data['card_code']);

        if ($request->expectsJson()) {
            return response()->json([
                'profile' => view('hr::biometrics.profile', ['punch' => $punch])->render(),
                'recent_taps' => view('hr::biometrics.recent-taps', ['recentTaps' => $attendance->recentTaps()])->render(),
                'direction' => $punch['direction'],
                'time' => $punch['time'],
            ]);
        }

        return redirect()->route('biometric-kiosk.show')->with('punch', $punch);
    }
}
