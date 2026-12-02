<?php

namespace app\Support;

class LogSanitizer
{
    private const SENSITIVE_KEYS = [
        'password',
        'password_confirmation',
        'current_password',
        'token',
        'access_token',
        'refresh_token',
        'authorization',
        'secret',
        'client_secret',
        'api_key',
    ];

    public static function sanitize(array $data): array
    {
        $clean = [];

        foreach ($data as $key => $value) {
            $lowerKey = is_string($key) ? strtolower($key) : '';

            if (is_string($key) && in_array($lowerKey, self::SENSITIVE_KEYS, true)) {
                $clean[$key] = '***REDACTED***';
                continue;
            }

            if (is_array($value)) {
                $clean[$key] = self::sanitize($value);
            } else {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }
}