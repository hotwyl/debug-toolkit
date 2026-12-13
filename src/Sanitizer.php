<?php

declare(strict_types=1);

namespace Hotwyl\DebugToolkit;

use SensitiveParameter;

/**
 * Mascara valores associados a chaves sensíveis em arrays, objetos e URLs.
 *
 * A detecção usa o nome da chave (trecho contido, sem diferenciar maiúsculas).
 * Separadores (`-`, `.`, espaço) e camelCase são convertidos para `snake_case`
 * antes da comparação, então `X-Api-Key`, `apiKey` e `API_KEY` casam com `api_key`.
 *
 * Somente o nome da chave é analisado: textos soltos, como o conteúdo de uma
 * mensagem de exceção, não são inspecionados.
 */
final readonly class Sanitizer
{
    public const string MASK = '[MASCARADO]';

    public const string DEPTH_EXCEEDED = '[PROFUNDIDADE MÁXIMA]';

    public const string RECURSION = '[RECURSÃO]';

    /**
     * Trechos de nomes de chave considerados sensíveis por padrão.
     *
     * @var list<string>
     */
    public const array DEFAULT_KEYS = [
        'password',
        'passwd',
        'pwd',
        'senha',
        'secret',
        'segredo',
        'token',
        'jwt',
        'csrf',
        'xsrf',
        'api_key',
        'apikey',
        'app_key',
        'access_key',
        'private_key',
        'encryption_key',
        'authorization',
        'php_auth',
        'cookie',
        'session',
        'sessid',
        'credit_card',
        'card_number',
        'cartao',
        'cvv',
        'cvc',
        'ssn',
        'cpf',
        'db_pass',
        'database_url',
        'dsn',
    ];

    private const int MAX_DEPTH = 20;

    /**
     * @var list<string>
     */
    private array $patterns;

    /**
     * @param list<string> $sensitiveKeys Trechos de nomes de chave a mascarar.
     */
    public function __construct(array $sensitiveKeys = self::DEFAULT_KEYS)
    {
        $patterns = [];

        foreach ($sensitiveKeys as $key) {
            $pattern = self::normalize(trim($key));

            if ($pattern !== '') {
                $patterns[] = $pattern;
            }
        }

        $this->patterns = array_values(array_unique($patterns));
    }

    /**
     * Mascara recursivamente os valores de chaves sensíveis.
     *
     * Objetos são convertidos em arrays com a chave `__class` e suas propriedades
     * (inclusive privadas e protegidas), para que também sejam mascarados.
     */
    public function sanitize(#[SensitiveParameter] mixed $data): mixed
    {
        return $this->walk($data, 0, []);
    }

    public function isSensitive(string $key): bool
    {
        $normalized = self::normalize($key);

        foreach ($this->patterns as $pattern) {
            if (str_contains($normalized, $pattern)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Mascara os parâmetros sensíveis da query string de uma URL (ex.: `/rota?token=abc`).
     */
    public function maskUrl(string $url): string
    {
        $position = strpos($url, '?');

        if ($position === false) {
            return $url;
        }

        return substr($url, 0, $position + 1) . $this->maskQueryString(substr($url, $position + 1));
    }

    /**
     * Mascara os parâmetros sensíveis de uma query string (ex.: `a=1&token=abc`).
     */
    public function maskQueryString(string $query): string
    {
        if ($query === '') {
            return '';
        }

        $pairs = explode('&', $query);

        foreach ($pairs as $index => $pair) {
            $name = explode('=', $pair, 2)[0];

            if ($this->isSensitive(urldecode($name))) {
                $pairs[$index] = $name . '=' . self::MASK;
            }
        }

        return implode('&', $pairs);
    }

    /**
     * @param array<int, true> $visitedObjects Objetos do caminho atual, indexados por spl_object_id().
     */
    private function walk(mixed $value, int $depth, array $visitedObjects): mixed
    {
        if (is_resource($value)) {
            return '[recurso: ' . get_resource_type($value) . ']';
        }

        if (!is_array($value) && !is_object($value)) {
            return $value;
        }

        if ($depth >= self::MAX_DEPTH) {
            return self::DEPTH_EXCEEDED;
        }

        if (is_object($value)) {
            $id = spl_object_id($value);

            if (isset($visitedObjects[$id])) {
                return self::RECURSION;
            }

            $visitedObjects[$id] = true;
            $value = ['__class' => $value::class] + $this->properties($value);
        }

        $sanitized = [];

        foreach ($value as $key => $item) {
            $sanitized[$key] = is_string($key) && $this->isSensitive($key)
                ? self::MASK
                : $this->walk($item, $depth + 1, $visitedObjects);
        }

        return $sanitized;
    }

    /**
     * @return array<string, mixed>
     */
    private function properties(object $object): array
    {
        $properties = [];

        // O cast para array prefixa propriedades privadas/protegidas com bytes nulos ("\0Classe\0nome").
        foreach ((array) $object as $name => $value) {
            $name = (string) $name;
            $position = strrpos($name, "\0");
            $properties[$position === false ? $name : substr($name, $position + 1)] = $value;
        }

        return $properties;
    }

    private static function normalize(string $key): string
    {
        return strtolower(preg_replace('/(?<=[a-z0-9])(?=[A-Z])|[\s.\-]+/', '_', $key) ?? $key);
    }
}
