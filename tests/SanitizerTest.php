<?php

declare(strict_types=1);

namespace Hotwyl\DebugToolkit\Tests;

use Hotwyl\DebugToolkit\Sanitizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;

final class SanitizerTest extends TestCase
{
    private Sanitizer $sanitizer;

    protected function setUp(): void
    {
        $this->sanitizer = new Sanitizer();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function sensitiveKeys(): iterable
    {
        yield 'snake_case' => ['api_key'];
        yield 'MAIÚSCULAS' => ['DB_PASSWORD'];
        yield 'kebab-case' => ['X-Api-Key'];
        yield 'camelCase' => ['accessToken'];
        yield 'PascalCase' => ['PrivateKey'];
        yield 'cabeçalho Authorization' => ['Authorization'];
        yield 'senha em português' => ['nova_senha'];
        yield 'cookie de sessão' => ['laravel_session'];
        yield 'autenticação HTTP básica' => ['PHP_AUTH_PW'];
        yield 'token CSRF' => ['_csrf'];
        yield 'documento pessoal' => ['cpf'];
    }

    #[DataProvider('sensitiveKeys')]
    public function testIdentificaChavesSensiveis(string $key): void
    {
        $this->assertTrue($this->sanitizer->isSensitive($key), "A chave '{$key}' deveria ser sensível.");
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function publicKeys(): iterable
    {
        yield 'nome de usuário' => ['username'];
        yield 'nome de classe sem separador' => ['className'];
        yield 'chave primária' => ['primary_key'];
        yield 'tema' => ['theme'];
    }

    #[DataProvider('publicKeys')]
    public function testNaoMascaraChavesComuns(string $key): void
    {
        $this->assertFalse($this->sanitizer->isSensitive($key), "A chave '{$key}' não deveria ser sensível.");
    }

    public function testMascaraRecursivamenteSemAlterarOsDemaisValores(): void
    {
        $result = $this->sanitizer->sanitize([
            'user' => 'alice',
            'password' => 'minha-senha',
            'nested' => ['token' => 'abc', 'visible' => 1, 'deeper' => ['Api-Key' => 'xyz']],
        ]);

        $this->assertSame([
            'user' => 'alice',
            'password' => Sanitizer::MASK,
            'nested' => [
                'token' => Sanitizer::MASK,
                'visible' => 1,
                'deeper' => ['Api-Key' => Sanitizer::MASK],
            ],
        ], $result);
    }

    public function testMascaraArrayInteiroQuandoAChaveESensivel(): void
    {
        $this->assertSame(
            ['cookie' => Sanitizer::MASK],
            $this->sanitizer->sanitize(['cookie' => ['a' => 1, 'b' => 2]]),
        );
    }

    public function testRetornaValoresEscalaresSemAlteracao(): void
    {
        $this->assertSame('texto', $this->sanitizer->sanitize('texto'));
        $this->assertSame(42, $this->sanitizer->sanitize(42));
        $this->assertNull($this->sanitizer->sanitize(null));
    }

    public function testConverteObjetosEMascaraPropriedadesPrivadas(): void
    {
        $user = new class () {
            public string $name = 'alice';

            protected string $apiKey = 'chave-protegida';

            private string $password = 'senha-privada';

            public function hasPassword(): bool
            {
                return $this->password !== '';
            }
        };

        $this->assertTrue($user->hasPassword());

        $result = $this->sanitizer->sanitize(['user' => $user]);

        $this->assertIsArray($result);
        $this->assertIsArray($result['user']);
        $this->assertSame($user::class, $result['user']['__class']);
        $this->assertSame('alice', $result['user']['name']);
        $this->assertSame(Sanitizer::MASK, $result['user']['apiKey']);
        $this->assertSame(Sanitizer::MASK, $result['user']['password']);
        $this->assertStringNotContainsString('senha-privada', serialize($result));
    }

    public function testDetectaReferenciaCircularEntreObjetos(): void
    {
        $a = new stdClass();
        $b = new stdClass();
        $a->other = $b;
        $b->other = $a;

        $result = $this->sanitizer->sanitize($a);

        $this->assertIsArray($result);
        $this->assertIsArray($result['other']);
        $this->assertSame(Sanitizer::RECURSION, $result['other']['other']);
    }

    public function testPermiteOMesmoObjetoEmRamosDiferentes(): void
    {
        $shared = new stdClass();
        $shared->id = 1;

        $result = $this->sanitizer->sanitize(['a' => $shared, 'b' => $shared]);

        $this->assertIsArray($result);
        $this->assertIsArray($result['a']);
        $this->assertIsArray($result['b']);
        $this->assertSame(1, $result['a']['id']);
        $this->assertSame(1, $result['b']['id']);
    }

    public function testLimitaAProfundidade(): void
    {
        $data = ['fim' => true];

        for ($i = 0; $i < 30; ++$i) {
            $data = ['nivel' => $data];
        }

        $json = (string) json_encode($this->sanitizer->sanitize($data), JSON_UNESCAPED_UNICODE);

        $this->assertStringContainsString(Sanitizer::DEPTH_EXCEEDED, $json);
        $this->assertStringNotContainsString('fim', $json);
    }

    public function testSubstituiRecursosPorDescricao(): void
    {
        $handle = fopen('php://memory', 'r');
        $this->assertIsResource($handle);

        $result = $this->sanitizer->sanitize(['stream' => $handle]);
        fclose($handle);

        $this->assertSame(['stream' => '[recurso: stream]'], $result);
    }

    public function testAceitaListaPersonalizadaNormalizandoOsNomes(): void
    {
        $sanitizer = new Sanitizer(['  Chave-Interna ', '']);

        $this->assertTrue($sanitizer->isSensitive('chaveInterna'));
        $this->assertFalse($sanitizer->isSensitive('password'));
    }

    public function testMascaraParametrosSensiveisDaQueryString(): void
    {
        $this->assertSame(
            '/reset?id=7&token=' . Sanitizer::MASK . '&user%5Bpassword%5D=' . Sanitizer::MASK,
            $this->sanitizer->maskUrl('/reset?id=7&token=abc123&user%5Bpassword%5D=xyz'),
        );
        $this->assertSame('/sem-query', $this->sanitizer->maskUrl('/sem-query'));
        $this->assertSame('', $this->sanitizer->maskQueryString(''));
    }
}
