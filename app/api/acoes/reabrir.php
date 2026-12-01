<?php

exigirMetodo('POST');

$clienteId = exigirLogin();
$sessao = travarSessaoAberta($clienteId);
$sessaoId = (int) $sessao['id'];

if ($sessao['situacao'] === 'aberta') {
    sucesso(['sessao' => montarSessao($sessao)]);
}

banco()->prepare('UPDATE sessoes_compra SET situacao = ?, encerrada_em = NULL, total_centavos = 0 WHERE id = ?')
    ->execute(['aberta', $sessaoId]);

registrarEvento($sessaoId, 'compra_reaberta');

banco()->commit();

$consulta = banco()->prepare('SELECT * FROM sessoes_compra WHERE id = ?');
$consulta->execute([$sessaoId]);

sucesso(['sessao' => montarSessao($consulta->fetch())]);
