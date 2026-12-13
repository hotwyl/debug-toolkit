<?php

declare(strict_types=1);

namespace Hotwyl\DebugToolkit;

use InvalidArgumentException;
use RuntimeException;

/**
 * Resolve o caminho de um arquivo de log garantindo que ele fique dentro do diretório base.
 *
 * O nome informado deve ser relativo ao diretório base. Cada segmento precisa começar com
 * letra, número ou sublinhado e conter apenas letras, números, `_`, `-` e `.`. Isso bloqueia
 * `..`, caminhos absolutos, bytes nulos, arquivos ocultos (como `.htaccess`) e caracteres
 * reservados do Windows (como `:`, usado em drives e fluxos alternativos).
 */
final readonly class LogPathResolver
{
    private const string SEGMENT_PATTERN = '/^[\p{L}\p{N}_][\p{L}\p{N}_.\-]*$/u';

    private const int DIRECTORY_MODE = 0o750;

    public function __construct(private string $baseDirectory)
    {
        if (trim($this->baseDirectory) === '' || str_contains($this->baseDirectory, "\0")) {
            throw new InvalidArgumentException('Caminho do diretório de logs inválido.');
        }
    }

    /**
     * Retorna o caminho absoluto do arquivo de log, criando os diretórios necessários.
     *
     * @throws InvalidArgumentException Quando o nome do arquivo é inseguro.
     * @throws RuntimeException         Quando um diretório não pode ser criado ou resolvido.
     */
    public function resolve(?string $file = null): string
    {
        $base = $this->prepareDirectory($this->baseDirectory);

        if ($file === null) {
            return $base . DIRECTORY_SEPARATOR . 'debug-' . date('Y-m-d') . '.log';
        }

        $segments = $this->parseSegments($file);
        $name = array_pop($segments);

        // Desce um nível por vez e confere o destino real de cada um antes de continuar. Assim um link
        // (symlink ou junction do Windows) para fora da base é recusado antes de qualquer mkdir por ele.
        $directory = $base;

        foreach ($segments as $segment) {
            $directory = $this->descend($directory, $segment, $base);
        }

        $path = $directory . DIRECTORY_SEPARATOR . $name;

        if (is_link($path)) {
            throw new InvalidArgumentException('Links simbólicos não são permitidos como arquivo de log.');
        }

        return $path;
    }

    /**
     * @return non-empty-list<string>
     */
    private function parseSegments(string $file): array
    {
        if (str_contains($file, "\0")) {
            throw new InvalidArgumentException('Nome de arquivo de log inválido: contém byte nulo.');
        }

        if (preg_match('#^([\\\\/]|[A-Za-z]:)#', $file) === 1) {
            throw new InvalidArgumentException(
                'Informe o arquivo de log como caminho relativo ao diretório de logs, sem caminho absoluto.',
            );
        }

        $segments = [];

        foreach (preg_split('#[\\\\/]+#', $file, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $segment) {
            if ($segment === '.') {
                continue;
            }

            if ($segment === '..') {
                throw new InvalidArgumentException('Path traversal detectado no caminho do arquivo de log.');
            }

            if (preg_match(self::SEGMENT_PATTERN, $segment) !== 1) {
                throw new InvalidArgumentException(sprintf(
                    'Nome de arquivo de log inválido: "%s". Use letras, números, "_", "-" e "." (sem iniciar por ponto).',
                    $segment,
                ));
            }

            $segments[] = $segment;
        }

        if ($segments === []) {
            throw new InvalidArgumentException('Nome de arquivo de log vazio.');
        }

        return $segments;
    }

    /**
     * Retorna o caminho real de `$parent/$segment`, criando o diretório se ele não existir.
     *
     * @throws InvalidArgumentException Quando o destino real fica fora de `$base`.
     */
    private function descend(string $parent, string $segment, string $base): string
    {
        $directory = $parent . DIRECTORY_SEPARATOR . $segment;

        // Se já existe, o realpath() revela para onde um link aponta antes de qualquer escrita.
        $real = is_dir($directory) ? realpath($directory) : false;

        if ($real !== false && !self::isWithin($real, $base)) {
            throw new InvalidArgumentException('O diretório de destino do log está fora do diretório de logs permitido.');
        }

        return $this->prepareDirectory($directory);
    }

    private function prepareDirectory(string $directory): string
    {
        if (!is_dir($directory) && !@mkdir($directory, self::DIRECTORY_MODE, true) && !is_dir($directory)) {
            throw new RuntimeException(sprintf('Não foi possível criar o diretório de logs: %s', $directory));
        }

        $resolved = realpath($directory);

        if ($resolved === false) {
            throw new RuntimeException(sprintf('Não foi possível resolver o diretório de logs: %s', $directory));
        }

        return $resolved;
    }

    private static function isWithin(string $path, string $base): bool
    {
        $path = rtrim($path, DIRECTORY_SEPARATOR);
        $base = rtrim($base, DIRECTORY_SEPARATOR);

        // O sistema de arquivos do Windows não diferencia maiúsculas de minúsculas.
        if (DIRECTORY_SEPARATOR === '\\') {
            $path = strtolower($path);
            $base = strtolower($base);
        }

        return $path === $base || str_starts_with($path, $base . DIRECTORY_SEPARATOR);
    }
}
