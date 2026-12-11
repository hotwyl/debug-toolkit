# hotwyl/debug-toolkit

Componente PHP leve e sem dependências externas para **debugging**, **gravação de logs**, **diagnóstico de ambiente** e **inspeção de requisições**, projetado para uso seguro entre desenvolvimento e produção.

## Requisitos

- PHP `>= 8.1`

## Instalação

```bash
composer require hotwyl/debug-toolkit
```

## Recursos

- **Configuração centralizada de ambiente (`Debug::init` / `debug_init`)**: alterna `display_errors`, `display_startup_errors`, `log_errors`, `html_errors`, `error_reporting` e opcionalmente `max_execution_time`.
- **Fail-safe em produção**: quando o modo debug está desativado (`false`), `debug()`, `debug_dump()`, `getDebugInfo()` e `request_info()` não exibem dados nem interrompem a execução.
- **Proteção contra XSS**: a saída HTML de `debug()` e `debug_dump()` escapa automaticamente o conteúdo com `htmlspecialchars`, além de adaptar a formatação para CLI.
- **Localização real da chamada**: `debug()` exibe o arquivo e a linha de quem chamou a função (e não o arquivo interno da biblioteca).
- **Logs seguros (`debug_log` / `Debug::log`)**:
  - Gravação com bloqueio exclusivo (`LOCK_EX`);
  - Bloqueio contra *Path Traversal* (`../`, bytes nulos e links simbólicos fora do diretório configurado);
  - Mascaramento automático de campos sensíveis (`password`, `token`, `secret`, `authorization`, `cookie`, `api_key`, etc.).
- **Inspeção de ambiente e requisição**: `getDebugInfo()` e `request_info()` (com fallback automático para headers quando `getallheaders()` não está disponível).
- **Registro de exceções**: `debug_exception($e)` / `Debug::exception($e)`.

---

## Uso rápido

### 1. Inicialização

```php
<?php

require __DIR__ . '/vendor/autoload.php';

use hotwyl\DebugToolkit\Debug;

// Inicialização explícita
Debug::init(
    debug: true,                      // false em produção (padrão)
    logPath: __DIR__ . '/logs',       // diretório base para arquivos de log
    unlimitedExecutionTime: false     // true para ini_set('max_execution_time', '0')
);

// Ou usando a constante global DEBUG:
// define('DEBUG', true);
// debug_init();
```

### 2. Funções globais (helpers)

O pacote carrega automaticamente as funções globais via Composer (`autoload.files`):

```php
// Exibe print_r + var_dump, arquivo:linha de origem e encerra a execução
debug($variavel);

// Exibe apenas print_r sem encerrar a execução
debug_dump($variavel);

// Grava no log diário (logs/debug-YYYY-MM-DD.log)
debug_log(['evento' => 'checkout', 'user_id' => 42]);

// Grava em um arquivo específico dentro do diretório de logs configurado
debug_log('Erro ao processar fila', 'workers/queue.log');

// Sobrescreve o arquivo em vez de concatenar
debug_log('Estado atual', 'snapshot.log', append: false);

// Retorna métricas de memória, tempo de execução, arquivos incluídos e extensões
$info = getDebugInfo();

// Retorna dados da requisição (method, uri, server, get, post, files, cookies, session, headers)
// Chaves sensíveis como Authorization, Cookie e password são mascaradas automaticamente
$request = request_info();

// Registra uma exceção completa no log
try {
    throw new RuntimeException('Falha na integração');
} catch (Throwable $e) {
    debug_exception($e);
}
```

### 3. Uso orientado a objetos

Todos os helpers possuem equivalentes estáticos na classe `hotwyl\DebugToolkit\Debug`:

```php
use hotwyl\DebugToolkit\Debug;

Debug::init(true, __DIR__ . '/storage/logs');
Debug::dump($dados);
Debug::debug($dados);
Debug::log($dados, 'app.log');
$info = Debug::info();
$request = Debug::request();
Debug::exception($throwable);
```

### 4. Personalizando chaves sensíveis

Por padrão, campos com nomes contendo `password`, `passwd`, `pwd`, `secret`, `token`, `api_key`, `apikey`, `authorization`, `cookie`, `phpsessid`, `session_id`, `private_key`, `credit_card`, `card_number`, `cvv`, `ssn`, `cpf`, `db_pass`, `database_url` e `dsn` são substituídos por `[REDACTED]`.

Você pode customizar essa lista:

```php
Debug::setSensitiveKeys(['password', 'token', 'chave_interna']);
```

---

## Executando os testes

```bash
composer dump-autoload
composer test
```

## Publicando no Packagist

1. Inicialize o repositório Git e envie para o GitHub:
   ```bash
   git init
   git add .
   git commit -m "Initial release v1.0.0"
   git branch -M main
   git remote add origin https://github.com/hotwyl/debug-toolkit.git
   git push -u origin main
   ```
2. Crie uma tag semântica para o primeiro release:
   ```bash
   git tag v1.0.0
   git push origin v1.0.0
   ```
3. Acesse [https://packagist.org/packages/submit](https://packagist.org/packages/submit), informe a URL do repositório e clique em **Submit**.
4. (Opcional) Configure o webhook do GitHub no Packagist para sincronizar automaticamente novas tags.

## Licença

Distribuído sob a licença MIT. Veja [LICENSE](LICENSE) para mais informações.
