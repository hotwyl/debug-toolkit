<?php

declare(strict_types=1);

/**
 * Funções globais de conveniência do Debug Toolkit.
 *
 * Cada função apenas delega para {@see \Hotwyl\DebugToolkit\Debug}. Todas são protegidas por
 * `function_exists()`, então não causam erro fatal se o projeto já definir uma função com o mesmo nome.
 */

use Hotwyl\DebugToolkit\Debug;

if (!function_exists('debug_init')) {
    /**
     * Configura o PHP para desenvolvimento ou produção. Veja {@see Debug::init()}.
     */
    function debug_init(
        ?bool $debug = null,
        ?string $logPath = null,
        bool $unlimitedExecutionTime = false,
    ): void {
        Debug::init($debug, $logPath, $unlimitedExecutionTime);
    }
}

if (!function_exists('debug')) {
    /**
     * Exibe o valor com o local da chamada e encerra a execução (somente no modo debug).
     */
    function debug(
        mixed $message,
        bool $includeVarDump = true,
        bool $exit = true,
        ?bool $asHtml = null,
    ): void {
        Debug::debug($message, $includeVarDump, $exit, $asHtml);
    }
}

if (!function_exists('debug_dump')) {
    /**
     * Exibe o valor sem encerrar a execução (somente no modo debug).
     */
    function debug_dump(
        mixed $message,
        bool $includeVarDump = false,
        ?bool $asHtml = null,
    ): void {
        Debug::dump($message, $includeVarDump, $asHtml);
    }
}

if (!function_exists('debug_log')) {
    /**
     * Grava uma entrada no log e retorna o caminho do arquivo. Veja {@see Debug::log()}.
     */
    function debug_log(
        #[\SensitiveParameter]
        mixed $message,
        ?string $logFile = null,
        bool $append = true,
        bool $sanitize = true,
    ): string {
        return Debug::log($message, $logFile, $append, $sanitize);
    }
}

if (!function_exists('debug_exception')) {
    /**
     * Registra uma exceção no log e retorna o caminho do arquivo.
     */
    function debug_exception(Throwable $exception, ?string $logFile = null): string
    {
        return Debug::exception($exception, $logFile);
    }
}

if (!function_exists('debug_info')) {
    /**
     * Diagnóstico do ambiente PHP (vazio fora do modo debug).
     *
     * @return array<string, mixed>
     */
    function debug_info(bool $sanitize = true): array
    {
        return Debug::info($sanitize);
    }
}

if (!function_exists('debug_request')) {
    /**
     * Dados da requisição HTTP atual (vazio fora do modo debug).
     *
     * @return array<string, mixed>
     */
    function debug_request(bool $sanitize = true): array
    {
        return Debug::request($sanitize);
    }
}

if (!function_exists('debug_measure')) {
    /**
     * Executa o callback e exibe tempo e memória consumidos (somente no modo debug).
     *
     * @template T
     *
     * @param callable(): T $callback
     *
     * @return T
     */
    function debug_measure(callable $callback, string $label = 'medição'): mixed
    {
        return Debug::measure($callback, $label);
    }
}
