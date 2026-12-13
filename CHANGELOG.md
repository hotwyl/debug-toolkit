# Changelog

Todas as mudanças relevantes deste projeto são documentadas aqui.

O formato segue o [Keep a Changelog](https://keepachangelog.com/pt-BR/1.1.0/) e o projeto adota o [Versionamento Semântico](https://semver.org/lang/pt-BR/).

## [Não lançado]

## [1.0.5] - 2026-12-13

Primeira versão pública. As mudanças abaixo são relativas ao protótipo inicial, que nunca foi publicado no Packagist.

### Adicionado

- `debug_measure()` / `Debug::measure()`: exibe o tempo e a memória consumidos por um bloco de código.
- `Debug::addSensitiveKeys()`: estende a lista padrão de chaves sensíveis sem substituí-la.
- Parâmetro `asHtml` nas funções `debug()` e `debug_dump()` (antes só existia nos métodos da classe).
- Exceções encadeadas (`previous`) e rastreamento sem argumentos em `debug_exception()`.
- Mascaramento de objetos (propriedades públicas, protegidas e privadas) e detecção de referência circular.
- Mascaramento de parâmetros sensíveis em `REQUEST_URI`, `QUERY_STRING` e `Referer`.
- Chaves sensíveis em português (`senha`, `segredo`, `cartao`, `cvc`) e para autenticação HTTP (`php_auth`, `jwt`, `csrf`, `xsrf`, `app_key`, `access_key`, `encryption_key`, `session`, `sessid`).
- Classes independentes e reutilizáveis: `Sanitizer`, `FileLogger`, `LogPathResolver`, `Dumper` e `Inspector`.
- Suíte de testes PHPUnit, análise estática (PHPStan, nível máximo), PHP-CS-Fixer e CI no GitHub Actions (PHP 8.3 a 8.5, Linux e Windows).
- Arquivos de projeto: `.gitattributes` (pacote de distribuição enxuto), `.editorconfig`, `CHANGELOG.md`.

### Alterado

- **Namespace** de `hotwyl\DebugToolkit` para `Hotwyl\DebugToolkit` (StudlyCaps, conforme PSR-1).
- **PHP mínimo** de 8.1 para **8.3** (8.1 e 8.2 estão encerrados ou perto do fim do suporte de segurança).
- **Funções renomeadas** para o prefixo `debug_`: `getDebugInfo()` agora é `debug_info()` e `request_info()` agora é `debug_request()`.
- `debug()` encerra a execução com **status 1** (antes 0), como `dd()` do Laravel e do Symfony, para que CI e cron percebam a interrupção.
- **Modo produção** passa a manter `log_errors=1` e `error_reporting` em `E_ALL & ~E_DEPRECATED`. Antes, `error_reporting(0)` silenciava até erros fatais, deixando a aplicação sem rastro.
- **Pasta de logs padrão** deixa de ser `vendor/hotwyl/debug-toolkit/logs` e passa a ser `debug-toolkit` no diretório temporário do sistema.
- **Formato do log:** data em ISO 8601 com fuso horário e conteúdo estruturado em JSON de uma linha (antes `print_r` em várias linhas).
- **Nome do arquivo de log:** somente caminhos relativos, com lista de caracteres permitidos (antes aceitava caminhos absolutos dentro da pasta de logs).
- Textos exibidos ao usuário traduzidos para pt-BR (`[REDACTED]` agora é `[MASCARADO]`).
- Saída HTML com caixa estilizada e local da chamada exibido **antes** do conteúdo.
- Código reorganizado em classes de responsabilidade única, com `final`, `readonly`, constantes tipadas e `#[\SensitiveParameter]`.

### Corrigido

Todos os itens abaixo foram reproduzidos no código original e agora têm teste automatizado.

- A constante `DEBUG` com valor textual `"false"` ligava o modo debug (qualquer string não vazia vira `true` em `(bool)`).
- `html_errors=1` fazia o PHP imprimir `<br />` e `<b>Warning</b>` no terminal ao rodar em CLI.
- Chaves como `X-Api-Key` (kebab-case) e `privateKey` (camelCase) não eram mascaradas.
- `PHP_AUTH_PW` (senha da autenticação HTTP básica) aparecia em `request()`.
- Tokens na query string apareciam em `REQUEST_URI`, `QUERY_STRING` e `Referer`.
- Propriedades privadas de objetos (ex.: `$password`) eram gravadas em texto claro nos logs.
- Strings com quebras de linha permitiam forjar entradas de log: uma chamada gerava duas linhas (CWE-117).
- O rastreamento de exceções podia incluir argumentos de funções, como senhas.
- Subdiretórios de log eram criados antes de validar se um link (symlink ou junction do Windows) os levava para fora da pasta permitida.
- `Debug::sanitize()` expunha o parâmetro interno `$depth` na API pública.

### Removido

- Pasta `logs/` e `.gitkeep` dentro do pacote (ficavam dentro de `vendor/` nos projetos que o instalavam).
- Script de testes manual `tests/DebugTest.php` com funções `assertTrue()`/`assertSame()` globais, substituído por PHPUnit.
- Entradas obsoletas do `.gitignore` (`/logs/*.log`, `.phpunit.result.cache`).

[Não lançado]: https://github.com/hotwyl/debug-toolkit/compare/v1.0.5...HEAD
[1.0.5]: https://github.com/hotwyl/debug-toolkit/releases/tag/v1.0.5
