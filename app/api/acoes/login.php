<?php

exigirMetodo('POST');

$dados = corpoJson();
$email = strtolower(campo($dados, 'email'));
$senha = campo($dados, 'senha');

$consulta = banco()->prepare('SELECT id, nome, email, senha_hash FROM clientes WHERE email = ? LIMIT 1');
$consulta->execute([$email]);
$cliente = $consulta->fetch();

if (!$cliente || !password_verify($senha, $cliente['senha_hash'])) {
    falhar('CREDENCIAIS_INVALIDAS', 'E-mail ou senha incorretos.', 401);
}

session_regenerate_id(true);
$_SESSION['cliente_id'] = (int) $cliente['id'];

sucesso([
    'cliente' => [
        'id'    => (int) $cliente['id'],
        'nome'  => $cliente['nome'],
        'email' => $cliente['email'],
    ],
]);
