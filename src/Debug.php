<?php

declare(strict_types=1);

namespace hotwyl\DebugToolkit;

use InvalidArgumentException;
use RuntimeException;
use Throwable;

class Debug
{
    private const DEFAULT_LOG_DIR = __DIR__ . '/../logs';
    private const MAX_SANITIZE_DEPTH = 20;

    /**
     * @var list<string>
     */
    private const DEFAULT_SENSITIVE_KEYS = [
        'password',
        'passwd',
        'pwd',
        'secret',
        'token',
        'api_key',
        'apikey',
        'authorization',
        'cookie',
        'phpsessid',
        'session_id',
        'private_key',
        'credit_card',
        'card_number',
        'cvv',
        'ssn',
        'cpf',
        'db_pass',
        'database_url',
        'dsn',
    ];

    private static bool $enabled = false;

    private static string $logPath = self::DEFAULT_LOG_DIR;

    /**
     * @var list<string>
     */
    private static array $sensitiveKeys = self::DEFAULT_SENSITIVE_KEYS;

    /**
     * Inicializa a configuração de debug/produção do PHP.
     *
     * Quando $debug é null, verifica a constante global DEBUG (fail-safe para false).
     */
    public static function init(
        ?bool $debug = null,
        ?string $logPath = null,
        bool $unlimitedExecutionTime = false
    ): void {
        if ($debug === null) {
            $debug = defined('DEBUG') ? (bool) constant('DEBUG') : false;
        }

        self::$enabled = $debug;

        if ($logPath !== null) {
            self::setLogPath($logPath);
        }

        if ($debug) {
            ini_set('display_errors', '1');
            ini_set('display_startup_errors', '1');
            ini_set('log_errors', '1');
            ini_set('html_errors', '1');
            error_reporting(E_ALL);

            if ($unlimitedExecutionTime) {
                ini_set('max_execution_time', '0');
            }
        } else {
            ini_set('display_errors', '0');
            ini_set('display_startup_errors', '0');
            error_reporting(0);
        }
    }

    public static function isEnabled(): bool
    {
        return self::$enabled;
    }

    public static function setLogPath(string $logPath): void
    {
        $trimmed = rtrim($logPath, '/\\');

        if ($trimmed === '' || str_contains($trimmed, "\0")) {
            throw new InvalidArgumentException('Caminho de log inválido.');
        }

        self::$logPath = $trimmed;
    }

    public static function getLogPath(): string
    {
        return self::$logPath;
    }

    /**
     * Define a lista de padrões de chaves sensíveis que serão mascaradas automaticamente.
     *
     * @param list<string> $keys
     */
    public static function setSensitiveKeys(array $keys): void
    {
        $normalized = [];

        foreach ($keys as $key) {
            $clean = strtolower(trim($key));
            if ($clean !== '') {
                $normalized[] = $clean;
            }
        }

        self::$sensitiveKeys = array_values(array_unique($normalized));
    }

    /**
     * Exibe o valor formatado sem interromper a execução (apenas quando debug está ativo).
     */
    public static function dump(
        mixed $message,
        bool $includeVarDump = false,
        ?bool $asHtml = null
    ): void {
        if (!self::$enabled) {
            return;
        }

        echo self::formatOutput($message, $includeVarDump, null, $asHtml);
    }

    /**
     * Exibe print_r + var_dump (opcional), mostra arquivo:linha de quem chamou e encerra a execução.
     * Só executa quando o modo debug está ativo.
     */
    public static function debug(
        mixed $message,
        bool $includeVarDump = true,
        bool $exit = true,
        ?bool $asHtml = null
    ): void {
        if (!self::$enabled) {
            return;
        }

        $caller = self::resolveCallerLocation();
        echo self::formatOutput($message, $includeVarDump, $caller, $asHtml);

        if ($exit) {
            exit(0);
        }
    }

    /**
     * Registra uma mensagem em arquivo de log dentro do diretório configurado.
     *
     * Por segurança, impede path traversal fora do diretório de logs e mascara chaves sensíveis.
     */
    public static function log(
        mixed $message,
        ?string $logFile = null,
        bool $append = true,
        bool $sanitize = true
    ): string {
        $resolvedPath = self::resolveLogFilePath($logFile);

        $payload = $sanitize ? self::sanitize($message) : $message;
        $formatted = is_string($payload) ? $payload : print_r($payload, true);

        $content = sprintf(
            '[%s] %s%s',
            date('Y-m-d H:i:s'),
            $formatted,
            PHP_EOL
        );

        $flags = $append ? (FILE_APPEND | LOCK_EX) : LOCK_EX;
        $written = file_put_contents($resolvedPath, $content, $flags);

        if ($written === false) {
            throw new RuntimeException('Não foi possível gravar no arquivo de log.');
        }

        return $resolvedPath;
    }

    /**
     * Retorna informações de diagnóstico do ambiente PHP (apenas quando debug está ativo).
     *
     * @return array<string, mixed>
     */
    public static function info(bool $sanitize = true): array
    {
        if (!self::$enabled) {
            return [];
        }

        $requestTime = isset($_SERVER['REQUEST_TIME_FLOAT']) && is_numeric($_SERVER['REQUEST_TIME_FLOAT'])
            ? (float) $_SERVER['REQUEST_TIME_FLOAT']
            : microtime(true);

        $iniAll = ini_get_all();
        $phpIni = is_array($iniAll) ? ($sanitize ? self::sanitize($iniAll) : $iniAll) : [];

        return [
            'memory_usage' => memory_get_usage(true),
            'memory_peak_usage' => memory_get_peak_usage(true),
            'execution_time' => microtime(true) - $requestTime,
            'included_files' => get_included_files(),
            'loaded_extensions' => get_loaded_extensions(),
            'php_version' => PHP_VERSION,
            'php_ini' => $phpIni,
            'error_reporting' => error_reporting(),
        ];
    }

    /**
     * Retorna informações da requisição HTTP atual (apenas quando debug está ativo).
     *
     * @return array<string, mixed>
     */
    public static function request(bool $sanitize = true): array
    {
        if (!self::$enabled) {
            return [];
        }

        $server = $_SERVER ?? [];
        $get = $_GET ?? [];
        $post = $_POST ?? [];
        $files = $_FILES ?? [];
        $cookies = $_COOKIE ?? [];
        $session = $_SESSION ?? null;
        $headers = self::extractHeaders();

        return [
            'method' => $_SERVER['REQUEST_METHOD'] ?? null,
            'uri' => $_SERVER['REQUEST_URI'] ?? null,
            'server' => $sanitize ? self::sanitize($server) : $server,
            'get' => $sanitize ? self::sanitize($get) : $get,
            'post' => $sanitize ? self::sanitize($post) : $post,
            'files' => $sanitize ? self::sanitize($files) : $files,
            'cookies' => $sanitize ? self::sanitize($cookies) : $cookies,
            'session' => ($sanitize && is_array($session)) ? self::sanitize($session) : $session,
            'headers' => $sanitize ? self::sanitize($headers) : $headers,
        ];
    }

    /**
     * Registra detalhes estruturados de uma exceção no log.
     */
    public static function exception(Throwable $exception, ?string $logFile = null): string
    {
        return self::log([
            'exception' => get_class($exception),
            'code' => $exception->getCode(),
            'message' => $exception->getMessage(),
            'file' => $exception->getFile(),
            'line' => $exception->getLine(),
            'trace' => $exception->getTraceAsString(),
        ], $logFile);
    }

    /**
     * Mascara recursivamente valores associados a chaves sensíveis.
     */
    public static function sanitize(mixed $data, int $depth = 0): mixed
    {
        if ($depth >= self::MAX_SANITIZE_DEPTH) {
            return '[MAX_DEPTH_REACHED]';
        }

        if (!is_array($data)) {
            return $data;
        }

        $sanitized = [];

        foreach ($data as $key => $value) {
            if (is_string($key) && self::isSensitiveKey($key)) {
                $sanitized[$key] = '[REDACTED]';
                continue;
            }

            $sanitized[$key] = is_array($value)
                ? self::sanitize($value, $depth + 1)
                : $value;
        }

        return $sanitized;
    }

    /**
     * Restaura o estado interno padrão da classe (útil em testes automatizados).
     */
    public static function reset(): void
    {
        self::$enabled = false;
        self::$logPath = self::DEFAULT_LOG_DIR;
        self::$sensitiveKeys = self::DEFAULT_SENSITIVE_KEYS;
    }

    private static function formatOutput(
        mixed $message,
        bool $includeVarDump,
        ?string $caller,
        ?bool $asHtml
    ): string {
        $useHtml = $asHtml ?? (PHP_SAPI !== 'cli' && PHP_SAPI !== 'phpdbg');

        $printOutput = print_r($message, true);
        $dumpOutput = '';

        if ($includeVarDump) {
            ob_start();
            var_dump($message);
            $dumpOutput = (string) ob_get_clean();
        }

        if ($useHtml) {
            $escapedPrint = htmlspecialchars($printOutput, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $html = '<pre>' . $escapedPrint;

            if ($includeVarDump) {
                $escapedDump = htmlspecialchars($dumpOutput, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                $html .= '<br>' . $escapedDump;
            }

            $html .= '</pre>';

            if ($caller !== null) {
                $html .= '<small>' . htmlspecialchars($caller, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</small>';
            }

            return $html . PHP_EOL;
        }

        $text = $printOutput . PHP_EOL;

        if ($includeVarDump) {
            $text .= PHP_EOL . $dumpOutput;
        }

        if ($caller !== null) {
            $text .= $caller . PHP_EOL;
        }

        return $text;
    }

    private static function resolveCallerLocation(): string
    {
        $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 6);
        $internalFiles = array_filter([
            realpath(__FILE__),
            realpath(__DIR__ . '/functions.php'),
        ]);

        foreach ($trace as $frame) {
            if (!isset($frame['file'], $frame['line'])) {
                continue;
            }

            $frameRealPath = realpath($frame['file']) ?: $frame['file'];
            if (!in_array($frameRealPath, $internalFiles, true)) {
                return $frame['file'] . ':' . $frame['line'];
            }
        }

        return __FILE__ . ':' . __LINE__;
    }

    /**
     * @return array<string, string>
     */
    private static function extractHeaders(): array
    {
        if (function_exists('getallheaders')) {
            $headers = getallheaders();
            if (is_array($headers)) {
                return $headers;
            }
        }

        $headers = [];

        foreach ($_SERVER as $key => $value) {
            if (!is_string($key) || !is_scalar($value)) {
                continue;
            }

            if (str_starts_with($key, 'HTTP_')) {
                $name = str_replace(' ', '-', ucwords(strtolower(str_replace('_', ' ', substr($key, 5)))));
                $headers[$name] = (string) $value;
            } elseif ($key === 'CONTENT_TYPE') {
                $headers['Content-Type'] = (string) $value;
            } elseif ($key === 'CONTENT_LENGTH') {
                $headers['Content-Length'] = (string) $value;
            }
        }

        return $headers;
    }

    private static function isSensitiveKey(string $key): bool
    {
        $normalized = strtolower($key);

        foreach (self::$sensitiveKeys as $pattern) {
            if (str_contains($normalized, $pattern)) {
                return true;
            }
        }

        return false;
    }

    private static function resolveLogFilePath(?string $logFile): string
    {
        if (!is_dir(self::$logPath) && !mkdir(self::$logPath, 0750, true) && !is_dir(self::$logPath)) {
            throw new RuntimeException('Não foi possível criar o diretório de logs.');
        }

        $realBase = realpath(self::$logPath);
        if ($realBase === false) {
            throw new RuntimeException('Não foi possível resolver o diretório de logs.');
        }

        if ($logFile === null) {
            return $realBase . DIRECTORY_SEPARATOR . 'debug-' . date('Y-m-d') . '.log';
        }

        if ($logFile === '' || str_contains($logFile, "\0")) {
            throw new InvalidArgumentException('Nome de arquivo de log inválido.');
        }

        $normalizedInput = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $logFile);
        $isAbsolute = self::isAbsolutePath($normalizedInput);
        $rawSegments = explode(DIRECTORY_SEPARATOR, $normalizedInput);
        $cleanSegments = [];

        foreach ($rawSegments as $index => $segment) {
            if ($segment === '..') {
                throw new InvalidArgumentException('Path traversal detectado no caminho do arquivo de log.');
            }

            if ($segment === '.' || ($segment === '' && ($index > 0 || !$isAbsolute))) {
                continue;
            }

            $cleanSegments[] = $segment;
        }

        if ($cleanSegments === []) {
            throw new InvalidArgumentException('Nome de arquivo de log inválido.');
        }

        $cleanInput = implode(DIRECTORY_SEPARATOR, $cleanSegments);

        $candidatePath = $isAbsolute
            ? $cleanInput
            : $realBase . DIRECTORY_SEPARATOR . $cleanInput;

        $fileName = basename($candidatePath);
        if ($fileName === '' || $fileName === '.' || $fileName === '..') {
            throw new InvalidArgumentException('Nome de arquivo de log inválido.');
        }

        $targetDir = dirname($candidatePath);
        if (!self::isPathWithinBase($targetDir, $realBase)) {
            throw new InvalidArgumentException(
                'O arquivo de log deve estar dentro do diretório de logs configurado em Debug::init() ou Debug::setLogPath().'
            );
        }

        if (!is_dir($targetDir) && !mkdir($targetDir, 0750, true) && !is_dir($targetDir)) {
            throw new RuntimeException('Não foi possível criar o subdiretório de logs.');
        }

        $realTargetDir = realpath($targetDir);
        if ($realTargetDir === false || !self::isPathWithinBase($realTargetDir, $realBase)) {
            throw new InvalidArgumentException('O diretório de destino do log escapa do diretório permitido.');
        }

        $finalPath = $realTargetDir . DIRECTORY_SEPARATOR . $fileName;

        if (is_link($finalPath)) {
            throw new InvalidArgumentException('Links simbólicos não são permitidos como destino de log.');
        }

        return $finalPath;
    }

    private static function isAbsolutePath(string $path): bool
    {
        if (str_starts_with($path, DIRECTORY_SEPARATOR)) {
            return true;
        }

        return preg_match('/^[a-zA-Z]:[\\\\\/]/', $path) === 1;
    }

    private static function isPathWithinBase(string $path, string $realBase): bool
    {
        $normalizedPath = rtrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $path), DIRECTORY_SEPARATOR);
        $normalizedBase = rtrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $realBase), DIRECTORY_SEPARATOR);

        if (DIRECTORY_SEPARATOR === '\\') {
            $normalizedPath = strtolower($normalizedPath);
            $normalizedBase = strtolower($normalizedBase);
        }

        return $normalizedPath === $normalizedBase
            || str_starts_with($normalizedPath, $normalizedBase . DIRECTORY_SEPARATOR);
    }
}
