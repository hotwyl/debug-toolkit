<?php

declare(strict_types=1);

namespace Hotwyl\DebugToolkit\Tests;

use Hotwyl\DebugToolkit\Debug;
use Hotwyl\DebugToolkit\Sanitizer;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\Attributes\BackupGlobals;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[BackupGlobals(true)]
final class DebugTest extends TestCase
{
    use RunsPhpScripts;
    use TemporaryDirectory;

    private const INI_DIRECTIVES = [
        'display_errors',
        'display_startup_errors',
        'log_errors',
        'html_errors',
        'max_execution_time',
    ];

    /**
     * @var array<string, string|false>
     */
    private array $originalIni = [];

    private int $originalErrorReporting = 0;

    protected function setUp(): void
    {
        foreach (self::INI_DIRECTIVES as $directive) {
            $this->originalIni[$directive] = ini_get($directive);
        }

        $this->originalErrorReporting = error_reporting();

        Debug::reset();
        Debug::setLogPath($this->createTemporaryDirectory());
    }

    protected function tearDown(): void
    {
        Debug::reset();

        foreach ($this->originalIni as $directive => $value) {
            if ($value !== false) {
                ini_set($directive, $value);
            }
        }

        error_reporting($this->originalErrorReporting);
        $this->removeTemporaryDirectory();
    }

    public function testIniciaDesativadoPorSeguranca(): void
    {
        $this->assertFalse(Debug::isEnabled());
    }

    public function testModoProducaoOcultaErrosMasContinuaRegistrando(): void
    {
        Debug::init(false);

        $this->assertFalse(Debug::isEnabled());
        $this->assertSame('0', ini_get('display_errors'));
        $this->assertSame('0', ini_get('display_startup_errors'));
        $this->assertSame('1', ini_get('log_errors'));
        $this->assertSame(E_ALL & ~E_DEPRECATED, error_reporting());
    }

    public function testModoDesenvolvimentoExibeTodosOsErros(): void
    {
        Debug::init(true, unlimitedExecutionTime: true);

        $this->assertTrue(Debug::isEnabled());
        $this->assertSame('1', ini_get('display_errors'));
        $this->assertSame('1', ini_get('display_startup_errors'));
        $this->assertSame('1', ini_get('log_errors'));
        $this->assertSame(E_ALL, error_reporting());
        $this->assertSame('0', ini_get('max_execution_time'));
    }

    public function testNaoUsaHtmlNosErrosDoPhpEmCli(): void
    {
        Debug::init(true);

        $this->assertSame('0', ini_get('html_errors'));
    }

    public function testNaoAlteraOTempoMaximoSemOptIn(): void
    {
        ini_set('max_execution_time', '45');

        Debug::init(true);

        $this->assertSame('45', ini_get('max_execution_time'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function debugConstants(): iterable
    {
        yield 'sem constante' => ['none:', 'desligado'];
        yield 'true booleano' => ['bool:true', 'ligado'];
        yield 'false booleano' => ['bool:false', 'desligado'];
        yield 'string "true"' => ['string:true', 'ligado'];
        yield 'string "1"' => ['string:1', 'ligado'];
        yield 'string "false" não pode ligar' => ['string:false', 'desligado'];
        yield 'string "0"' => ['string:0', 'desligado'];
        yield 'string "off"' => ['string:off', 'desligado'];
        yield 'string vazia' => ['string:', 'desligado'];
        yield 'texto inválido' => ['string:talvez', 'desligado'];
        yield 'inteiro 1' => ['int:1', 'ligado'];
        yield 'inteiro 0' => ['int:0', 'desligado'];
    }

    #[DataProvider('debugConstants')]
    public function testLeAConstanteGlobalDebugComSeguranca(string $argument, string $expected): void
    {
        $result = $this->runFixture('debug_constant.php', $argument);

        $this->assertSame($expected, $result['output']);
        $this->assertSame(0, $result['status']);
    }

    public function testParametroExplicitoTemPrioridadeSobreAConstante(): void
    {
        $this->assertSame('desligado', $this->runFixture('debug_constant.php', 'bool:true', 'false')['output']);
        $this->assertSame('ligado', $this->runFixture('debug_constant.php', 'bool:false', 'true')['output']);
    }

    public function testNaoProduzSaidaForaDoModoDebug(): void
    {
        Debug::init(false);

        ob_start();
        Debug::dump('oculto');
        Debug::debug('oculto', exit: false);
        $output = (string) ob_get_clean();

        $this->assertSame('', $output);
        $this->assertSame([], Debug::info());
        $this->assertSame([], Debug::request());
    }

    public function testDumpExibeSemEncerrarAExecucao(): void
    {
        Debug::init(true);

        ob_start();
        Debug::dump(['item' => 123]);
        $output = (string) ob_get_clean();

        $this->assertStringContainsString('[item] => 123', $output);
        $this->assertStringNotContainsString('[debug]', $output);
    }

    public function testDebugInformaOArquivoEALinhaDeQuemChamou(): void
    {
        Debug::init(true);

        ob_start();
        Debug::debug(['status' => 'ok'], true, false);
        $output = (string) ob_get_clean();

        $this->assertStringContainsString('[status] => ok', $output);
        $this->assertStringContainsString('string(2) "ok"', $output);
        $this->assertMatchesRegularExpression('/\[debug\] .*DebugTest\.php:\d+/', $output);
    }

    public function testDebugEscapaHtmlParaEvitarXss(): void
    {
        Debug::init(true);

        ob_start();
        Debug::debug(['payload' => '<script>alert("xss")</script>'], false, false, asHtml: true);
        $output = (string) ob_get_clean();

        $this->assertStringNotContainsString('<script>', $output);
        $this->assertStringContainsString('&lt;script&gt;', $output);
        $this->assertStringContainsString('DebugTest.php:', $output);
    }

    public function testDebugEncerraAExecucaoComStatusUm(): void
    {
        $result = $this->runFixture('debug_and_exit.php');

        $this->assertSame(1, $result['status']);
        $this->assertStringContainsString('[chave] => valor', $result['output']);
        $this->assertStringContainsString('debug_and_exit.php:', $result['output']);
        $this->assertStringNotContainsString('NAO DEVE APARECER', $result['output']);
    }

    public function testLogFuncionaMesmoForaDoModoDebug(): void
    {
        Debug::init(false);

        $path = Debug::log(['evento' => 'checkout', 'password' => 'segredo']);

        $this->assertFileExists($path);
        // realpath() nos dois lados: no Windows o diretório temporário pode usar nomes curtos (ex.: RUNNER~1).
        $this->assertSame(realpath(Debug::getLogPath()), realpath(dirname($path)));
        $this->assertStringContainsString('"evento":"checkout"', (string) file_get_contents($path));
        $this->assertStringNotContainsString('segredo', (string) file_get_contents($path));
    }

    public function testLogGravaEmArquivoRelativoEBloqueiaPathTraversal(): void
    {
        $path = Debug::log('ok', 'workers/fila.log');

        $this->assertStringEndsWith('fila.log', $path);

        $this->expectException(InvalidArgumentException::class);

        Debug::log('x', '../fora.log');
    }

    public function testRegistraExcecoes(): void
    {
        $path = Debug::exception(new RuntimeException('Falha na integração', 502), 'excecoes.log');

        $content = (string) file_get_contents($path);
        $this->assertStringContainsString('"exception":"RuntimeException"', $content);
        $this->assertStringContainsString('"code":502', $content);
        $this->assertStringContainsString('Falha na integração', $content);
    }

    public function testUsaDiretorioTemporarioQuandoNaoConfigurado(): void
    {
        Debug::reset();

        $this->assertSame(sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'debug-toolkit', Debug::getLogPath());
        $this->assertStringNotContainsString('vendor', Debug::getLogPath());
    }

    public function testInitAceitaODiretorioDeLogs(): void
    {
        $directory = $this->createTemporaryDirectory();

        Debug::init(false, $directory);

        $this->assertSame($directory, Debug::getLogPath());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidLogPaths(): iterable
    {
        yield 'vazio' => [''];
        yield 'somente espaços' => ['   '];
        yield 'byte nulo' => ["logs\0"];
    }

    #[DataProvider('invalidLogPaths')]
    public function testRejeitaDiretorioDeLogInvalido(string $path): void
    {
        $this->expectException(InvalidArgumentException::class);

        Debug::setLogPath($path);
    }

    public function testInfoEPedidoRetornamDadosNoModoDebug(): void
    {
        Debug::init(true);
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = ['password' => 'segredo', 'nome' => 'alice'];

        $info = Debug::info();
        $request = Debug::request();

        $this->assertSame(PHP_VERSION, $info['php_version']);
        $this->assertSame('POST', $request['method']);
        $this->assertIsArray($request['post']);
        $this->assertSame(Sanitizer::MASK, $request['post']['password']);
        $this->assertSame('alice', $request['post']['nome']);
    }

    public function testSanitizeMascaraChavesPadrao(): void
    {
        $this->assertSame(
            ['senha' => Sanitizer::MASK, 'nome' => 'alice'],
            Debug::sanitize(['senha' => '123', 'nome' => 'alice']),
        );
    }

    public function testSetSensitiveKeysSubstituiAListaPadrao(): void
    {
        Debug::setSensitiveKeys(['chave_interna']);

        $this->assertSame(
            ['chave_interna' => Sanitizer::MASK, 'password' => '123'],
            Debug::sanitize(['chave_interna' => 'x', 'password' => '123']),
        );
    }

    public function testAddSensitiveKeysEstendeAListaPadrao(): void
    {
        Debug::addSensitiveKeys(['chave_interna']);

        $this->assertSame(
            ['chave_interna' => Sanitizer::MASK, 'password' => Sanitizer::MASK],
            Debug::sanitize(['chave_interna' => 'x', 'password' => '123']),
        );
    }

    public function testResetRestauraOEstadoPadrao(): void
    {
        Debug::init(true);
        Debug::setSensitiveKeys(['x']);

        Debug::reset();

        $this->assertFalse(Debug::isEnabled());
        $this->assertSame(['password' => Sanitizer::MASK], Debug::sanitize(['password' => '1']));
        $this->assertSame(['x' => '1'], Debug::sanitize(['x' => '1']));
    }

    public function testMeasureRetornaOResultadoEExibeTempoEMemoria(): void
    {
        Debug::init(true);

        ob_start();
        $result = Debug::measure(static fn (): int => array_sum(range(1, 1000)), 'soma');
        $output = (string) ob_get_clean();

        $this->assertSame(500500, $result);
        // Formato pt-BR em toda a linha: vírgula decimal e ponto de milhar.
        $this->assertMatchesRegularExpression('/soma: [\d.]+,\d{2} ms \| memória: [+-][\d.,]+ \w+ \| pico: [\d.,]+ \w+/', $output);
        $this->assertStringContainsString('DebugTest.php:', $output);
    }

    public function testMeasureApenasExecutaForaDoModoDebug(): void
    {
        ob_start();
        $result = Debug::measure(static fn (): string => 'pronto');
        $output = (string) ob_get_clean();

        $this->assertSame('pronto', $result);
        $this->assertSame('', $output);
    }

    public function testMeasurePreservaExcecoesEAindaExibeAMedicao(): void
    {
        Debug::init(true);

        $caught = null;

        ob_start();

        try {
            Debug::measure(static function (): never {
                throw new LogicException('falhou');
            }, 'com erro');
        } catch (LogicException $exception) {
            $caught = $exception;
        }

        $output = (string) ob_get_clean();

        $this->assertInstanceOf(LogicException::class, $caught);
        $this->assertSame('falhou', $caught->getMessage());
        $this->assertStringContainsString('com erro:', $output);
    }
}
