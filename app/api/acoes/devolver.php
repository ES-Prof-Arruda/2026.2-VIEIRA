<?php

exigirMetodo('POST');

$clienteId = exigirLogin();
$sessao = travarSessaoAberta($clienteId);

if ($sessao['situacao'] !== 'aberta') {
    falhar('COMPRA_ENCERRADA', 'A compra ja foi encerrada.', 409);
}

$dados = corpoJson();
$produtoId = isset($dados['produto_id']) ? (int) $dados['produto_id'] : 0;

if ($produtoId <= 0) {
    falhar('CAMPO_OBRIGATORIO', 'Informe o produto_id.', 422);
}

$sessaoId = (int) $sessao['id'];

$consulta = banco()->prepare('SELECT nome, monitorado::int AS monitorado FROM produtos WHERE id = ?');
$consulta->execute([$produtoId]);
$produto = $consulta->fetch();

if ($produto && (int) $produto['monitorado'] === 1) {
    banco()->rollBack();
    falhar('PRODUTO_DA_PRATELEIRA', 'Coloque ' . $produto['nome'] . ' de volta na prateleira para tirar do carrinho.', 409);
}

$consulta = banco()->prepare('SELECT id, quantidade FROM itens_sessao WHERE sessao_id = ? AND produto_id = ?');
$consulta->execute([$sessaoId, $produtoId]);
$item = $consulta->fetch();

if (!$item) {
    falhar('ITEM_AUSENTE', 'Este produto nao esta no carrinho.', 404);
}

if ((int) $item['quantidade'] > 1) {
    banco()->prepare('UPDATE itens_sessao SET quantidade = quantidade - 1 WHERE id = ?')
        ->execute([(int) $item['id']]);
} else {
    banco()->prepare('DELETE FROM itens_sessao WHERE id = ?')->execute([(int) $item['id']]);
}

banco()->prepare('UPDATE produtos SET qtd = qtd + 1 WHERE id = ?')->execute([$produtoId]);

registrarEvento($sessaoId, 'produto_devolvido', ['produto_id' => $produtoId]);

banco()->commit();

$atualizada = exigirSessaoAberta($clienteId);

sucesso(['sessao' => montarSessao($atualizada)]);
