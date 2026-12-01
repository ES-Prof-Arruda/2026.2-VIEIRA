<?php

exigirMetodo('GET');
$tokenPortaTempo = 120;
$token = bin2hex(random_bytes(16));
$criado = time();
$expira = $criado + $tokenPortaTempo;

$sql = 'INSERT INTO tokens_porta (token, criado_em, expira_em) VALUES (?, ?, ?)';
banco()->prepare($sql)->execute([
    $token,
    date('Y-m-d H:i:s', $criado),
    date('Y-m-d H:i:s', $expira),
]);

$base = isset($_GET['base']) ? rtrim((string) $_GET['base'], '/') : '';

sucesso([
    'token'     => $token,
    'url'       => $base !== '' ? $base . '/leitor.php?t=' . $token : $token,
    'expira_em' => $tokenPortaTempo,
]);
