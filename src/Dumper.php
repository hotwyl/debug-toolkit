<?php

declare(strict_types=1);

namespace Hotwyl\DebugToolkit;

/**
 * Formata valores para exibição em texto (CLI) ou HTML (navegador).
 *
 * Em HTML todo conteúdo é escapado com `htmlspecialchars`, evitando XSS ao exibir dados externos.
 */
final readonly class Dumper
{
    private const string HTML_BOX_STYLE = 'margin:8px 0;border:1px solid #334155;border-radius:6px;overflow:hidden;'
        . 'font:13px/1.5 ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;text-align:left;';

    private const string HTML_CALLER_STYLE = 'padding:4px 10px;background:#1e293b;color:#94a3b8;word-break:break-all;';

    private const string HTML_CONTENT_STYLE = 'margin:0;padding:10px;background:#0f172a;color:#e2e8f0;'
        . 'overflow:auto;white-space:pre-wrap;word-break:break-word;';

    /**
     * @param bool        $includeVarDump Acrescenta a saída de `var_dump()` (mostra tipos e tamanhos).
     * @param string|null $caller         Local da chamada (`arquivo:linha`), exibido antes do conteúdo.
     * @param bool|null   $asHtml         `null` detecta pelo SAPI: CLI usa texto e os demais usam HTML.
     */
    public function format(
        mixed $value,
        bool $includeVarDump = false,
        ?string $caller = null,
        ?bool $asHtml = null,
    ): string {
        // print_r() e var_dump() sempre terminam linhas com "\n", em qualquer sistema. Usar PHP_EOL aqui
        // misturaria "\r\n" e "\n" no Windows.
        $body = rtrim(print_r($value, true));

        if ($includeVarDump) {
            $body .= "\n\n" . rtrim($this->varDump($value));
        }

        $body .= "\n";

        return ($asHtml ?? self::isWebSapi())
            ? $this->toHtml($body, $caller)
            : $this->toText($body, $caller);
    }

    public static function isWebSapi(): bool
    {
        return PHP_SAPI !== 'cli' && PHP_SAPI !== 'phpdbg';
    }

    private function toText(string $body, ?string $caller): string
    {
        return ($caller === null ? '' : '[debug] ' . $caller . "\n") . $body;
    }

    private function toHtml(string $body, ?string $caller): string
    {
        $html = '<div style="' . self::HTML_BOX_STYLE . '">';

        if ($caller !== null) {
            $html .= '<div style="' . self::HTML_CALLER_STYLE . '">' . $this->escape($caller) . '</div>';
        }

        return $html . '<pre style="' . self::HTML_CONTENT_STYLE . '">' . $this->escape($body) . "</pre></div>\n";
    }

    private function varDump(mixed $value): string
    {
        // Com `html_errors` ativo, o Xdebug gera o var_dump já em HTML e o escape o exibiria como texto.
        $previous = ini_set('html_errors', '0');

        try {
            ob_start();
            var_dump($value);

            return (string) ob_get_clean();
        } finally {
            if ($previous !== false) {
                ini_set('html_errors', $previous);
            }
        }
    }

    private function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
