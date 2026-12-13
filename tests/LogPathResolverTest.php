<?php

declare(strict_types=1);

namespace Hotwyl\DebugToolkit\Tests;

use Hotwyl\DebugToolkit\LogPathResolver;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class LogPathResolverTest extends TestCase
{
    use TemporaryDirectory;

    private string $base;

    private LogPathResolver $resolver;

    protected function setUp(): void
    {
        $this->base = $this->createTemporaryDirectory();
        $this->resolver = new LogPathResolver($this->base);
    }

    protected function tearDown(): void
    {
        $this->removeTemporaryDirectory();
    }

    public function testUsaArquivoDiarioPorPadraoECriaODiretorioBase(): void
    {
        $path = $this->resolver->resolve();

        $this->assertDirectoryExists($this->base);
        $this->assertSame(
            realpath($this->base) . DIRECTORY_SEPARATOR . 'debug-' . date('Y-m-d') . '.log',
            $path,
        );
    }

    public function testCriaSubdiretoriosParaCaminhosRelativos(): void
    {
        $path = $this->resolver->resolve('workers/fila\\app.log');

        $this->assertDirectoryExists(dirname($path));
        $this->assertSame('app.log', basename($path));
        $this->assertStringEndsWith(
            'workers' . DIRECTORY_SEPARATOR . 'fila' . DIRECTORY_SEPARATOR . 'app.log',
            $path,
        );
    }

    public function testCriaDiretoriosSemPermissaoParaOutrosUsuarios(): void
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            $this->markTestSkipped('Permissões POSIX não se aplicam ao Windows.');
        }

        $path = $this->resolver->resolve('privado/app.log');

        // O umask só remove bits, então "outros" nunca recebe permissão com o modo 0750.
        $this->assertSame(0, fileperms($this->base) & 0o007);
        $this->assertSame(0, fileperms(dirname($path)) & 0o007);
    }

    public function testIgnoraSegmentosPontoESeparadoresRepetidos(): void
    {
        $this->assertSame(
            $this->resolver->resolve('sub/app.log'),
            $this->resolver->resolve('sub/./\\/app.log'),
        );
    }

    public function testAceitaNomesComAcentos(): void
    {
        $this->assertSame('relatório-março.log', basename($this->resolver->resolve('relatório-março.log')));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unsafePaths(): iterable
    {
        yield 'path traversal simples' => ['../escape.log'];
        yield 'path traversal em subdiretório' => ['sub/../../escape.log'];
        yield 'path traversal com barra invertida' => ['..\\escape.log'];
        yield 'byte nulo' => ["ruim\0nome.log"];
        yield 'caminho absoluto unix' => ['/etc/passwd'];
        yield 'caminho absoluto windows' => ['C:\\Windows\\sistema.log'];
        yield 'unidade relativa windows' => ['C:sistema.log'];
        yield 'caminho UNC' => ['\\\\servidor\\compartilhamento\\app.log'];
        yield 'fluxo alternativo ntfs' => ['app.log:oculto'];
        yield 'arquivo oculto' => ['.htaccess'];
        yield 'somente pontos' => ['...'];
        yield 'caractere reservado' => ['app*.log'];
        yield 'vazio' => [''];
        yield 'somente separadores' => ['//'];
    }

    #[DataProvider('unsafePaths')]
    public function testBloqueiaCaminhosInseguros(string $unsafe): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->resolver->resolve($unsafe);
    }

    public function testNaoCriaDiretoriosForaDaBaseAoRejeitarUmCaminho(): void
    {
        $outside = dirname($this->base) . DIRECTORY_SEPARATOR . 'debug-toolkit-fora-' . bin2hex(random_bytes(4));

        try {
            $this->resolver->resolve('../' . basename($outside) . '/app.log');
            $this->fail('Era esperada uma InvalidArgumentException.');
        } catch (InvalidArgumentException) {
            $this->assertDirectoryDoesNotExist($outside);
        }
    }

    public function testRejeitaLinkSimbolicoComoArquivoDeLog(): void
    {
        mkdir($this->base, 0o750, true);
        $target = $this->base . DIRECTORY_SEPARATOR . 'alvo.txt';
        file_put_contents($target, '');

        if (!@symlink($target, $this->base . DIRECTORY_SEPARATOR . 'atalho.log')) {
            $this->markTestSkipped('Não foi possível criar links simbólicos neste ambiente.');
        }

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Links simbólicos');

        $this->resolver->resolve('atalho.log');
    }

    public function testRejeitaSubdiretorioQueApontaParaForaDaBase(): void
    {
        $outside = $this->linkToOutsideDirectory();

        try {
            $this->resolver->resolve('externo/app.log');
            $this->fail('Era esperada uma InvalidArgumentException.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('fora do diretório de logs', $exception->getMessage());
        } finally {
            @rmdir($outside);
        }
    }

    public function testNaoCriaDiretoriosForaDaBaseAtravesDeLinkParaDiretorio(): void
    {
        $outside = $this->linkToOutsideDirectory();

        try {
            $this->resolver->resolve('externo/novo/app.log');
            $this->fail('Era esperada uma InvalidArgumentException.');
        } catch (InvalidArgumentException) {
            $this->assertDirectoryDoesNotExist(
                $outside . DIRECTORY_SEPARATOR . 'novo',
                'Um diretório foi criado fora da pasta de logs.',
            );
        } finally {
            @rmdir($outside . DIRECTORY_SEPARATOR . 'novo');
            @rmdir($outside);
        }
    }

    public function testLancaExcecaoQuandoODiretorioNaoPodeSerCriado(): void
    {
        $file = $this->base . '-arquivo';
        file_put_contents($file, '');

        try {
            $this->expectException(RuntimeException::class);

            (new LogPathResolver($file . DIRECTORY_SEPARATOR . 'logs'))->resolve();
        } finally {
            unlink($file);
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidBaseDirectories(): iterable
    {
        yield 'vazio' => [''];
        yield 'somente espaços' => ['   '];
        yield 'byte nulo' => ["logs\0"];
    }

    #[DataProvider('invalidBaseDirectories')]
    public function testRejeitaDiretorioBaseInvalido(string $directory): void
    {
        $this->expectException(InvalidArgumentException::class);

        new LogPathResolver($directory);
    }

    /**
     * Cria uma pasta fora da base e o link `externo` dentro da base apontando para ela.
     *
     * Ignora o teste quando o ambiente não permite criar links.
     *
     * @return string Caminho da pasta externa.
     */
    private function linkToOutsideDirectory(): string
    {
        $outside = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'debug-toolkit-externo-' . bin2hex(random_bytes(4));
        mkdir($outside);
        mkdir($this->base, 0o750, true);

        if (!$this->createDirectoryLink($this->base . DIRECTORY_SEPARATOR . 'externo', $outside)) {
            @rmdir($outside);
            $this->markTestSkipped('Não foi possível criar links para diretórios neste ambiente.');
        }

        return $outside;
    }
}
