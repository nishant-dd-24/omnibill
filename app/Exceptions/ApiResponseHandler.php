<?php

namespace App\Exceptions;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Validation\ValidationException;
use PDOException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class ApiResponseHandler
{
    /**
     * Render the exception as a standardized JSON response.
     */
    public static function render(\Throwable $e, Request $request): JsonResponse
    {
        $correlationId = Context::get('correlation_id');

        $statusCode = self::getStatusCode($e);

        $response = [
            'error' => [
                'code' => self::getErrorCode($e),
                'message' => self::getErrorMessage($e, $statusCode),
                'correlation_id' => $correlationId,
            ],
        ];

        if ($e instanceof ValidationException) {
            $response['error']['details'] = $e->errors();
        }

        return response()->json($response, $statusCode);
    }

    private static function getStatusCode(\Throwable $e): int
    {
        if ($e instanceof HttpExceptionInterface) {
            return $e->getStatusCode();
        }
        if ($e instanceof ValidationException) {
            return $e->status;
        }
        if ($e instanceof AuthenticationException) {
            return 401;
        }

        return 500;
    }

    private static function getErrorCode(\Throwable $e): string
    {
        if (method_exists($e, 'getErrorCode')) {
            $code = $e->getErrorCode();

            if (is_scalar($code)) {
                return (string) $code;
            }
        }

        if ($e instanceof ValidationException) {
            return 'validation_failed';
        }

        if ($e instanceof AuthenticationException) {
            return 'unauthenticated';
        }

        if ($e instanceof HttpExceptionInterface) {
            return 'http_error_'.$e->getStatusCode();
        }

        if (self::isDatabaseError($e)) {
            return 'database_error';
        }

        return 'internal_error';
    }

    private static function getErrorMessage(\Throwable $e, int $statusCode): string
    {
        // A database error's text holds the SQL and the connection's host,
        // port and database name. It is never shown, even in debug mode;
        // it is logged with the correlation id.
        if (self::isDatabaseError($e)) {
            return 'A database error occurred. Please contact support with your correlation_id.';
        }

        // Don't leak internal details on 500 unless in debug mode
        if ($statusCode >= 500 && ! config('app.debug')) {
            return 'An unexpected error occurred. Please contact support with your correlation_id.';
        }

        return $e->getMessage() ?: 'An error occurred.';
    }

    private static function isDatabaseError(\Throwable $e): bool
    {
        return $e instanceof QueryException || $e instanceof PDOException;
    }
}
