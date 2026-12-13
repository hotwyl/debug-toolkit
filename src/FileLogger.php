<?php

declare(strict_types=1);

namespace Hotwyl\DebugToolkit;

use InvalidArgumentException;
use RuntimeException;
use SensitiveParameter;
use Throwable;

/**
 * Grava entradas de log em arquivos dentro de um diretório controlado.
 *
 * Cada entrada ocupa uma linha no formato `[data ISO 8601] conteúdo`:
 * textos são gravados como estão e demais valores são codificados em JSON.
 * Quebras de linha dentro de textos são recuadas, e o JSON escapa os caracteres
 * de controle, portanto um valor externo não consegue forjar uma nova entrada.
 */
final readonly class FileLogger
{
    private const int JSON_FLAGS = JSON_UNESCAPED_UNICODE
        | JSON_UNESCAPED_SLASHES
        | JSON_PRESERVE_ZERO_FRACTION
        | JSON_PARTIAL_OUTPUT_ON_ERROR
        | JSON_INVALID_UTF8_SUBSTITUTE;

    private const int FILE_MODE = 0o640;

    private const string CONTINUATION_INDENT = '    ';

    public function __construct(
        private LogPathResolver $paths,
        private Sanitizer $sanitizer,
    ) {
    }

    /**
     * Grava uma entrada de log e retorna o caminho do arquivo utilizado.
     *
     * @param bool $append   Quando `false`, substitui o conteúdo do arquivo.
     * @param bool $sanitize Quando `true`, mascara valores de chaves sensíveis.
     *
     * @throws InvalidArgumentException Quando o nome do arquivo é inseguro.
     * @throws RuntimeException          Quando não é possível gravar o arquivo.
     */
    public function log(
        #[SensitiveParameter]
        mixed $message,
        ?string $file = null,
        bool $append = true,
        bool $sanitize = true,
    ): string {
        $path = $this->paths->resolve($file);
        $payload = $sanitize ? $this->sanitizer->sanitize($message) : $message;
        $entry = sprintf('[%s] %s%s', date('c'), $this->stringify($payload), PHP_EOL);

        $isNew = !is_file($path);

        if (@file_put_contents($path, $entry, ($append ? FILE_APPEND : 0) | LOCK_EX) === false) {
            throw new RuntimeException(sprintf('Não foi possível gravar no arquivo de log: %s', $path));
        }

        if ($isNew) {
            @chmod($path, self::FILE_MODE);
        }

        return $path;
    }

    /**
     * Grava os detalhes de uma exceção, incluindo as exceções encadeadas.
     *
     * O rastreamento é montado sem os argumentos das chamadas, para que senhas
     * passadas a funções não vazem para o log.
     */
    public function exception(Throwable $exception, ?string $file = null): string
    {
        return $this->log($this->describe($exception), $file);
    }

    /**
     * @return array<string, mixed>
     */
    private function describe(Throwable $exception): array
    {
        $details = [
            'exception' => $exception::class,
            'code' => $exception->getCode(),
            'message' => $exception->getMessage(),
            'file' => $exception->getFile(),
            'line' => $exception->getLine(),
            'trace' => $this->traceLines($exception),
        ];

        $previous = $exception->getPrevious();

        if ($previous !== null) {
            $details['previous'] = $this->describe($previous);
        }

        return $details;
    }

    /**
     * @return list<string>
     */
    private function traceLines(Throwable $exception): array
    {
        $lines = [];

        foreach ($exception->getTrace() as $index => $frame) {
            $location = isset($frame['file'])
                ? sprintf('%s(%d)', $frame['file'], $frame['line'] ?? 0)
                : '[função interna]';

            $lines[] = sprintf(
                '#%d %s: %s%s%s()',
                $index,
                $location,
                $frame['class'] ?? '',
                $frame['type'] ?? '',
                $frame['function'],
            );
        }

        $lines[] = sprintf('#%d {main}', count($lines));

        return $lines;
    }

    private function stringify(mixed $payload): string
    {
        if (is_string($payload)) {
            // strtr() troca tudo em uma única passada; str_replace() reprocessaria o "\r" do PHP_EOL no Windows.
            $continuation = PHP_EOL . self::CONTINUATION_INDENT;

            return strtr($payload, ["\r\n" => $continuation, "\r" => $continuation, "\n" => $continuation]);
        }

        $json = json_encode($payload, self::JSON_FLAGS);

        return $json === false ? '[valor não serializável]' : $json;
    }
}
