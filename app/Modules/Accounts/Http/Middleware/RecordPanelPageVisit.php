<?php

namespace App\Modules\Accounts\Http\Middleware;

use App\Models\User;
use App\Modules\Accounts\Services\AccountActivity;
use Closure;
use Filament\Pages\Page;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RecordPanelPageVisit
{
    public function __construct(private AccountActivity $activity) {}

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $user = $request->user();
        $page = $request->route()?->getControllerClass();

        if ($user instanceof User && $request->isMethod('GET') && $response->isSuccessful()
            && $page !== null && is_subclass_of($page, Page::class)) {
            $this->activity->recordPage($user, $page);
        }

        return $response;
    }
}
