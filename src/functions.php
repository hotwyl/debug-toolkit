<?php

declare(strict_types=1);

use hotwyl\DebugToolkit\Debug;

if (!function_exists('debug_init')) {
    function debug_init(
        ?bool $debug = null,
        ?string $logPath = null,
        bool $unlimitedExecutionTime = false
    ): void {
        Debug::init($debug, $logPath, $unlimitedExecutionTime);
    }
}

if (!function_exists('debug')) {
    function debug(
        mixed $message,
        bool $includeVarDump = true,
        bool $exit = true
    ): void {
        Debug::debug($message, $includeVarDump, $exit);
    }
}

if (!function_exists('debug_dump')) {
    function debug_dump(
        mixed $message,
        bool $includeVarDump = false
    ): void {
        Debug::dump($message, $includeVarDump);
    }
}

if (!function_exists('debug_log')) {
    function debug_log(
        mixed $message,
        ?string $logFile = null,
        bool $append = true,
        bool $sanitize = true
    ): string {
        return Debug::log($message, $logFile, $append, $sanitize);
    }
}

if (!function_exists('getDebugInfo')) {
    /**
     * @return array<string, mixed>
     */
    function getDebugInfo(bool $sanitize = true): array
    {
        return Debug::info($sanitize);
    }
}

if (!function_exists('request_info')) {
    /**
     * @return array<string, mixed>
     */
    function request_info(bool $sanitize = true): array
    {
        return Debug::request($sanitize);
    }
}

if (!function_exists('debug_exception')) {
    function debug_exception(
        Throwable $exception,
        ?string $logFile = null
    ): string {
        return Debug::exception($exception, $logFile);
    }
}
