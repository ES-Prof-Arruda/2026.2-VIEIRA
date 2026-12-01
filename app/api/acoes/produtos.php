<?php

exigirMetodo('GET');
exigirLogin();

$consulta = banco()->query('SELECT codigo, nome, preco_centavos, peso_g, qtd, monitorado::int AS monitorado
                            FROM produtos WHERE ativo ORDER BY nome');

$produtos = [];

foreach ($consulta->fetchAll() as $linha) {
    $produtos[] = [
        'codigo'         => $linha['codigo'],
        'nome'           => $linha['nome'],
        'preco_centavos' => (int) $linha['preco_centavos'],
        'preco'          => moeda((int) $linha['preco_centavos']),
        'peso_g'         => (int) $linha['peso_g'],
        'qtd'            => (int) $linha['qtd'],
        'monitorado'     => (int) $linha['monitorado'] === 1,
    ];
}

sucesso(['produtos' => $produtos]);
