<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** UI language per user (EN/ID); guests use the session choice, default Indonesian. */
class SetLocale
{
    public function handle(Request $request, Closure $next)
    {
        $locale = $request->user()?->locale ?? $request->session()->get('locale', config('app.locale'));
        app()->setLocale(in_array($locale, ['en', 'id'], true) ? $locale : 'id');

        return $next($request);
    }
}
