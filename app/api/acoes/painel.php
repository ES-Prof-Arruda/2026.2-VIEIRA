<?php

exigirMetodo('GET');

$clienteId = exigirLogin();

$consulta = banco()->prepare('SELECT id, nome, email FROM clientes WHERE id = ?');
$consulta->execute([$clienteId]);
$cliente = $consulta->fetch();

if (!$cliente) {
    falhar('CLIENTE_NAO_ENCONTRADO', 'Conta nao encontrada.', 404);
}

$aberta = sessaoAberta($clienteId);
$visita = visitaEmAndamento($clienteId);

$sql = 'SELECT id, situacao, total_centavos, metodo_pagamento, aberta_em, paga_em
        FROM sessoes_compra
        WHERE cliente_id = ? AND situacao = ? AND metodo_pagamento IS NOT NULL
        ORDER BY id DESC LIMIT 10';

$consulta = banco()->prepare($sql);
$consulta->execute([$clienteId, 'paga']);

$compras = [];

foreach ($consulta->fetchAll() as $linha) {
    $compras[] = [
        'id'             => (int) $linha['id'],
        'data'           => date('d/m/Y H:i', strtotime($linha['paga_em'] ?? $linha['aberta_em'])),
        'total_centavos' => (int) $linha['total_centavos'],
        'total'          => moeda((int) $linha['total_centavos']),
        'metodo_pagamento' => $linha['metodo_pagamento'],
    ];
}

sucesso([
    'cliente' => [
        'id'    => (int) $cliente['id'],
        'nome'  => $cliente['nome'],
        'email' => $cliente['email'],
    ],
    'compra_aberta'   => $aberta ? montarSessao($aberta) : null,
    'aguardando_saida' => $visita !== null && $visita['situacao'] === 'paga',
    'ultimas_compras' => $compras,
]);
