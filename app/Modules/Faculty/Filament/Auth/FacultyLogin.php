<?php

namespace App\Modules\Faculty\Filament\Auth;

use App\Filament\Auth\Login;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Filament\Facades\Filament;

/**
 * The Faculty Portal has no sign-in form of its own: someone signed in on Administration who may use the portal is
 * signed in here (Login::signInFromOtherPortal); anyone else goes to the one sign-in page.
 */
class FacultyLogin extends Login
{
    public function mount(): void
    {
        parent::mount();

        if (Filament::auth()->guest()) {
            $this->redirect(Filament::getPanel('admin')->getLoginUrl());
        }
    }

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
