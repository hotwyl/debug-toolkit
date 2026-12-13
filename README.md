# hotwyl/debug-toolkit

[![CI](https://github.com/hotwyl/debug-toolkit/actions/workflows/ci.yml/badge.svg)](https://github.com/hotwyl/debug-toolkit/actions/workflows/ci.yml)
![PHP](https://img.shields.io/badge/php-%5E8.3-777bb4)
![Licença](https://img.shields.io/badge/licen%C3%A7a-MIT-green)

Componente PHP leve, **sem dependências externas**, para **depuração em tela**, **logs seguros**, **diagnóstico do ambiente**, **inspeção de requisições** e **medição de desempenho**. Foi pensado para ser usado em desenvolvimento e em produção sem risco de expor dados.

## Sumário

- [Recursos](#recursos)
- [Requisitos](#requisitos)
- [Instalação](#instalação)
- [Início rápido (passo a passo)](#início-rápido-passo-a-passo)
- [Guia de uso](#guia-de-uso)
  - [Modos desenvolvimento e produção](#1-modos-desenvolvimento-e-produção)
  - [Exibir dados na tela](#2-exibir-dados-na-tela)
  - [Gravar logs](#3-gravar-logs)
  - [Registrar exceções](#4-registrar-exceções)
  - [Diagnóstico do ambiente e da requisição](#5-diagnóstico-do-ambiente-e-da-requisição)
  - [Medir tempo e memória](#6-medir-tempo-e-memória)
  - [Mascaramento de dados sensíveis](#7-mascaramento-de-dados-sensíveis)
- [Referência da API](#referência-da-api)
- [Segurança](#segurança)
- [Uso avançado (sem a fachada estática)](#uso-avançado-sem-a-fachada-estática)
- [Solução de problemas](#solução-de-problemas)
- [Desenvolvimento](#desenvolvimento)
- [Publicar no Packagist](#publicar-no-packagist)
- [Licença](#licença)

## Recursos

- **Seguro por padrão:** o modo debug começa **desativado**. Enquanto não for ativado, `debug()`, `debug_dump()`, `debug_info()`, `debug_request()` e `debug_measure()` não exibem nada.
- **Configuração de erros em uma chamada:** `debug_init()` ajusta `display_errors`, `log_errors`, `error_reporting` e outras diretivas para desenvolvimento ou produção. Em produção os erros saem da tela, mas **continuam sendo registrados**.
- **Saída protegida contra XSS:** no navegador todo conteúdo é escapado com `htmlspecialchars`. No terminal a saída é texto puro.
- **Local da chamada:** `debug()` informa o `arquivo:linha` de quem chamou, e não o arquivo interno da biblioteca.
- **Logs seguros:** bloqueio de *path traversal*, de caminhos absolutos e de links simbólicos; gravação com `LOCK_EX`; uma entrada por linha (sem forjar entradas com quebras de linha); arquivos novos criados com permissão `0640`.
- **Mascaramento automático** de senhas, tokens, cookies, chaves de API e documentos pessoais, inclusive em objetos, `$_SERVER`, cabeçalhos e URLs (`?token=...`). Reconhece nomes em português, como `senha` e `cpf`.
- **Exceções completas:** classe, código, mensagem, origem, rastreamento **sem argumentos** (para não vazar senhas) e exceções encadeadas.
- **Medição de desempenho:** `debug_measure()` mostra tempo e memória de qualquer bloco de código.

## Requisitos

- PHP **8.3** ou superior.
- Nenhuma extensão além das que já vêm com o PHP.
- [Composer](https://getcomposer.org/) 2.

## Instalação

```bash
composer require hotwyl/debug-toolkit
```

O Composer carrega automaticamente a classe `Hotwyl\DebugToolkit\Debug` e as funções globais (`debug()`, `debug_log()` etc.).

Se você quer usar o pacote **apenas em desenvolvimento** (recomendado para projetos em que os logs não são necessários em produção):

```bash
composer require --dev hotwyl/debug-toolkit
```

> Ao usar `--dev`, não chame as funções do pacote em código que roda em produção, pois elas não existirão lá.

## Início rápido (passo a passo)

### Passo 1: instale o pacote

```bash
composer require hotwyl/debug-toolkit
```

### Passo 2: inicialize no começo da aplicação

No arquivo de entrada do projeto (por exemplo `public/index.php`), logo depois de carregar o autoload:

```php
<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Hotwyl\DebugToolkit\Debug;

Debug::init(
    debug: true,                           // use false em produção
    logPath: __DIR__ . '/../storage/logs', // pasta dos logs, fora da pasta pública
);
```

> **Importante:** `debug: true` só deve existir em desenvolvimento. Veja como controlar isso pelo ambiente no [passo 6](#passo-6-prepare-o-ambiente-de-produção).

### Passo 3: veja o conteúdo de uma variável

```php
$pedido = ['id' => 123, 'cliente' => 'João', 'itens' => [1, 2, 3]];

debug_dump($pedido);   // mostra e continua a execução
debug($pedido);        // mostra, informa arquivo:linha e ENCERRA a execução (status 1)
```

Saída no terminal (no navegador a mesma informação aparece em uma caixa HTML escapada):

```text
[debug] /var/www/app/index.php:12
Array
(
    [id] => 123
    [cliente] => João
    [itens] => Array
        (
            [0] => 1
            [1] => 2
            [2] => 3
        )

)

array(3) {
  ["id"]=>
  int(123)
  ...
```

### Passo 4: grave um log

```php
$arquivo = debug_log(['evento' => 'login', 'usuario' => 'ana', 'senha' => '123456']);
```

O arquivo `debug-AAAA-MM-DD.log` é criado dentro da pasta de logs, e a senha é mascarada automaticamente:

```text
[2026-12-13T20:53:03+00:00] {"evento":"login","usuario":"ana","senha":"[MASCARADO]"}
```

### Passo 5: registre uma exceção

```php
try {
    $gateway->cobrar($pedido);
} catch (Throwable $e) {
    debug_exception($e, 'pagamentos/erros.log');
    // trate o erro normalmente...
}
```

### Passo 6: prepare o ambiente de produção

Em produção o modo debug precisa estar **desligado**. A forma mais simples é decidir pelo ambiente:

```php
// Lê a constante global DEBUG; sem ela, o modo debug fica desligado.
define('DEBUG', getenv('APP_DEBUG') === 'true');

debug_init(logPath: __DIR__ . '/../storage/logs');
```

Com `DEBUG` ausente ou diferente de verdadeiro (`true`, `1`, `on`, `yes`), o pacote:

- **oculta** os erros da tela (`display_errors=0`);
- **continua registrando** os erros no log do PHP (`log_errors=1`);
- **não exibe nada** nas funções de depuração;
- **continua gravando** os logs de `debug_log()` e `debug_exception()`.

### Passo 7: confira

```php
var_dump(Hotwyl\DebugToolkit\Debug::isEnabled()); // true em desenvolvimento, false em produção
```

## Guia de uso

### 1. Modos desenvolvimento e produção

`Debug::init()` (ou `debug_init()`) configura o PHP de uma só vez.

| Diretiva                 | Desenvolvimento (`true`)                       | Produção (`false`)           |
|--------------------------|------------------------------------------------|------------------------------|
| `display_errors`         | `1`                                            | `0`                          |
| `display_startup_errors` | `1`                                            | `0`                          |
| `log_errors`             | `1`                                            | `1`                          |
| `html_errors`            | `1` no navegador, `0` no terminal              | `0`                          |
| `error_reporting`        | `E_ALL`                                        | `E_ALL & ~E_DEPRECATED`      |
| `max_execution_time`     | `0` somente com `unlimitedExecutionTime: true` | não é alterado               |

Parâmetros:

```php
Debug::init(
    debug: null,                  // true, false ou null (lê a constante DEBUG)
    logPath: '/caminho/dos/logs', // opcional
    unlimitedExecutionTime: false // true remove o limite de tempo (só em modo debug)
);
```

A constante `DEBUG` é interpretada com segurança: `"false"`, `"0"`, `"off"`, texto vazio ou qualquer valor não reconhecido **mantêm o modo debug desligado**.

### 2. Exibir dados na tela

```php
debug_dump($valor);                            // print_r, sem encerrar
debug_dump($valor, includeVarDump: true);      // print_r + var_dump (mostra tipos)
debug($valor);                                 // print_r + var_dump + arquivo:linha, encerra
debug($valor, exit: false);                    // não encerra
debug($valor, asHtml: true);                   // força HTML (null detecta: CLI = texto)
```

Esses comandos exibem os dados **como estão** (sem mascaramento), pois a saída é para você. Para exibir dados mascarados, use `Debug::sanitize()`:

```php
debug_dump(Debug::sanitize($_POST));
```

### 3. Gravar logs

```php
debug_log('Pedido criado');                                  // logs/debug-AAAA-MM-DD.log
debug_log(['pedido' => 42, 'total' => 99.9], 'vendas.log');  // arquivo específico
debug_log($objeto, 'filas/emails.log');                      // subpastas são criadas
debug_log('Estado atual', 'snapshot.log', append: false);    // substitui o conteúdo
debug_log($dados, sanitize: false);                          // sem mascaramento
```

Regras do nome do arquivo (sempre **relativo** à pasta de logs):

- Cada parte do caminho deve começar com letra, número ou `_` e conter apenas letras, números, `_`, `-` e `.`.
- São recusados: `..`, caminhos absolutos (`/etc/x`, `C:\x`), arquivos ocultos (`.htaccess`), o caractere `:` e bytes nulos. Nesses casos é lançada uma `InvalidArgumentException`.

Formato de cada entrada (uma por linha):

```text
[2026-12-13T20:53:03-03:00] {"evento":"login","usuario":"ana"}
```

- **Texto** é gravado como está. Se tiver várias linhas, as seguintes são recuadas em 4 espaços.
- **Arrays e objetos** são gravados em JSON de uma linha, que escapa quebras de linha e facilita `grep` e ferramentas de monitoramento.

Se você não definir `logPath`, os logs vão para a pasta `debug-toolkit` dentro do diretório temporário do sistema. **Em produção defina um `logPath` permanente.**

### 4. Registrar exceções

```php
debug_exception($e);                  // debug-AAAA-MM-DD.log
debug_exception($e, 'erros.log');
```

Entrada gerada (resumida):

```json
{"exception":"RuntimeException","code":500,"message":"falha de alto nível","file":"/app/Servico.php","line":27,
 "trace":["#0 /app/index.php(10): Servico->executar()","#1 {main}"],
 "previous":{"exception":"InvalidArgumentException","code":0,"message":"causa","file":"/app/Servico.php","line":25,"trace":["#0 {main}"]}}
```

O rastreamento é montado **sem os argumentos das chamadas**, então senhas passadas a funções não vão para o log.

### 5. Diagnóstico do ambiente e da requisição

Funcionam **somente no modo debug** (fora dele retornam `[]`).

```php
$ambiente = debug_info();
// memory_usage, memory_peak_usage, execution_time, included_files,
// loaded_extensions, php_version, php_ini, error_reporting

$requisicao = debug_request();
// method, uri, server, get, post, files, cookies, session, headers

debug_dump(debug_request());
debug_request(sanitize: false);  // sem mascaramento (use só localmente)
```

Na requisição são mascarados valores de chaves sensíveis (`Authorization`, `Cookie`, `X-Api-Key`, `PHP_AUTH_PW`, `password`, `senha`...) **e** parâmetros sensíveis dentro de `REQUEST_URI`, `QUERY_STRING` e `Referer` (por exemplo `/redefinir?token=abc` vira `/redefinir?token=[MASCARADO]`).

### 6. Medir tempo e memória

```php
$resultado = debug_measure(fn () => $repositorio->buscarTodos(), 'consulta de pedidos');
```

No modo debug exibe, junto com `arquivo:linha`:

```text
[debug] /app/index.php:20
consulta de pedidos: 12,40 ms | memória: +1,25 MB | pico: 8,00 MB
```

O retorno do callback é devolvido, e exceções lançadas por ele são preservadas (a medição ainda é exibida). Fora do modo debug apenas executa o callback.

### 7. Mascaramento de dados sensíveis

Uma chave é considerada sensível quando **contém** algum dos trechos da lista. Antes de comparar, o nome é normalizado: `X-Api-Key`, `apiKey` e `API_KEY` equivalem a `api_key`.

Lista padrão: `password`, `passwd`, `pwd`, `senha`, `secret`, `segredo`, `token`, `jwt`, `csrf`, `xsrf`, `api_key`, `apikey`, `app_key`, `access_key`, `private_key`, `encryption_key`, `authorization`, `php_auth`, `cookie`, `session`, `sessid`, `credit_card`, `card_number`, `cartao`, `cvv`, `cvc`, `ssn`, `cpf`, `db_pass`, `database_url` e `dsn`.

```php
// Acrescenta à lista padrão (recomendado)
Debug::addSensitiveKeys(['chave_interna', 'matricula']);

// Substitui a lista inteira (cuidado: remove as proteções padrão)
Debug::setSensitiveKeys(['chave_interna']);

// Mascara manualmente
$seguro = Debug::sanitize($dados);
```

Objetos são convertidos em arrays (com a chave `__class`), incluindo propriedades privadas e protegidas, para que também sejam mascarados. Referências circulares viram `[RECURSÃO]` e estruturas muito profundas viram `[PROFUNDIDADE MÁXIMA]`.

## Referência da API

### Funções globais

| Função | Descrição |
|--------|-----------|
| `debug_init(?bool $debug = null, ?string $logPath = null, bool $unlimitedExecutionTime = false)` | Configura o PHP e ativa ou desativa o modo debug. |
| `debug(mixed $message, bool $includeVarDump = true, bool $exit = true, ?bool $asHtml = null)` | Exibe com `arquivo:linha` e encerra (status 1). |
| `debug_dump(mixed $message, bool $includeVarDump = false, ?bool $asHtml = null)` | Exibe sem encerrar. |
| `debug_log(mixed $message, ?string $logFile = null, bool $append = true, bool $sanitize = true): string` | Grava no log e retorna o caminho do arquivo. |
| `debug_exception(Throwable $exception, ?string $logFile = null): string` | Grava uma exceção no log. |
| `debug_info(bool $sanitize = true): array` | Diagnóstico do ambiente PHP. |
| `debug_request(bool $sanitize = true): array` | Dados da requisição HTTP atual. |
| `debug_measure(callable $callback, string $label = 'medição'): mixed` | Mede tempo e memória de um bloco. |

Todas as funções são protegidas por `function_exists()`: se o seu projeto já tiver uma função com o mesmo nome, ela é mantida e não ocorre erro fatal. Nesse caso use a classe `Debug`.

### Classe `Hotwyl\DebugToolkit\Debug`

| Método | Descrição |
|--------|-----------|
| `init(?bool $debug = null, ?string $logPath = null, bool $unlimitedExecutionTime = false)` | Configura o ambiente. |
| `isEnabled(): bool` | Informa se o modo debug está ativo. |
| `setLogPath(string $logPath)` / `getLogPath(): string` | Define e lê a pasta de logs. |
| `setSensitiveKeys(array $keys)` / `addSensitiveKeys(array $keys)` | Substitui ou estende a lista de chaves sensíveis. |
| `dump()`, `debug()` | Equivalem a `debug_dump()` e `debug()`. |
| `log()`, `exception()` | Equivalem a `debug_log()` e `debug_exception()`. |
| `info()`, `request()` | Equivalem a `debug_info()` e `debug_request()`. |
| `measure()` | Equivale a `debug_measure()`. |
| `sanitize(mixed $data): mixed` | Mascara dados sensíveis. |
| `reset()` | Volta ao estado padrão interno (útil em testes). Não desfaz `ini_set()`. |

## Segurança

O que o pacote faz por você:

- Começa **desligado** e só liga com uma decisão explícita.
- **Escapa** toda saída HTML.
- **Bloqueia** path traversal, caminhos absolutos, arquivos ocultos, caracteres reservados do Windows e links simbólicos nos logs.
- **Impede forjar entradas de log** com quebras de linha em textos ou chaves.
- **Mascara** dados sensíveis por nome de chave, inclusive em objetos, cabeçalhos e URLs.
- **Não vaza argumentos** de funções no rastreamento de exceções.
- Cria arquivos de log com permissão `0640` e pastas com `0750` (sistemas POSIX).

Limites e boas práticas:

- **Nunca** deixe o modo debug ligado em produção. Ele expõe caminhos, configuração do PHP e dados da requisição.
- O mascaramento analisa o **nome da chave**. Textos soltos (como a mensagem de uma exceção ou argumentos de linha de comando) **não** são inspecionados.
- `debug()` e `debug_dump()` mostram os dados **sem mascarar**, pois são para uso do desenvolvedor.
- Mantenha a pasta de logs **fora** do diretório público do servidor web e defina um `logPath` permanente.
- Encontrou uma vulnerabilidade? Abra um [issue](https://github.com/hotwyl/debug-toolkit/issues) sem detalhes de exploração ou fale diretamente com o mantenedor.

## Uso avançado (sem a fachada estática)

As classes da biblioteca são independentes e podem ser instanciadas diretamente, sem estado global (útil em injeção de dependência e em testes):

```php
use Hotwyl\DebugToolkit\FileLogger;
use Hotwyl\DebugToolkit\LogPathResolver;
use Hotwyl\DebugToolkit\Sanitizer;

$sanitizer = new Sanitizer([...Sanitizer::DEFAULT_KEYS, 'matricula']);
$logger = new FileLogger(new LogPathResolver(__DIR__ . '/storage/logs'), $sanitizer);

$logger->log(['usuario' => 'ana', 'senha' => '123'], 'auth.log');
$logger->exception($e, 'erros.log');
```

| Classe | Responsabilidade |
|--------|------------------|
| `Debug` | Fachada estática com a API simples. |
| `Sanitizer` | Mascara chaves sensíveis em arrays, objetos e URLs. |
| `FileLogger` | Formata e grava entradas de log e exceções. |
| `LogPathResolver` | Valida e resolve o caminho do arquivo de log. |
| `Dumper` | Formata valores em texto ou HTML escapado. |
| `Inspector` | Coleta informações do ambiente PHP e da requisição. |

## Solução de problemas

**Nada aparece na tela.**
O modo debug está desligado. Confira `Debug::isEnabled()` e se `Debug::init(true)` (ou a constante `DEBUG`) está sendo executado **antes** da chamada.

**`Call to undefined function debug()`.**
O autoload do Composer não foi carregado (`require 'vendor/autoload.php'`), ou o pacote foi instalado com `--dev` e o código roda em produção.

**O script termina logo depois de `debug()`.**
É o comportamento esperado: `debug()` encerra a execução com status 1. Use `debug_dump()` ou `debug($x, exit: false)` para continuar.

**`InvalidArgumentException` ao gravar um log.**
O nome do arquivo precisa ser relativo à pasta de logs e seguir as [regras do nome](#3-gravar-logs). Troque `/var/log/app.log` por `app.log` e configure o `logPath`.

**`RuntimeException: Não foi possível gravar no arquivo de log`.**
O usuário do PHP não tem permissão de escrita na pasta de logs. Ajuste as permissões ou escolha outro `logPath`.

**Os logs sumiram.**
Sem `logPath`, os logs ficam no diretório temporário do sistema, que pode ser limpo. Defina um `logPath` permanente.

**Aparece HTML no terminal (ou texto no navegador).**
Force o formato com `asHtml: false` (texto) ou `asHtml: true` (HTML).

**Minha função `debug()` já existe e a do pacote não funciona.**
As funções do pacote só são definidas se o nome estiver livre. Use `Hotwyl\DebugToolkit\Debug::debug()`.

## Desenvolvimento

### Preparar o ambiente

```bash
git clone https://github.com/hotwyl/debug-toolkit.git
cd debug-toolkit
composer install
```

### Comandos

| Comando | O que faz |
|---------|-----------|
| `composer test` | Executa os testes (PHPUnit). |
| `composer analyse` | Análise estática no nível máximo (PHPStan). |
| `composer cs` | Verifica o estilo de código (PSR-12 e regras modernas) sem alterar arquivos. |
| `composer cs:fix` | Corrige o estilo automaticamente. |
| `composer check` | Executa estilo, análise estática e testes. |

Execute `composer check` antes de abrir um *pull request*. O GitHub Actions valida o `composer.json`, audita as dependências, roda a análise estática e os testes em PHP 8.3, 8.4 e 8.5, em Linux e Windows (a verificação de estilo roda em um único job).

### Estrutura do projeto

```text
debug-toolkit/
├── src/
│   ├── Debug.php            # fachada estática
│   ├── Sanitizer.php        # mascaramento
│   ├── FileLogger.php       # gravação de logs
│   ├── LogPathResolver.php  # validação de caminhos
│   ├── Dumper.php           # formatação de saída
│   ├── Inspector.php        # ambiente e requisição
│   └── functions.php        # funções globais
├── tests/                   # testes PHPUnit
├── .github/workflows/ci.yml # integração contínua
├── composer.json
├── CHANGELOG.md
└── README.md
```

### Convenções

- `declare(strict_types=1)` em todos os arquivos, classes `final` e tipagem completa.
- Código em inglês (nomes de classes, métodos e variáveis); documentação, comentários e mensagens ao usuário em português (pt-BR).
- Todo comportamento novo precisa de teste. Atualize o [CHANGELOG](CHANGELOG.md).

## Publicar no Packagist

Pré-requisitos: conta no [GitHub](https://github.com) e no [Packagist](https://packagist.org), e `composer check` passando.

1. **Envie o código ao GitHub** (repositório `hotwyl/debug-toolkit`):
   ```bash
   git add .
   git commit -m "Primeira versão estável"
   git push origin main
   ```
2. **Revise o `CHANGELOG.md`:** troque `[Não lançado]` pelo número da versão e pela data.
3. **Crie a tag da versão** seguindo o [Versionamento Semântico](https://semver.org/lang/pt-BR/):
   ```bash
   git tag -a v1.0.0 -m "v1.0.0"
   git push origin v1.0.0
   ```
4. **Cadastre o pacote** em [packagist.org/packages/submit](https://packagist.org/packages/submit) informando `https://github.com/hotwyl/debug-toolkit` e clique em **Check** e **Submit**.
5. **Ative a atualização automática:** no Packagist, abra o pacote e use **Update** ou configure o *webhook* do GitHub (Settings > Webhooks, ou a integração oficial do Packagist) para que novas tags apareçam sozinhas.
6. **Teste a instalação** em um projeto vazio:
   ```bash
   composer require hotwyl/debug-toolkit
   ```
7. **Próximas versões:** corrija ou evolua o código, atualize o `CHANGELOG.md`, crie uma nova tag (`v1.0.1`, `v1.1.0`, `v2.0.0`) e envie com `git push origin <tag>`.

Regras de versionamento: **PATCH** (1.0.x) para correções, **MINOR** (1.x.0) para novidades compatíveis e **MAJOR** (x.0.0) para mudanças que quebram compatibilidade.

## Licença

Distribuído sob a licença MIT. Veja o arquivo [LICENSE](LICENSE) (o texto da licença é mantido no original em inglês, que é o texto juridicamente válido).
