<?php

exigirMetodo('POST');

$dados = corpoJson();

$nome  = campo($dados, 'nome');
$cpf   = preg_replace('/\D/', '', campo($dados, 'cpf'));
$email = strtolower(campo($dados, 'email'));
$senha = campo($dados, 'senha');

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    falhar('EMAIL_INVALIDO', 'Informe um e-mail valido.', 422);
}

if (strlen($cpf) !== 11) {
    falhar('CPF_INVALIDO', 'O CPF deve ter 11 digitos.', 422);
}

if (mb_strlen($senha) < 6) {
    falhar('SENHA_CURTA', 'A senha precisa de pelo menos 6 caracteres.', 422);
}

$consulta = banco()->prepare('SELECT id FROM clientes WHERE email = ? OR cpf = ? LIMIT 1');
$consulta->execute([$email, $cpf]);

if ($consulta->fetch()) {
    falhar('JA_CADASTRADO', 'Ja existe uma conta com este e-mail ou CPF.', 409);
}

$sql = 'INSERT INTO clientes (nome, cpf, email, senha_hash, criado_em) VALUES (?, ?, ?, ?, ?)';
banco()->prepare($sql)->execute([
    $nome,
    $cpf,
    $email,
    password_hash($senha, PASSWORD_DEFAULT),
    agora(),
]);

$id = (int) banco()->lastInsertId();

session_regenerate_id(true);
$_SESSION['cliente_id'] = $id;

sucesso(['cliente' => ['id' => $id, 'nome' => $nome, 'email' => $email]]);
