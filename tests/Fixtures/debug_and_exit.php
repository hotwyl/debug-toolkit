<?php

declare(strict_types=1);

/**
 * Script auxiliar dos testes: chama debug() em modo debug, que deve encerrar a execução com status 1.
 */

require dirname(__DIR__, 2) . '/vendor/autoload.php';

debug_init(true);

debug(['chave' => 'valor'], false);

echo 'NAO DEVE APARECER';
