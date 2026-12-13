<?php

declare(strict_types=1);

namespace Hotwyl\DebugToolkit\Tests;

use Hotwyl\DebugToolkit\Inspector;
use Hotwyl\DebugToolkit\Sanitizer;
use PHPUnit\Framework\Attributes\BackupGlobals;
use PHPUnit\Framework\TestCase;

#[BackupGlobals(true)]
final class InspectorTest extends TestCase
{
    private Inspector $inspector;

    protected function setUp(): void
    {
        $this->inspector = new Inspector(new Sanitizer());
    }

    public function testRetornaDiagnosticoDoAmbiente(): void
    {
        $info = $this->inspector->environment();

        $this->assertSame(PHP_VERSION, $info['php_version']);
        $this->assertGreaterThan(0, $info['memory_usage']);
        $this->assertGreaterThanOrEqual($info['memory_usage'], $info['memory_peak_usage']);
        $this->assertGreaterThanOrEqual(0.0, $info['execution_time']);
        $this->assertContains(__FILE__, $info['included_files']);
        $this->assertContains('json', $info['loaded_extensions']);
        $this->assertSame(error_reporting(), $info['error_reporting']);
        $this->assertIsArray($info['php_ini']);
    }

    public function testMascaraValoresSensiveisDoPhpIni(): void
    {
        $info = $this->inspector->environment();

        $this->assertIsArray($info['php_ini']);

        foreach (array_keys($info['php_ini']) as $name) {
            if (str_contains((string) $name, 'cookie')) {
                $this->assertSame(Sanitizer::MASK, $info['php_ini'][$name], "A diretiva {$name} deveria ser mascarada.");
            }
        }
    }

    public function testCapturaMetodoEUriMascarandoParametrosSensiveis(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['REQUEST_URI'] = '/redefinir?id=7&token=abc123';

        $request = $this->inspector->request();

        $this->assertSame('POST', $request['method']);
        $this->assertSame('/redefinir?id=7&token=' . Sanitizer::MASK, $request['uri']);
        $this->assertIsArray($request['server']);
        $this->assertSame('/redefinir?id=7&token=' . Sanitizer::MASK, $request['server']['REQUEST_URI']);
    }

    public function testMascaraQueryStringEReferer(): void
    {
        $_SERVER['QUERY_STRING'] = 'a=1&api_key=segredo';
        $_SERVER['HTTP_REFERER'] = 'https://exemplo.com/?token=xyz';

        $request = $this->inspector->request();

        $this->assertIsArray($request['server']);
        $this->assertSame('a=1&api_key=' . Sanitizer::MASK, $request['server']['QUERY_STRING']);
        $this->assertSame('https://exemplo.com/?token=' . Sanitizer::MASK, $request['server']['HTTP_REFERER']);
        $this->assertIsArray($request['headers']);
        $this->assertSame('https://exemplo.com/?token=' . Sanitizer::MASK, $request['headers']['Referer']);
    }

    public function testMascaraDadosSensiveisDasSuperglobais(): void
    {
        $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer jwt-super-secreto';
        $_SERVER['HTTP_X_API_KEY'] = 'chave-da-api';
        $_SERVER['HTTP_X_CUSTOM'] = 'valor-visivel';
        $_SERVER['PHP_AUTH_PW'] = 'senha-basic';
        $_POST = ['username' => 'alice', 'password' => 'minha-senha'];
        $_GET = ['senha' => 'outra-senha', 'pagina' => '2'];
        $_COOKIE = ['PHPSESSID' => 'sess123', 'theme' => 'dark'];
        $_SESSION = ['user_id' => 7, 'api_token' => 'tok_xyz'];

        $request = $this->inspector->request();
        $serialized = serialize($request);

        foreach (['jwt-super-secreto', 'chave-da-api', 'senha-basic', 'minha-senha', 'outra-senha', 'sess123', 'tok_xyz'] as $secret) {
            $this->assertStringNotContainsString($secret, $serialized, "O valor '{$secret}' vazou na saída.");
        }

        $this->assertIsArray($request['post']);
        $this->assertSame('alice', $request['post']['username']);
        $this->assertIsArray($request['cookies']);
        $this->assertSame('dark', $request['cookies']['theme']);
        $this->assertIsArray($request['session']);
        $this->assertSame(7, $request['session']['user_id']);
        $this->assertIsArray($request['headers']);
        $this->assertSame('valor-visivel', $request['headers']['X-Custom']);
        $this->assertSame(Sanitizer::MASK, $request['headers']['Authorization']);
        $this->assertSame(Sanitizer::MASK, $request['headers']['X-Api-Key']);
    }

    public function testPermiteObterDadosSemMascaramento(): void
    {
        $_POST = ['password' => 'minha-senha'];
        $_SERVER['REQUEST_URI'] = '/x?token=abc';

        $request = $this->inspector->request(sanitize: false);

        $this->assertIsArray($request['post']);
        $this->assertSame('minha-senha', $request['post']['password']);
        $this->assertSame('/x?token=abc', $request['uri']);
    }

    public function testRetornaNuloParaSessaoNaoIniciada(): void
    {
        unset($_SESSION);

        $this->assertNull($this->inspector->request()['session']);
    }
}
