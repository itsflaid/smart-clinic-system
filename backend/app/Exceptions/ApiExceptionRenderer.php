<?php

declare(strict_types=1);

namespace App\Exceptions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Throwable;

/**
 * Handler pusat: semua error API berbentuk
 * { "message": string, "code": string, "errors"?: {field: [msg]} }.
 *
 * Error tak terduga selalu menjadi 500 SERVER_ERROR generik (AC-09): detailnya
 * hanya masuk log (storage/logs), tidak pernah ke klien.
 */
final class ApiExceptionRenderer
{
    public function __invoke(Throwable $e, Request $request): ?JsonResponse
    {
        if (! ($request->is('api/*') || $request->expectsJson())) {
            return null;
        }

        return match (true) {
            $e instanceof DomainException => $this->error($e->getMessage(), $e->errorCode(), $e->httpStatus()),
            $e instanceof ValidationException => $this->error('Data yang dikirim tidak valid.', 'VALIDATION_ERROR', 422, $e->errors()),
            $e instanceof AuthenticationException => $this->error('Sesi tidak valid atau sudah berakhir. Silakan login kembali.', 'UNAUTHENTICATED', 401),
            $e instanceof AuthorizationException => $this->error('Anda tidak berhak melakukan aksi ini.', 'FORBIDDEN', 403),
            $e instanceof AccessDeniedHttpException => $this->error('Anda tidak berhak melakukan aksi ini.', 'FORBIDDEN', 403),
            $e instanceof ModelNotFoundException => $this->error('Data tidak ditemukan.', 'NOT_FOUND', 404),
            $e instanceof NotFoundHttpException => $this->error('Data tidak ditemukan.', 'NOT_FOUND', 404),
            $e instanceof MethodNotAllowedHttpException => $this->error('Metode HTTP tidak diizinkan.', 'METHOD_NOT_ALLOWED', 405, headers: $e->getHeaders()),
            $e instanceof TooManyRequestsHttpException => $this->error('Terlalu banyak permintaan. Coba lagi sebentar.', 'TOO_MANY_REQUESTS', 429, headers: $e->getHeaders()),
            $e instanceof HttpExceptionInterface && $e->getStatusCode() < 500 => $this->error('Permintaan tidak dapat diproses.', 'HTTP_ERROR', $e->getStatusCode(), headers: $e->getHeaders()),
            default => $this->error('Terjadi kesalahan pada server.', 'SERVER_ERROR', 500),
        };
    }

    /**
     * @param  array<string, array<int, string>>|null  $errors
     * @param  array<string, string>  $headers
     */
    private function error(string $message, string $code, int $status, ?array $errors = null, array $headers = []): JsonResponse
    {
        $body = ['message' => $message, 'code' => $code];

        if ($errors !== null) {
            $body['errors'] = $errors;
        }

        return response()->json($body, $status, $headers);
    }
}
