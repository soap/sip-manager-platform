<?php

namespace App\Modules\Softphone\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Takes the app's X-Correlation-ID (or makes one), puts it in the log context of the request and
 * sends it back, so one request can be found in the app's and the server's logs alike.
 */
class AssignCorrelationId
{
    public const HEADER = 'X-Correlation-ID';

    public const CONTEXT_KEY = 'correlation_id';

    public function handle(Request $request, Closure $next): Response
    {
        $correlationId = self::fromRequest($request);
        Context::add(self::CONTEXT_KEY, $correlationId);

        $response = $next($request);
        $response->headers->set(self::HEADER, $correlationId);

        return $response;
    }

    /**
     * The app's id when it looks like one (letters, digits, dashes; at most 64), otherwise a new UUID.
     */
    public static function fromRequest(Request $request): string
    {
        $given = $request->header(self::HEADER);

        return is_string($given) && preg_match('/^[A-Za-z0-9-]{1,64}$/', $given) === 1 ? $given : (string) Str::uuid();
    }
}
