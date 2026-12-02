<?php

namespace App\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class ApiErrors
{
    public static function render(Throwable $error, Request $request): ?JsonResponse
    {
        if (! $request->is('api/v1', 'api/v1/*')) {
            return null;
        }

        $details = [];
        $headers = [];
        if ($error instanceof ValidationException) {
            $status = 400;
            $code = 'VALIDATION_ERROR';
            $message = 'Check the fields listed in details.';
            $details = self::fieldDetails($error->errors());
        } else {
            $status = $error instanceof HttpExceptionInterface ? $error->getStatusCode() : 500;
            $headers = $error instanceof HttpExceptionInterface ? $error->getHeaders() : [];
            $code = self::code($status);
            $message = match (true) {
                $status >= 500 => Response::$statusTexts[$status] ?? 'Server error',
                $status === 404 => 'Resource not found.',
                $status === 419 => 'Refresh the session and send its current CSRF token.',
                default => $error->getMessage() ?: (Response::$statusTexts[$status] ?? 'Request failed.'),
            };
            if ($status === 419) {
                $status = 403;
            }
        }

        return response()->json(['error' => compact('code', 'message', 'details')], $status, $headers)
            ->header('Cache-Control', 'private, no-store');
    }

    public static function workspace(Response $response, Throwable $error, Request $request): Response
    {
        if (! $request->is('schedules/*', 'internal/tuki/*') || ! $response instanceof JsonResponse || $response->getStatusCode() < 400) {
            return $response;
        }

        // Preserve the message and errors fields used by the existing workspace.
        $body = $response->getData(true);
        $status = $response->getStatusCode();
        if ($status === 500) {
            $body = ['message' => 'Server Error'];
        }
        unset($body['exception'], $body['trace'], $body['file'], $body['line']);
        $body['error'] = [
            'code' => $error instanceof ValidationException ? 'VALIDATION_ERROR' : self::code($status),
            'message' => $body['message'] ?? Response::$statusTexts[$status] ?? 'Request failed.',
            'details' => self::fieldDetails($body['errors'] ?? []),
        ];
        $response->setData($body);

        return $response;
    }

    private static function code(int $status): string
    {
        return match ($status) {
            400 => 'INVALID_INPUT', 401 => 'UNAUTHENTICATED', 403 => 'FORBIDDEN', 404 => 'NOT_FOUND',
            405 => 'METHOD_NOT_ALLOWED', 409 => 'CONFLICT', 410 => 'GONE', 413 => 'PAYLOAD_TOO_LARGE',
            415 => 'UNSUPPORTED_MEDIA_TYPE', 419 => 'CSRF_MISMATCH', 422 => 'BUSINESS_RULE',
            429 => 'RATE_LIMITED', 503 => 'UNAVAILABLE', default => 'INTERNAL_ERROR',
        };
    }

    private static function fieldDetails(array $errors): array
    {
        $details = [];
        foreach ($errors as $field => $messages) {
            foreach ($messages as $problem) {
                $details[] = ['field' => (string) $field, 'message' => $problem];
            }
        }

        return $details;
    }
}
