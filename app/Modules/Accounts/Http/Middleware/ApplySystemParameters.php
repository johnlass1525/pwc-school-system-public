<?php

namespace App\Modules\Accounts\Http\Middleware;

use App\Modules\Accounts\Services\SystemParameters;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Symfony\Component\HttpFoundation\Response;

class ApplySystemParameters
{
    public function __construct(private SystemParameters $parameters) {}

    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        $overrides = $this->parameters->configuration();
        if ($overrides === []) {
            return $next($request);
        }

        $original = Config::getMany(array_keys($overrides));
        Config::set($overrides);

        try {
            return $next($request);
        } finally {
            Config::set($original);
        }
    }
}
