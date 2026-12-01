<?php

declare(strict_types=1);

ini_set('display_errors', '0');
ini_set('log_errors', '1');

session_start();

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/resposta.php';
require_once __DIR__ . '/sessao.php';
require_once __DIR__ . '/prateleira.php';

$origem = $_SERVER['HTTP_ORIGIN'] ?? '';

if ($origem !== '' && in_array($origem, ORIGENS_PERMITIDAS, true)) {
    header('Access-Control-Allow-Origin: ' . $origem);
    header('Vary: Origin');
    header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Accept');
    header('Access-Control-Max-Age: 86400');
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code($origem !== '' && in_array($origem, ORIGENS_PERMITIDAS, true) ? 204 : 403);
    exit;
}

const ACOES = [
    'cadastrar'     => 'cadastrar.php',
    'login'         => 'login.php',
    'logout'        => 'logout.php',
    'painel'        => 'painel.php',
    'produtos'      => 'produtos.php',
    'entrar'        => 'entrar.php',
    'carrinho'      => 'carrinho.php',
    'escanear'      => 'escanear.php',
    'devolver'      => 'devolver.php',
    'adicionar'     => 'adicionar.php',
    'encerrar'      => 'encerrar.php',
    'reabrir'       => 'reabrir.php',
    'pagar'         => 'pagar.php',
    'compra'        => 'compra.php',
    'evento'        => 'evento.php',
    'balanca'       => 'balanca.php',
    'porta_token'   => 'porta_token.php',
    'porta_status'  => 'porta_status.php',
];

$acao = isset($_GET['acao']) ? trim((string) $_GET['acao']) : '';

if ($acao === '') {
    falhar('ACAO_AUSENTE', 'Informe a acao: rota.php?acao=login', 400);
}

if (!isset(ACOES[$acao])) {
    falhar('ACAO_DESCONHECIDA', 'A acao "' . $acao . '" nao existe.', 404);
}

try {
    require __DIR__ . '/acoes/' . ACOES[$acao];
} catch (PDOException $e) {
    error_log('[marketauto] ' . $e->getMessage());
    falhar('ERRO_BANCO', 'Falha ao acessar o banco de dados.', 500);
} catch (Throwable $e) {
    error_log('[marketauto] ' . $e->getMessage());
    falhar('ERRO_INTERNO', 'Erro inesperado no servidor.', 500);
}
