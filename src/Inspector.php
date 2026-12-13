<?php

declare(strict_types=1);

namespace Hotwyl\DebugToolkit;

/**
 * Coleta informações do ambiente PHP e da requisição HTTP atual.
 *
 * Quando `$sanitize` é `true`, valores de chaves sensíveis e parâmetros sensíveis
 * de URLs (`REQUEST_URI`, `QUERY_STRING`, `Referer`) são mascarados.
 */
final readonly class Inspector
{
    public function __construct(private Sanitizer $sanitizer)
    {
    }

    /**
     * @return array{
     *     memory_usage: int,
     *     memory_peak_usage: int,
     *     execution_time: float,
     *     included_files: list<string>,
     *     loaded_extensions: list<string>,
     *     php_version: string,
     *     php_ini: mixed,
     *     error_reporting: int
     * }
     */
    public function environment(bool $sanitize = true): array
    {
        $requestTime = $_SERVER['REQUEST_TIME_FLOAT'] ?? null;
        $ini = ini_get_all() ?: [];

        return [
            'memory_usage' => memory_get_usage(true),
            'memory_peak_usage' => memory_get_peak_usage(true),
            'execution_time' => microtime(true) - (is_numeric($requestTime) ? (float) $requestTime : microtime(true)),
            'included_files' => get_included_files(),
            'loaded_extensions' => get_loaded_extensions(),
            'php_version' => PHP_VERSION,
            'php_ini' => $sanitize ? $this->sanitizer->sanitize($ini) : $ini,
            'error_reporting' => error_reporting(),
        ];
    }

    /**
     * @return array{
     *     method: mixed,
     *     uri: mixed,
     *     server: mixed,
     *     get: mixed,
     *     post: mixed,
     *     files: mixed,
     *     cookies: mixed,
     *     session: mixed,
     *     headers: mixed
     * }
     */
    public function request(bool $sanitize = true): array
    {
        $server = $_SERVER;
        $headers = $this->headers();
        $uri = $_SERVER['REQUEST_URI'] ?? null;

        if ($sanitize) {
            $server = $this->maskUrls($server, ['REQUEST_URI', 'HTTP_REFERER'], ['QUERY_STRING']);
            $headers = $this->maskUrls($headers, ['Referer'], []);
            $uri = is_string($uri) ? $this->sanitizer->maskUrl($uri) : $uri;
        }

        $data = [
            'server' => $server,
            'get' => $_GET,
            'post' => $_POST,
            'files' => $_FILES,
            'cookies' => $_COOKIE,
            'session' => $_SESSION ?? null,
            'headers' => $headers,
        ];

        return [
            'method' => $_SERVER['REQUEST_METHOD'] ?? null,
            'uri' => $uri,
            ...($sanitize ? array_map($this->sanitizer->sanitize(...), $data) : $data),
        ];
    }

    /**
     * @param array<array-key, mixed> $data
     * @param list<string>            $urlKeys   Chaves cujo valor é uma URL.
     * @param list<string>            $queryKeys Chaves cujo valor é uma query string.
     *
     * @return array<array-key, mixed>
     */
    private function maskUrls(array $data, array $urlKeys, array $queryKeys): array
    {
        foreach ($urlKeys as $key) {
            if (isset($data[$key]) && is_string($data[$key])) {
                $data[$key] = $this->sanitizer->maskUrl($data[$key]);
            }
        }

        foreach ($queryKeys as $key) {
            if (isset($data[$key]) && is_string($data[$key])) {
                $data[$key] = $this->sanitizer->maskQueryString($data[$key]);
            }
        }

        return $data;
    }

    /**
     * @return array<array-key, mixed>
     */
    private function headers(): array
    {
        if (function_exists('getallheaders')) {
            return getallheaders();
        }

        $headers = [];

        foreach ($_SERVER as $key => $value) {
            if (!is_string($key) || !is_scalar($value)) {
                continue;
            }

            $name = match (true) {
                str_starts_with($key, 'HTTP_') => substr($key, 5),
                $key === 'CONTENT_TYPE', $key === 'CONTENT_LENGTH' => $key,
                default => null,
            };

            if ($name !== null) {
                $headers[str_replace(' ', '-', ucwords(strtolower(str_replace('_', ' ', $name))))] = (string) $value;
            }
        }

        return $headers;
    }
}
