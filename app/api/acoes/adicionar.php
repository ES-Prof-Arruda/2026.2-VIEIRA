<?php

exigirMetodo('POST');

$clienteId = exigirLogin();
$sessao = travarSessaoAberta($clienteId);

if ($sessao['situacao'] !== 'aberta') {
    banco()->rollBack();
    falhar('COMPRA_ENCERRADA', 'A compra ja foi encerrada.', 409);
}

$dados = corpoJson();
$produtoId = isset($dados['produto_id']) ? (int) $dados['produto_id'] : 0;

if ($produtoId <= 0) {
    banco()->rollBack();
    falhar('CAMPO_OBRIGATORIO', 'Informe o produto_id.', 422);
}

$sessaoId = (int) $sessao['id'];

$consulta = banco()->prepare('SELECT nome, monitorado::int AS monitorado FROM produtos WHERE id = ?');
$consulta->execute([$produtoId]);
$produto = $consulta->fetch();

if ($produto && (int) $produto['monitorado'] === 1) {
    banco()->rollBack();
    falhar('PRODUTO_DA_PRATELEIRA', 'Para levar mais ' . $produto['nome'] . ', retire outra unidade da prateleira.', 409);
}

$consulta = banco()->prepare('UPDATE itens_sessao SET quantidade = quantidade + 1 WHERE sessao_id = ? AND produto_id = ?');
$consulta->execute([$sessaoId, $produtoId]);

if ($consulta->rowCount() === 0) {
    banco()->rollBack();
    falhar('ITEM_AUSENTE', 'Este produto nao esta no carrinho. Escaneie o codigo dele.', 404);
}

$baixa = banco()->prepare('UPDATE produtos SET qtd = qtd - 1 WHERE id = ? AND qtd > 0');
$baixa->execute([$produtoId]);

if ($baixa->rowCount() === 0) {
    banco()->rollBack();
    falhar('SEM_ESTOQUE', 'Nao ha mais unidades de ' . ($produto['nome'] ?? 'este produto') . ' disponiveis.', 409);
}

registrarEvento($sessaoId, 'quantidade_aumentada', ['produto_id' => $produtoId]);

banco()->commit();

sucesso(['sessao' => montarSessao($sessao)]);
