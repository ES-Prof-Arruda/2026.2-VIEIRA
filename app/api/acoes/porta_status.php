<?php

exigirMetodo('GET');

$token = isset($_GET['t']) ? trim((string) $_GET['t']) : '';

if ($token === '') {
    falhar('TOKEN_AUSENTE', 'Informe o token.', 422);
}

$consulta = banco()->prepare('SELECT * FROM tokens_porta WHERE token = ? LIMIT 1');
$consulta->execute([$token]);
$linha = $consulta->fetch();

if (!$linha) {
    responder(['ok' => true, 'estado' => 'expirado']);
}

if ($linha['usado_em'] !== null) {
    $consultaNome = banco()->prepare('SELECT nome FROM clientes WHERE id = ?');
    $consultaNome->execute([$linha['cliente_id']]);
    $nome = (string) $consultaNome->fetchColumn();
    $tipo = $linha['resultado'] ?? 'entrada';
    $visita = visitaEmAndamento((int) $linha['cliente_id']);

    responder([
        'ok'       => true,
        'estado'   => $tipo === 'negado' ? 'negado' : 'liberado',
        'tipo'     => $tipo,
        'nome'     => $nome !== '' ? explode(' ', $nome)[0] : '',
        'compra'   => $visita !== null ? 'em_andamento' : 'encerrada',
        'pendente' => $visita !== null && visitaPendente($visita),
        'porta'    => estadoDaPorta((int) $linha['cliente_id'], $tipo),
    ]);
}

if (strtotime($linha['expira_em']) < time()) {
    responder(['ok' => true, 'estado' => 'expirado']);
}

responder(['ok' => true, 'estado' => 'aguardando']);
