<?php

declare(strict_types=1);

namespace Hotwyl\DebugToolkit\Tests;

use Hotwyl\DebugToolkit\FileLogger;
use Hotwyl\DebugToolkit\LogPathResolver;
use Hotwyl\DebugToolkit\Sanitizer;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;

final class FileLoggerTest extends TestCase
{
    use TemporaryDirectory;

    private string $base;

    private FileLogger $logger;

    protected function setUp(): void
    {
        $this->base = $this->createTemporaryDirectory();
        $this->logger = new FileLogger(new LogPathResolver($this->base), new Sanitizer());
    }

    protected function tearDown(): void
    {
        $this->removeTemporaryDirectory();
    }

    public function testGravaTextoComDataIso8601(): void
    {
        $path = $this->logger->log('Pedido criado');

        $this->assertMatchesRegularExpression(
            '/^\[\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}\] Pedido criado\R$/',
            $this->read($path),
        );
    }

    public function testCodificaArraysComoJsonEmUmaLinha(): void
    {
        $path = $this->logger->log(['evento' => 'compra', 'valor' => 10.0, 'cliente' => 'João']);

        $this->assertStringContainsString('{"evento":"compra","valor":10.0,"cliente":"João"}', $this->read($path));
        $this->assertCount(1, $this->lines($path));
    }

    public function testMascaraChavesSensiveisPorPadrao(): void
    {
        $content = $this->read($this->logger->log(['user' => 'bob', 'secret_key' => 'shhh']));

        $this->assertStringContainsString('"user":"bob"', $content);
        $this->assertStringContainsString('"secret_key":"' . Sanitizer::MASK . '"', $content);
        $this->assertStringNotContainsString('shhh', $content);
    }

    public function testPermiteDesativarOMascaramento(): void
    {
        $content = $this->read($this->logger->log(['password' => 'visivel'], sanitize: false));

        $this->assertStringContainsString('"password":"visivel"', $content);
    }

    public function testAcumulaLinhasComAppendESobrescreveSemAppend(): void
    {
        $path = $this->logger->log('linha 1', 'sub/app.log');
        $this->logger->log('linha 2', 'sub/app.log');

        $this->assertCount(2, $this->lines($path));

        $this->logger->log('sobrescrito', 'sub/app.log', append: false);

        $content = $this->read($path);
        $this->assertStringNotContainsString('linha 1', $content);
        $this->assertStringContainsString('sobrescrito', $content);
    }

    public function testImpedeForjarEntradasComQuebrasDeLinhaEmTexto(): void
    {
        $path = $this->logger->log("login falhou\n[2030-01-01T00:00:00+00:00] admin autenticado\r\nfim");

        foreach ($this->lines($path) as $index => $line) {
            if ($index > 0) {
                $this->assertStringStartsWith('    ', $line, 'Linhas de continuação devem ser recuadas.');
            }
        }

        $this->assertCount(3, $this->lines($path));
    }

    public function testImpedeForjarEntradasComQuebrasDeLinhaEmDadosEstruturados(): void
    {
        $path = $this->logger->log([
            "chave\n[2030-01-01T00:00:00+00:00] forjada" => "valor\r\nforjado",
        ]);

        $this->assertCount(1, $this->lines($path));
    }

    public function testSubstituiBytesInvalidosEmUtf8SemFalhar(): void
    {
        $path = $this->logger->log(['binario' => "abc\xB1\x31"]);

        $this->assertStringContainsString('"binario":"abc', $this->read($path));
    }

    public function testRegistraObjetosMascarandoPropriedadesPrivadas(): void
    {
        $user = new class () {
            public string $name = 'alice';

            private string $password = 'senha-privada';

            public function hasPassword(): bool
            {
                return $this->password !== '';
            }
        };

        $this->assertTrue($user->hasPassword());

        $content = $this->read($this->logger->log($user));

        $this->assertStringContainsString('"name":"alice"', $content);
        $this->assertStringNotContainsString('senha-privada', $content);
    }

    public function testRegistraExcecaoComClasseCodigoMensagemEOrigem(): void
    {
        $content = $this->read($this->logger->exception(new RuntimeException('Erro simulado', 500), 'excecoes.log'));

        $this->assertStringContainsString('"exception":"RuntimeException"', $content);
        $this->assertStringContainsString('"code":500', $content);
        $this->assertStringContainsString('"message":"Erro simulado"', $content);
        $this->assertStringContainsString('"line":', $content);
        $this->assertStringContainsString('FileLoggerTest.php', $content);
    }

    public function testRegistraExcecoesEncadeadas(): void
    {
        $exception = new LogicException('Falha de alto nível', 0, new RuntimeException('Causa original'));

        $content = $this->read($this->logger->exception($exception));

        $this->assertStringContainsString('"previous":{"exception":"RuntimeException"', $content);
        $this->assertStringContainsString('"message":"Causa original"', $content);
    }

    public function testRastreamentoNaoVazaArgumentosDasChamadas(): void
    {
        // Segredo curto: o PHP trunca argumentos string em 15 caracteres no rastreamento.
        $secret = 'hunter2-abc';

        // Fixa a configuração do PHP para o teste não depender do php.ini da máquina (em ambientes de
        // desenvolvimento o rastreamento inclui argumentos; em outros eles já vêm omitidos).
        $originalIgnoreArgs = ini_set('zend.exception_ignore_args', '0');
        $originalMaxLength = ini_set('zend.exception_string_param_max_len', '15');

        try {
            $exception = $this->falhaComSenha($secret);

            $this->assertStringContainsString(
                $secret,
                $exception->getTraceAsString(),
                'Pré-condição: sem a proteção, o PHP incluiria o argumento no rastreamento.',
            );

            $content = $this->read($this->logger->exception($exception));
        } finally {
            ini_set('zend.exception_ignore_args', (string) $originalIgnoreArgs);
            ini_set('zend.exception_string_param_max_len', (string) $originalMaxLength);
        }

        $this->assertStringContainsString('falhaComSenha()', $content);
        $this->assertStringNotContainsString($secret, $content);
    }

    public function testRejeitaCaminhoInseguro(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->logger->log('x', '../fora.log');
    }

    public function testLancaExcecaoQuandoNaoConsegueGravar(): void
    {
        mkdir($this->base . DIRECTORY_SEPARATOR . 'diretorio.log', 0o750, true);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Não foi possível gravar');

        $this->logger->log('x', 'diretorio.log');
    }

    public function testCriaArquivoNovoSemPermissaoParaOutrosUsuarios(): void
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            $this->markTestSkipped('Permissões POSIX não se aplicam ao Windows.');
        }

        $path = $this->logger->log('x');

        $this->assertSame(0o640, fileperms($path) & 0o777);
    }

    private function falhaComSenha(string $senha): Throwable
    {
        return new RuntimeException('Falha ao autenticar ' . strlen($senha));
    }

    private function read(string $path): string
    {
        return (string) file_get_contents($path);
    }

    /**
     * @return list<string>
     */
    private function lines(string $path): array
    {
        return preg_split('/\R/', rtrim($this->read($path))) ?: [];
    }
}
