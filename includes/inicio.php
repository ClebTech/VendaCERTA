<?php
// Arquivo carregado no topo de TODAS as páginas.
// Liga a sessão (login) e traz a conexão, as funções comuns e os ícones.

session_start([
    'cookie_httponly' => true,   // o JavaScript da página não consegue ler o cookie de login
    'cookie_samesite' => 'Lax',
]);

require __DIR__ . '/conexao.php';
require __DIR__ . '/funcoes.php';
require __DIR__ . '/icones.php';
require __DIR__ . '/auth.php';
