<?php

exigirMetodo('POST');

$clienteId = exigirLogin();
$sessao = travarSessaoAberta($clienteId);
$sessaoId = (int) $sessao['id'];

if ($sessao['situacao'] === 'aguardando_pagamento') {
    sucesso(['sessao' => montarSessao($sessao)]);
}

$itens = itensDaSessao($sessaoId);

if (count($itens) === 0) {
    banco()->rollBack();
    falhar('CARRINHO_VAZIO', 'Seu carrinho esta vazio. Para sair, leia o QR Code da porta.', 409);
}

$total = totalDaSessao($sessaoId);

banco()->prepare('UPDATE sessoes_compra SET situacao = ?, encerrada_em = ?, total_centavos = ? WHERE id = ?')
    ->execute(['aguardando_pagamento', agora(), $total, $sessaoId]);

registrarEvento($sessaoId, 'compra_encerrada', ['total_centavos' => $total]);

banco()->commit();

$consulta = banco()->prepare('SELECT * FROM sessoes_compra WHERE id = ?');
$consulta->execute([$sessaoId]);

sucesso(['sessao' => montarSessao($consulta->fetch())]);
