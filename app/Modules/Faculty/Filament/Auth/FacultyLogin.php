<?php

namespace App\Modules\Faculty\Filament\Auth;

use App\Filament\Auth\Login;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;

class FacultyLogin extends Login
{
    public function getHeading(): string
    {
        return 'Faculty Portal';
    }

    public function authenticate(): ?LoginResponse
    {
        $response = parent::authenticate();
        if ($response !== null) {
            session()->forget('url.intended');
        }

        return $response;
    }
}
