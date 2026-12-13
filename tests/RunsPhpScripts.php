<?php

declare(strict_types=1);

namespace Hotwyl\DebugToolkit\Tests;

/**
 * Executa scripts de `tests/Fixtures` em um processo PHP separado.
 */
trait RunsPhpScripts
{
    /**
     * @return array{output: string, status: int}
     */
    private function runFixture(string $script, string ...$arguments): array
    {
        $process = proc_open(
            [PHP_BINARY, '-d', 'display_errors=1', __DIR__ . '/Fixtures/' . $script, ...array_values($arguments)],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );

        $this->assertIsResource($process, 'Não foi possível iniciar o processo PHP.');

        $output = (string) stream_get_contents($pipes[1]) . (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return ['output' => $output, 'status' => proc_close($process)];
    }
}
