<?php

declare(strict_types=1);

namespace Hotwyl\DebugToolkit\Tests;

/**
 * Cria e remove um diretório temporário exclusivo para cada teste.
 */
trait TemporaryDirectory
{
    private string $temporaryDirectory = '';

    protected function createTemporaryDirectory(): string
    {
        $this->temporaryDirectory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'debug-toolkit-test-' . bin2hex(random_bytes(6));

        return $this->temporaryDirectory;
    }

    protected function removeTemporaryDirectory(): void
    {
        if ($this->temporaryDirectory !== '') {
            $this->removeRecursively($this->temporaryDirectory);
        }
    }

    /**
     * Cria um link para um diretório: link simbólico ou, no Windows sem privilégio, um junction.
     *
     * @return bool `false` quando o ambiente não permite criar nenhum dos dois.
     */
    protected function createDirectoryLink(string $link, string $target): bool
    {
        if (@symlink($target, $link)) {
            return true;
        }

        if (DIRECTORY_SEPARATOR !== '\\') {
            return false;
        }

        exec(sprintf('cmd /c mklink /J %s %s 2>&1', escapeshellarg($link), escapeshellarg($target)), $output, $status);

        return $status === 0;
    }

    private function removeRecursively(string $path): void
    {
        if (is_link($path)) {
            // Remove somente o atalho, nunca o conteúdo do destino.
            @unlink($path) || @rmdir($path);

            return;
        }

        if (is_file($path)) {
            @unlink($path);

            return;
        }

        if (!is_dir($path)) {
            return;
        }

        // is_link() é falso para junctions do Windows: remove só o junction, sem descer no destino.
        if ($this->isJunction($path)) {
            @rmdir($path);

            return;
        }

        foreach (scandir($path) ?: [] as $item) {
            if ($item !== '.' && $item !== '..') {
                $this->removeRecursively($path . DIRECTORY_SEPARATOR . $item);
            }
        }

        @rmdir($path);
    }

    private function isJunction(string $path): bool
    {
        $parent = realpath(dirname($path));
        $real = realpath($path);

        return $parent === false
            || $real === false
            || strcasecmp($real, $parent . DIRECTORY_SEPARATOR . basename($path)) !== 0;
    }
}
