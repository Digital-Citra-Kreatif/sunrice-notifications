<?php

declare(strict_types=1);

namespace Sunrice\Notifications;

use Closure;
use Illuminate\Http\Request;
use Sunrice\Admin\Users\Impersonation;
use Symfony\Component\HttpFoundation\Response;

final class RefuseImpersonation
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_if(app(Impersonation::class)->active(), 403);

        return $next($request);
    }
}
