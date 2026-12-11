<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use hotwyl\DebugToolkit\Debug;

$passed = 0;
$failed = 0;

function assertTrue(bool $condition, string $message): void
{
    global $passed, $failed;

    if ($condition) {
        $passed++;
        echo "[PASS] {$message}" . PHP_EOL;
        return;
    }

    $failed++;
    echo "[FAIL] {$message}" . PHP_EOL;
}

function assertSame(mixed $expected, mixed $actual, string $message): void
{
    assertTrue($expected === $actual, $message . ' (expected: ' . var_export($expected, true) . ', got: ' . var_export($actual, true) . ')');
}

function removeDirectory(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }

    $items = scandir($dir);
    if ($items === false) {
        return;
    }

    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }

        $path = $dir . DIRECTORY_SEPARATOR . $item;
        if (is_dir($path) && !is_link($path)) {
            removeDirectory($path);
        } else {
            unlink($path);
        }
    }

    rmdir($dir);
}

$tempLogDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'debug-toolkit-test-' . bin2hex(random_bytes(6));

try {
    // 1. Modo produção (fail-safe por padrão)
    Debug::reset();
    Debug::init(false, $tempLogDir);

    assertSame(false, Debug::isEnabled(), 'Debug deve estar desabilitado em produção');
    assertSame('0', ini_get('display_errors'), 'display_errors deve ser 0 em produção');
    assertSame(0, error_reporting(), 'error_reporting deve ser 0 em produção');
    assertSame([], getDebugInfo(), 'getDebugInfo() deve retornar array vazio em produção');
    assertSame([], request_info(), 'request_info() deve retornar array vazio em produção');

    ob_start();
    debug('nao deve aparecer', true, false);
    debug_dump('nao deve aparecer');
    $prodOutput = (string) ob_get_clean();
    assertSame('', $prodOutput, 'debug() e debug_dump() não devem produzir saída em produção');

    // 2. Modo desenvolvimento + constante DEBUG
    Debug::reset();
    if (!defined('DEBUG')) {
        define('DEBUG', true);
    }
    debug_init(null, $tempLogDir, true);

    assertSame(true, Debug::isEnabled(), 'debug_init(null) deve respeitar a constante DEBUG=true');
    assertSame('1', ini_get('display_errors'), 'display_errors deve ser 1 em modo debug');
    assertSame(E_ALL, error_reporting(), 'error_reporting deve ser E_ALL em modo debug');
    assertSame('0', ini_get('max_execution_time'), 'max_execution_time deve ser 0 quando unlimitedExecutionTime=true');

    // 3. XSS escaping no modo HTML e detecção de arquivo:linha do chamador
    ob_start();
    Debug::debug(['payload' => '<script>alert("xss")</script>'], true, false, true);
    $htmlOutput = (string) ob_get_clean();

    assertTrue(!str_contains($htmlOutput, '<script>'), 'Saída HTML de debug() não deve conter tags <script> sem escape');
    assertTrue(str_contains($htmlOutput, '&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;'), 'Saída HTML de debug() deve escapar caracteres especiais');
    assertTrue(str_contains($htmlOutput, 'DebugTest.php:'), 'debug() deve reportar o arquivo chamador (DebugTest.php)');

    // 4. Saída CLI via helper global debug() e debug_dump()
    ob_start();
    debug(['status' => 'ok'], true, false);
    $cliOutput = (string) ob_get_clean();
    assertTrue(str_contains($cliOutput, '[status] => ok'), 'Helper global debug() deve imprimir print_r');
    assertTrue(str_contains($cliOutput, 'string(2) "ok"'), 'Helper global debug() deve incluir var_dump');
    assertTrue(str_contains($cliOutput, 'DebugTest.php:'), 'Helper global debug() deve indicar o arquivo chamador, não functions.php');

    ob_start();
    debug_dump(['item' => 123]);
    $dumpOutput = (string) ob_get_clean();
    assertTrue(str_contains($dumpOutput, '[item] => 123'), 'debug_dump() deve exibir os dados');

    // 5. getDebugInfo() em modo debug
    $info = getDebugInfo();
    foreach (['memory_usage', 'memory_peak_usage', 'execution_time', 'included_files', 'loaded_extensions', 'php_version', 'php_ini', 'error_reporting'] as $key) {
        assertTrue(array_key_exists($key, $info), "getDebugInfo() deve conter a chave '{$key}'");
    }
    assertSame(PHP_VERSION, $info['php_version'], 'php_version deve corresponder a PHP_VERSION');

    // 6. request_info() e mascaramento de dados sensíveis
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_SERVER['REQUEST_URI'] = '/api/login';
    $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer super-secret-jwt';
    $_SERVER['HTTP_X_CUSTOM'] = 'visible-value';
    $_POST = ['username' => 'alice', 'password' => 'minha-senha-secreta'];
    $_COOKIE = ['PHPSESSID' => 'sess123', 'theme' => 'dark'];
    $_SESSION = ['user_id' => 7, 'api_token' => 'tok_xyz'];

    $req = request_info();
    assertSame('POST', $req['method'], 'request_info() deve capturar REQUEST_METHOD');
    assertSame('/api/login', $req['uri'], 'request_info() deve capturar REQUEST_URI');
    assertSame('alice', $req['post']['username'], 'Campos não sensíveis devem permanecer visíveis');
    assertSame('[REDACTED]', $req['post']['password'], 'password em $_POST deve ser mascarado');
    assertSame('[REDACTED]', $req['cookies']['PHPSESSID'], 'PHPSESSID em $_COOKIE deve ser mascarado');
    assertSame('dark', $req['cookies']['theme'], 'Cookie não sensível deve permanecer visível');
    assertSame('[REDACTED]', $req['session']['api_token'], 'api_token em $_SESSION deve ser mascarado');
    assertSame('[REDACTED]', $req['headers']['Authorization'] ?? null, 'Header Authorization deve ser mascarado');
    assertSame('visible-value', $req['headers']['X-Custom'] ?? null, 'Header não sensível deve permanecer visível');

    // 7. debug_log(): padrão, append, overwrite, subdiretório e mascaramento
    $defaultLog = debug_log(['user' => 'bob', 'secret_key' => 'shhh']);
    assertTrue(is_file($defaultLog), 'debug_log() deve criar o arquivo de log padrão');
    $defaultContent = (string) file_get_contents($defaultLog);
    assertTrue(str_contains($defaultContent, '[user] => bob'), 'Log deve conter dados normais');
    assertTrue(!str_contains($defaultContent, 'shhh'), 'Log não deve conter valor de chave sensível');
    assertTrue(str_contains($defaultContent, '[secret_key] => [REDACTED]'), 'Log deve mascarar secret_key');

    $subLog = debug_log('linha 1', 'sub/./app.log', true);
    debug_log('linha 2', 'sub/app.log', true);
    $subContent = (string) file_get_contents($subLog);
    assertTrue(str_contains($subContent, 'linha 1') && str_contains($subContent, 'linha 2'), 'debug_log() com append=true deve acumular linhas');

    debug_log('sobrescrito', 'sub/app.log', false);
    $overwritten = (string) file_get_contents($subLog);
    assertTrue(!str_contains($overwritten, 'linha 1') && str_contains($overwritten, 'sobrescrito'), 'debug_log() com append=false deve sobrescrever o arquivo');

    // 8. debug_log(): proteção contra Path Traversal e caminhos fora da base
    $traversalAttempts = [
        '../escape.log',
        'sub/../../escape.log',
        "..\\escape.log",
        "bad\0name.log",
        sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'outside.log',
    ];

    foreach ($traversalAttempts as $attempt) {
        $blocked = false;
        try {
            debug_log('teste', $attempt);
        } catch (InvalidArgumentException) {
            $blocked = true;
        }
        assertTrue($blocked, 'debug_log() deve bloquear caminho inseguro: ' . json_encode($attempt));
    }

    // 9. debug_exception()
    $excLog = debug_exception(new RuntimeException('Erro simulado', 500), 'exceptions.log');
    $excContent = (string) file_get_contents($excLog);
    assertTrue(str_contains($excContent, 'RuntimeException'), 'debug_exception() deve registrar o nome da classe');
    assertTrue(str_contains($excContent, 'Erro simulado'), 'debug_exception() deve registrar a mensagem');
    assertTrue(str_contains($excContent, '[code] => 500'), 'debug_exception() deve registrar o código');
} finally {
    removeDirectory($tempLogDir);
    Debug::reset();
}

echo PHP_EOL . "Resumo: {$passed} passaram, {$failed} falharam." . PHP_EOL;
exit($failed > 0 ? 1 : 0);
