<?php

exigirMetodo('GET');

$clienteId = exigirLogin();
$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;

if ($id <= 0) {
    falhar('ID_INVALIDO', 'Informe o id da compra.', 422);
}

$consulta = banco()->prepare('SELECT * FROM sessoes_compra WHERE id = ? AND cliente_id = ?');
$consulta->execute([$id, $clienteId]);
$sessao = $consulta->fetch();

if (!$sessao) {
    falhar('COMPRA_NAO_ENCONTRADA', 'Compra nao encontrada.', 404);
}

sucesso(['compra' => montarSessao($sessao)]);
