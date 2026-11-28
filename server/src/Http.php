<?php
declare(strict_types=1);

namespace KK;

final class Http
{
    public static function json(int $status, array $data): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public static function requireMethod(string $method): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== $method) {
            header('Allow: ' . $method);
            self::json(405, ['error' => 'method_not_allowed']);
        }
    }

    /** Liest einen JSON-Body (max. 20 KB) als Array. */
    public static function jsonBody(): array
    {
        $raw = file_get_contents('php://input', false, null, 0, 20_000) ?: '';
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            throw new ApiError(400, 'invalid_json');
        }
        return $data;
    }

    public static function clientIp(): string
    {
        return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    }

    /** Führt einen API-Handler aus und wandelt Fehler in JSON-Antworten um. */
    public static function run(callable $handler): never
    {
        try {
            $result = $handler();
            self::json(200, $result);
        } catch (ApiError $e) {
            $body = ['error' => $e->errorCode];
            if ($e->field !== null) {
                $body['field'] = $e->field;
            }
            self::json($e->httpStatus, $body);
        } catch (\Throwable $e) {
            error_log('[kk] ' . $e);
            self::json(500, ['error' => 'server_error']);
        }
    }
}
