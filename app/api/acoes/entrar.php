<?php

exigirMetodo('POST');

$clienteId = exigirLogin();
$dados = corpoJson();
$token = campo($dados, 'token');

$pdo = banco();
$pdo->beginTransaction();

$consulta = $pdo->prepare('SELECT * FROM tokens_porta WHERE token = ? LIMIT 1 FOR UPDATE');
$consulta->execute([$token]);
$linha = $consulta->fetch();

if (!$linha) {
    $pdo->rollBack();
    falhar('TOKEN_INVALIDO', 'Codigo nao reconhecido.', 404);
}

if ($linha['usado_em'] !== null) {
    $pdo->rollBack();
    falhar('TOKEN_USADO', 'Este codigo ja foi utilizado.', 409);
}

if (strtotime($linha['expira_em']) < time()) {
    $pdo->rollBack();
    falhar('TOKEN_EXPIRADO', 'Codigo expirado. Leia o novo codigo na porta.', 410);
}

$pdo->prepare('SELECT id FROM clientes WHERE id = ? FOR UPDATE')->execute([$clienteId]);

$visita = visitaEmAndamento($clienteId, true);
$motivo = null;

if ($visita === null) {
    $resultado = 'entrada';

    $pdo->prepare('INSERT INTO sessoes_compra (cliente_id, situacao, aberta_em) VALUES (?, ?, ?)')
        ->execute([$clienteId, 'aberta', agora()]);

    $sessaoId = (int) $pdo->lastInsertId();
} elseif ($visita['entrada_confirmada_em'] === null) {
    $resultado = 'entrada';
    $sessaoId = (int) $visita['id'];
} else {
    $sessaoId = (int) $visita['id'];

    if (visitaPendente($visita)) {
        $resultado = 'negado';
        $motivo = count(pendenciasAbertas($sessaoId)) > 0 ? 'pendencia' : 'sem_pagamento';
    } else {
        $resultado = 'saida';

        $pdo->prepare('UPDATE sessoes_compra SET saida_autorizada_em = ? WHERE id = ?')
            ->execute([agora(), $sessaoId]);
    }
}

$pdo->prepare('UPDATE tokens_porta SET usado_em = ?, cliente_id = ?, resultado = ? WHERE id = ?')
    ->execute([agora(), $clienteId, $resultado, $linha['id']]);

$eventos = [
    'entrada' => 'acesso_liberado',
    'saida'   => 'saida_liberada',
    'negado'  => 'saida_negada',
];

registrarEvento($sessaoId, $eventos[$resultado], array_filter(['token' => $token, 'motivo' => $motivo]));

$pdo->commit();

$porta = ['ok' => false];

if ($resultado === 'entrada') {
    $porta = comandarEsp32('/abrir?sessao=' . $sessaoId);
} elseif ($resultado === 'saida') {
    $porta = comandarEsp32('/liberar-saida?sessao=' . $sessaoId);
}

sucesso([
    'resultado'   => $resultado,
    'motivo'      => $motivo,
    'sessao_id'   => $sessaoId,
    'porta_abriu' => $porta['ok'],
    'aviso_porta' => $resultado !== 'negado' && !$porta['ok'] ? 'Nao foi possivel falar com o ESP32.' : null,
]);
