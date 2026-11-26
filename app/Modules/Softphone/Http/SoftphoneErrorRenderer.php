<?php

namespace App\Modules\Softphone\Http;

use App\Modules\Softphone\Exceptions\SoftphoneError;
use App\Modules\Softphone\Http\Middleware\AssignCorrelationId;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Answers every error of the softphone API with one envelope (softphone plan §4.3):
 * {"error": {"code", "message"}, "correlation_id"}. The rest of the API keeps Laravel's format.
 * Messages are fixed per code; an exception's own message (which may hold internals) is never
 * passed on, except a SoftphoneError's.
 */
class SoftphoneErrorRenderer
{
    public static function appliesTo(Request $request): bool
    {
        return $request->is('api/v1/softphone', 'api/v1/softphone/*');
    }

    public function render(Throwable $exception, Request $request): ?JsonResponse
    {
        if (! self::appliesTo($request)) {
            return null;
        }

        [$status, $code, $message, $extra, $headers] = match (true) {
            $exception instanceof SoftphoneError => [$exception->status, $exception->errorCode, $exception->getMessage(), $exception->extra, []],
            $exception instanceof ValidationException => [422, 'validation_failed', 'Some fields are not valid.', ['errors' => $exception->errors()], []],
            $exception instanceof AuthenticationException => [401, 'unauthenticated', 'Sign in again.', [], []],
            $exception instanceof ThrottleRequestsException => [429, 'too_many_requests', 'Too many requests. Try again later.', [], $exception->getHeaders()],
            $exception instanceof AuthorizationException => [403, 'forbidden', 'Not allowed.', [], []],
            $exception instanceof ModelNotFoundException => [404, 'not_found', 'Not found.', [], []],
            $exception instanceof HttpExceptionInterface => [$exception->getStatusCode(), self::codeFor($exception->getStatusCode()), self::messageFor($exception->getStatusCode()), [], $exception->getHeaders()],
            default => [500, 'server_error', 'Something went wrong. Try again later.', [], []],
        };

        if ($status === 500 && config('app.debug')) {
            return null;
        }

        $correlationId = Context::get(AssignCorrelationId::CONTEXT_KEY) ?? AssignCorrelationId::fromRequest($request);

        return response()
            ->json(['error' => ['code' => $code, 'message' => $message], ...$extra, 'correlation_id' => $correlationId], $status, $headers)
            ->header(AssignCorrelationId::HEADER, $correlationId);
    }

    private static function codeFor(int $status): string
    {
        return match ($status) {
            401 => 'unauthenticated',
            403 => 'forbidden',
            404 => 'not_found',
            405 => 'method_not_allowed',
            409 => 'conflict',
            429 => 'too_many_requests',
            default => $status >= 500 ? 'server_error' : 'bad_request',
        };
    }

    private static function messageFor(int $status): string
    {
        return match ($status) {
            401 => 'Sign in again.',
            403 => 'Not allowed.',
            404 => 'Not found.',
            429 => 'Too many requests. Try again later.',
            default => $status >= 500 ? 'Something went wrong. Try again later.' : 'The request could not be handled.',
        };
    }
}
