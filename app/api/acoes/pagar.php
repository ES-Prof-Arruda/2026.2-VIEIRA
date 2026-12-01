<?php

exigirMetodo('POST');
$clienteId = exigirLogin();
$sessao = travarSessaoAberta($clienteId);
$sessaoId = (int) $sessao['id'];

if ($sessao['situacao'] !== 'aguardando_pagamento') {
    falhar('COMPRA_NAO_ENCERRADA', 'Encerre a compra antes de pagar.', 409);
}

$dados  = corpoJson();
$metodo = strtolower(campo($dados, 'metodo'));

if (!in_array($metodo, ['pix', 'cartao'], true)) {
    falhar('METODO_PAGAMENTO_INVALIDO', 'Escolha pix ou cartao.', 422);
}

$pendencias = pendenciasAbertas($sessaoId);

if (count($pendencias) > 0) {
    falhar('PENDENCIA_ABERTA', 'Existe pendencia nesta compra. Procure o suporte.', 409);
}

$total = (int) $sessao['total_centavos'];

banco()->prepare('UPDATE sessoes_compra SET situacao = ?, metodo_pagamento = ?, paga_em = ? WHERE id = ?')
    ->execute(['paga', $metodo, agora(), $sessaoId]);

registrarEvento($sessaoId, 'pagamento_aprovado', [
    'metodo' => $metodo,
    'total_centavos' => $total,
]);

banco()->commit();

$consulta = banco()->prepare('SELECT * FROM sessoes_compra WHERE id = ?');
$consulta->execute([$sessaoId]);

sucesso(['sessao' => montarSessao($consulta->fetch())]);
