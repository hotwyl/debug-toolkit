<?php

declare(strict_types=1);

namespace Hotwyl\DebugToolkit\Tests;

use Hotwyl\DebugToolkit\Debug;
use Hotwyl\DebugToolkit\Sanitizer;
use PHPUnit\Framework\Attributes\BackupGlobals;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[BackupGlobals(true)]
final class FunctionsTest extends TestCase
{
    use TemporaryDirectory;

    private string $originalDisplayErrors = '';

    private int $originalErrorReporting = 0;

    protected function setUp(): void
    {
        $this->originalDisplayErrors = (string) ini_get('display_errors');
        $this->originalErrorReporting = error_reporting();

        Debug::reset();
        Debug::setLogPath($this->createTemporaryDirectory());
    }

    protected function tearDown(): void
    {
        Debug::reset();
        ini_set('display_errors', $this->originalDisplayErrors);
        error_reporting($this->originalErrorReporting);
        $this->removeTemporaryDirectory();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function helperFunctions(): iterable
    {
        foreach (
            [
                'debug_init',
                'debug',
                'debug_dump',
                'debug_log',
                'debug_exception',
                'debug_info',
                'debug_request',
                'debug_measure',
            ] as $function
        ) {
            yield $function => [$function];
        }
    }

    #[DataProvider('helperFunctions')]
    public function testFuncoesGlobaisSaoCarregadasPeloAutoload(string $function): void
    {
        $this->assertTrue(function_exists($function), "A função {$function}() deveria existir.");
    }

    public function testDebugInitConfiguraOModo(): void
    {
        debug_init(true);
        $this->assertTrue(Debug::isEnabled());

        debug_init(false, $this->createTemporaryDirectory());
        $this->assertFalse(Debug::isEnabled());
    }

    public function testDebugEDebugDumpNaoProduzemSaidaEmProducao(): void
    {
        debug_init(false);

        ob_start();
        debug('oculto', true, false);
        debug_dump('oculto');
        $output = (string) ob_get_clean();

        $this->assertSame('', $output);
    }

    public function testDebugInformaOChamadorEmVezDoArquivoDeFuncoes(): void
    {
        debug_init(true);

        ob_start();
        debug(['status' => 'ok'], true, false);
        $output = (string) ob_get_clean();

        $this->assertStringContainsString('[status] => ok', $output);
        $this->assertStringContainsString('string(2) "ok"', $output);
        $this->assertStringContainsString('FunctionsTest.php:', $output);
        $this->assertStringNotContainsString('functions.php', $output);
    }

    public function testDebugAceitaFormatoHtmlExplicito(): void
    {
        debug_init(true);

        ob_start();
        debug('<b>x</b>', false, false, true);
        debug_dump('<i>y</i>', false, true);
        $output = (string) ob_get_clean();

        $this->assertStringContainsString('&lt;b&gt;x&lt;/b&gt;', $output);
        $this->assertStringContainsString('&lt;i&gt;y&lt;/i&gt;', $output);
        $this->assertStringContainsString('<pre', $output);
    }

    public function testDebugDumpExibeOsDados(): void
    {
        debug_init(true);

        ob_start();
        debug_dump(['item' => 123], true);
        $output = (string) ob_get_clean();

        $this->assertStringContainsString('[item] => 123', $output);
        $this->assertStringContainsString('int(123)', $output);
    }

    public function testDebugLogEDebugExceptionGravamNoDiretorioConfigurado(): void
    {
        $logPath = debug_log(['usuario' => 'bob', 'token' => 'abc'], 'app.log');
        $exceptionPath = debug_exception(new RuntimeException('Erro simulado', 500), 'excecoes.log');

        $this->assertStringContainsString('"usuario":"bob"', (string) file_get_contents($logPath));
        $this->assertStringNotContainsString('abc', (string) file_get_contents($logPath));
        $this->assertStringContainsString('Erro simulado', (string) file_get_contents($exceptionPath));
    }

    public function testDebugInfoEDebugRequestRetornamDadosApenasNoModoDebug(): void
    {
        $infoOff = debug_info();
        $requestOff = debug_request();

        $this->assertSame([], $infoOff);
        $this->assertSame([], $requestOff);

        debug_init(true);
        $_POST = ['password' => 'segredo'];

        $info = debug_info();
        $request = debug_request();

        $this->assertSame(PHP_VERSION, $info['php_version']);
        $this->assertIsArray($request['post']);
        $this->assertSame(Sanitizer::MASK, $request['post']['password']);
    }

    public function testDebugMeasureRetornaOResultadoDoCallback(): void
    {
        $this->assertSame(42, debug_measure(static fn (): int => 42));

        debug_init(true);

        ob_start();
        $result = debug_measure(static fn (): string => 'ok', 'tarefa');
        $output = (string) ob_get_clean();

        $this->assertSame('ok', $result);
        $this->assertStringContainsString('tarefa:', $output);
    }
}
