<?php

exigirMetodo('POST');

$clienteId = exigirLogin();
$sessao = travarSessaoAberta($clienteId);

if ($sessao['situacao'] !== 'aberta') {
    falhar('COMPRA_ENCERRADA', 'A compra ja foi encerrada. Volte para adicionar produtos.', 409);
}

$dados  = corpoJson();
$codigo = campo($dados, 'codigo');

$consulta = banco()->prepare('SELECT id, nome, preco_centavos, monitorado::int AS monitorado FROM produtos WHERE codigo = ? AND ativo');
$consulta->execute([$codigo]);
$produto = $consulta->fetch();

if (!$produto) {
    falhar('PRODUTO_DESCONHECIDO', 'Codigo nao reconhecido: ' . $codigo, 404);
}

$sessaoId  = (int) $sessao['id'];
$produtoId = (int) $produto['id'];

if ((int) $produto['monitorado'] === 1) {
    banco()->rollBack();
    falhar('PRODUTO_DA_PRATELEIRA', $produto['nome'] . ' entra no carrinho sozinho quando voce tira da prateleira.', 409);
}

$baixa = banco()->prepare('UPDATE produtos SET qtd = qtd - 1 WHERE id = ? AND qtd > 0');
$baixa->execute([$produtoId]);

if ($baixa->rowCount() === 0) {
    banco()->rollBack();
    falhar('SEM_ESTOQUE', 'Nao ha mais ' . $produto['nome'] . ' disponivel.', 409);
}

$consulta = banco()->prepare('SELECT id, quantidade FROM itens_sessao WHERE sessao_id = ? AND produto_id = ?');
$consulta->execute([$sessaoId, $produtoId]);
$item = $consulta->fetch();

if ($item) {
    banco()->prepare('UPDATE itens_sessao SET quantidade = quantidade + 1 WHERE id = ?')
        ->execute([(int) $item['id']]);
} else {
    $sql = 'INSERT INTO itens_sessao (sessao_id, produto_id, quantidade, preco_unitario_centavos)
            VALUES (?, ?, 1, ?)';
    banco()->prepare($sql)->execute([$sessaoId, $produtoId, (int) $produto['preco_centavos']]);
}

registrarEvento($sessaoId, 'produto_escaneado', ['codigo' => $codigo]);

banco()->commit();

$atualizada = exigirSessaoAberta($clienteId);

sucesso([
    'produto' => [
        'nome'  => $produto['nome'],
        'preco' => moeda((int) $produto['preco_centavos']),
    ],
    'sessao' => montarSessao($atualizada),
]);
