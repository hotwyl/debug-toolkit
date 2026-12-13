<?php

declare(strict_types=1);

namespace Hotwyl\DebugToolkit\Tests;

use Hotwyl\DebugToolkit\Dumper;
use PHPUnit\Framework\TestCase;
use stdClass;

final class DumperTest extends TestCase
{
    private Dumper $dumper;

    protected function setUp(): void
    {
        $this->dumper = new Dumper();
    }

    public function testFormataTextoComPrintR(): void
    {
        $output = $this->dumper->format(['status' => 'ok'], asHtml: false);

        $this->assertStringContainsString('[status] => ok', $output);
        $this->assertStringNotContainsString('<pre', $output);
        $this->assertStringNotContainsString('string(2)', $output);
    }

    public function testIncluiVarDumpQuandoSolicitado(): void
    {
        $output = $this->dumper->format(['status' => 'ok'], includeVarDump: true, asHtml: false);

        $this->assertStringContainsString('[status] => ok', $output);
        $this->assertStringContainsString('string(2) "ok"', $output);
    }

    public function testUsaUmaUnicaQuebraDeLinhaEUmaLinhaEmBrancoEntreAsSecoes(): void
    {
        $output = $this->dumper->format(['id' => 1], includeVarDump: true, caller: 'a.php:1', asHtml: false);

        $this->assertSame(
            "[debug] a.php:1\nArray\n(\n    [id] => 1\n)\n\narray(1) {\n  [\"id\"]=>\n  int(1)\n}\n",
            $output,
        );
        $this->assertStringNotContainsString("\r", $output, 'A saída não deve misturar \r\n com \n.');
    }

    public function testExibeOLocalDaChamadaAntesDoConteudo(): void
    {
        $output = $this->dumper->format('valor', caller: '/app/arquivo.php:10', asHtml: false);

        $this->assertStringStartsWith('[debug] /app/arquivo.php:10', $output);
        $this->assertLessThan(strpos($output, 'valor'), strpos($output, '/app/arquivo.php:10'));
    }

    public function testEscapaConteudoEmHtmlParaEvitarXss(): void
    {
        $output = $this->dumper->format(
            ['payload' => '<script>alert("xss")</script>'],
            includeVarDump: true,
            caller: '<img src=x onerror=alert(1)>.php:1',
            asHtml: true,
        );

        $this->assertStringNotContainsString('<script>', $output);
        $this->assertStringNotContainsString('<img', $output);
        $this->assertStringContainsString('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;', $output);
        $this->assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;.php:1', $output);
    }

    public function testMontaCaixaHtmlComPreECaixaDoLocal(): void
    {
        $output = $this->dumper->format('x', caller: 'a.php:1', asHtml: true);

        $this->assertStringStartsWith('<div style="', $output);
        $this->assertStringContainsString('<pre style="', $output);
        $this->assertStringContainsString('a.php:1</div>', $output);
    }

    public function testDetectaOFormatoPeloSapi(): void
    {
        $this->assertFalse(Dumper::isWebSapi(), 'Os testes rodam em CLI.');
        $this->assertStringNotContainsString('<pre', $this->dumper->format('x'));
    }

    public function testNaoAlteraAConfiguracaoHtmlErrorsDoPhp(): void
    {
        $before = ini_get('html_errors');

        $this->dumper->format('x', includeVarDump: true, asHtml: false);

        $this->assertSame($before, ini_get('html_errors'));
    }

    public function testFormataObjetosESemRecursaoInfinita(): void
    {
        $object = new stdClass();
        $object->self = $object;

        $output = $this->dumper->format($object, includeVarDump: true, asHtml: false);

        $this->assertStringContainsString('*RECURSION*', $output);
    }
}
