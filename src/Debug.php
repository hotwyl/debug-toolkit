<?php

declare(strict_types=1);

namespace Hotwyl\DebugToolkit;

use InvalidArgumentException;
use RuntimeException;
use SensitiveParameter;
use Throwable;

/**
 * Fachada estática do Debug Toolkit.
 *
 * Reúne depuração em tela, logs seguros, diagnóstico de ambiente e inspeção de requisição.
 * Por segurança o modo debug começa desativado: nenhuma saída é exibida até que
 * {@see Debug::init()} ative o modo desenvolvimento.
 */
final class Debug
{
    private const int CALLER_FRAME_LIMIT = 6;

    private static bool $enabled = false;

    private static ?string $logPath = null;

    /**
     * @var list<string>
     */
    private static array $sensitiveKeys = Sanitizer::DEFAULT_KEYS;

    private static ?Sanitizer $sanitizer = null;

    private function __construct()
    {
    }

    /**
     * Configura o PHP para desenvolvimento ou produção.
     *
     * Em desenvolvimento exibe todos os erros. Em produção oculta os erros da tela, mas
     * continua registrando-os no log do PHP (`log_errors`).
     *
     * @param bool|null   $debug                  `null` lê a constante global `DEBUG` (ausente ou inválida equivale a `false`).
     * @param string|null $logPath                Diretório base dos arquivos de log.
     * @param bool        $unlimitedExecutionTime Remove o limite de tempo de execução (somente em modo debug).
     *
     * @throws InvalidArgumentException Quando `$logPath` é inválido.
     */
    public static function init(
        ?bool $debug = null,
        ?string $logPath = null,
        bool $unlimitedExecutionTime = false,
    ): void {
        if ($logPath !== null) {
            self::setLogPath($logPath);
        }

        self::$enabled = $debug ?? self::readDebugConstant();

        if (self::$enabled) {
            ini_set('display_errors', '1');
            ini_set('display_startup_errors', '1');
            ini_set('log_errors', '1');
            // Em CLI, `html_errors` geraria tags HTML no terminal.
            ini_set('html_errors', Dumper::isWebSapi() ? '1' : '0');
            error_reporting(E_ALL);

            if ($unlimitedExecutionTime) {
                ini_set('max_execution_time', '0');
            }

            return;
        }

        ini_set('display_errors', '0');
        ini_set('display_startup_errors', '0');
        ini_set('log_errors', '1');
        ini_set('html_errors', '0');
        error_reporting(E_ALL & ~E_DEPRECATED);
    }

    public static function isEnabled(): bool
    {
        return self::$enabled;
    }

    /**
     * Define o diretório base dos logs.
     *
     * @throws InvalidArgumentException Quando o caminho é vazio ou contém byte nulo.
     */
    public static function setLogPath(string $logPath): void
    {
        new LogPathResolver($logPath);

        self::$logPath = $logPath;
    }

    /**
     * Retorna o diretório base dos logs. Sem configuração, usa uma pasta do diretório temporário do sistema.
     */
    public static function getLogPath(): string
    {
        return self::$logPath ?? sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'debug-toolkit';
    }

    /**
     * Substitui a lista de trechos de chaves sensíveis. Use {@see Debug::addSensitiveKeys()} para estender a lista padrão.
     *
     * @param list<string> $keys
     */
    public static function setSensitiveKeys(array $keys): void
    {
        self::$sensitiveKeys = $keys;
        self::$sanitizer = null;
    }

    /**
     * Acrescenta trechos de chaves sensíveis à lista atual.
     *
     * @param list<string> $keys
     */
    public static function addSensitiveKeys(array $keys): void
    {
        self::setSensitiveKeys([...self::$sensitiveKeys, ...$keys]);
    }

    /**
     * Exibe o valor sem interromper a execução. Não faz nada fora do modo debug.
     *
     * @param bool|null $asHtml `null` detecta pelo SAPI (CLI usa texto, os demais usam HTML).
     */
    public static function dump(mixed $value, bool $includeVarDump = false, ?bool $asHtml = null): void
    {
        if (!self::$enabled) {
            return;
        }

        echo (new Dumper())->format($value, $includeVarDump, null, $asHtml);
    }

    /**
     * Exibe o valor com o local da chamada (`arquivo:linha`) e encerra a execução com status 1.
     * Não faz nada fora do modo debug.
     *
     * @param bool      $exit   Use `false` para exibir sem encerrar.
     * @param bool|null $asHtml `null` detecta pelo SAPI (CLI usa texto, os demais usam HTML).
     */
    public static function debug(
        mixed $value,
        bool $includeVarDump = true,
        bool $exit = true,
        ?bool $asHtml = null,
    ): void {
        if (!self::$enabled) {
            return;
        }

        echo (new Dumper())->format($value, $includeVarDump, self::callerLocation(), $asHtml);

        if ($exit) {
            exit(1);
        }
    }

    /**
     * Grava uma entrada no arquivo de log e retorna o caminho do arquivo.
     *
     * Funciona em qualquer modo. O nome do arquivo é sempre relativo ao diretório de logs.
     *
     * @param string|null $logFile Nome relativo (ex.: `app.log`, `filas/emails.log`). Padrão: `debug-AAAA-MM-DD.log`.
     * @param bool        $append  Use `false` para substituir o conteúdo do arquivo.
     * @param bool        $sanitize Use `false` para gravar sem mascarar chaves sensíveis.
     *
     * @throws InvalidArgumentException Quando o nome do arquivo é inseguro.
     * @throws RuntimeException         Quando não é possível gravar o arquivo.
     */
    public static function log(
        #[SensitiveParameter]
        mixed $message,
        ?string $logFile = null,
        bool $append = true,
        bool $sanitize = true,
    ): string {
        return self::logger()->log($message, $logFile, $append, $sanitize);
    }

    /**
     * Registra uma exceção (classe, código, mensagem, origem, rastreamento e exceções encadeadas).
     */
    public static function exception(Throwable $exception, ?string $logFile = null): string
    {
        return self::logger()->exception($exception, $logFile);
    }

    /**
     * Diagnóstico do ambiente PHP. Retorna um array vazio fora do modo debug.
     *
     * @return array<string, mixed>
     */
    public static function info(bool $sanitize = true): array
    {
        return self::$enabled ? (new Inspector(self::sanitizer()))->environment($sanitize) : [];
    }

    /**
     * Dados da requisição HTTP atual. Retorna um array vazio fora do modo debug.
     *
     * @return array<string, mixed>
     */
    public static function request(bool $sanitize = true): array
    {
        return self::$enabled ? (new Inspector(self::sanitizer()))->request($sanitize) : [];
    }

    /**
     * Executa o callback e, no modo debug, exibe o tempo e a memória consumidos.
     * Fora do modo debug apenas executa o callback. O retorno e as exceções do callback são preservados.
     *
     * @template T
     *
     * @param callable(): T $callback
     *
     * @return T
     */
    public static function measure(callable $callback, string $label = 'medição'): mixed
    {
        if (!self::$enabled) {
            return $callback();
        }

        $startTime = hrtime(true);
        $startMemory = memory_get_usage();

        try {
            return $callback();
        } finally {
            $milliseconds = (hrtime(true) - $startTime) / 1_000_000;
            $memoryDelta = memory_get_usage() - $startMemory;

            echo (new Dumper())->format(
                sprintf(
                    '%s: %s ms | memória: %s%s | pico: %s',
                    $label,
                    number_format($milliseconds, 2, ',', '.'),
                    $memoryDelta < 0 ? '-' : '+',
                    self::formatBytes(abs($memoryDelta)),
                    self::formatBytes(memory_get_peak_usage()),
                ),
                false,
                self::callerLocation(),
            );
        }
    }

    /**
     * Mascara recursivamente os valores de chaves sensíveis de arrays e objetos.
     */
    public static function sanitize(#[SensitiveParameter] mixed $data): mixed
    {
        return self::sanitizer()->sanitize($data);
    }

    /**
     * Restaura o estado interno padrão (modo debug desativado, log e chaves padrão).
     * Não desfaz alterações já feitas em `ini_set()` e `error_reporting()`.
     */
    public static function reset(): void
    {
        self::$enabled = false;
        self::$logPath = null;
        self::$sensitiveKeys = Sanitizer::DEFAULT_KEYS;
        self::$sanitizer = null;
    }

    private static function sanitizer(): Sanitizer
    {
        return self::$sanitizer ??= new Sanitizer(self::$sensitiveKeys);
    }

    private static function logger(): FileLogger
    {
        return new FileLogger(new LogPathResolver(self::getLogPath()), self::sanitizer());
    }

    /**
     * Lê a constante global `DEBUG`. Qualquer valor que não seja claramente verdadeiro
     * (ex.: `"false"`, `"0"`, `"off"`, texto inválido) mantém o modo debug desativado.
     */
    private static function readDebugConstant(): bool
    {
        if (!defined('DEBUG')) {
            return false;
        }

        // Com FILTER_NULL_ON_FAILURE, valores não reconhecidos retornam null; só `true` liga o modo debug.
        return filter_var(constant('DEBUG'), FILTER_VALIDATE_BOOLEAN, ['flags' => FILTER_NULL_ON_FAILURE]) === true;
    }

    /**
     * Primeiro quadro da pilha que não pertence à biblioteca, ou seja, quem chamou a função de debug.
     */
    private static function callerLocation(): string
    {
        $internalFiles = [__FILE__, __DIR__ . DIRECTORY_SEPARATOR . 'functions.php'];

        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, self::CALLER_FRAME_LIMIT) as $frame) {
            if (isset($frame['file'], $frame['line']) && !in_array($frame['file'], $internalFiles, true)) {
                return $frame['file'] . ':' . $frame['line'];
            }
        }

        return 'origem desconhecida';
    }

    private static function formatBytes(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $value = (float) $bytes;

        for ($unit = 0; $value >= 1024 && $unit < count($units) - 1; ++$unit) {
            $value /= 1024;
        }

        return ($unit === 0 ? (string) $bytes : number_format($value, 2, ',', '.')) . ' ' . $units[$unit];
    }
}
