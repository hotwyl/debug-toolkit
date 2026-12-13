<?php

declare(strict_types=1);

/**
 * Script auxiliar dos testes: define a constante DEBUG, chama debug_init() e informa se o modo debug ficou ativo.
 *
 * Uso: php debug_constant.php "<tipo>:<valor>" [true|false]
 *
 * - Primeiro argumento: tipo (string, bool, int ou none) e valor da constante DEBUG.
 * - Segundo argumento (opcional): valor explícito passado a debug_init(); sem ele, usa a constante.
 */

require dirname(__DIR__, 2) . '/vendor/autoload.php';

use Hotwyl\DebugToolkit\Debug;

[$type, $raw] = explode(':', $argv[1] ?? 'none', 2) + [1 => ''];

match ($type) {
    'string' => define('DEBUG', $raw),
    'bool' => define('DEBUG', $raw === 'true'),
    'int' => define('DEBUG', (int) $raw),
    default => null,
};

debug_init(isset($argv[2]) ? $argv[2] === 'true' : null);

echo Debug::isEnabled() ? 'ligado' : 'desligado';
