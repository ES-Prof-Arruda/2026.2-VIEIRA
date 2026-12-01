<?php

require_once __DIR__ . '/config.php';

function banco(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn     = BANCO_DSN;
    $usuario =  BANCO_USUARIO;
    $senha   = BANCO_SENHA;

    $pdo = new PDO($dsn, $usuario, $senha, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);

    return $pdo;
}

function agora(): string
{
    return date('Y-m-d H:i:s');
}
