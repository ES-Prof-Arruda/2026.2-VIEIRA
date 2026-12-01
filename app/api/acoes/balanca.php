<?php

exigirMetodo('GET');
exigirChaveDispositivo();

$config = banco()->query('SELECT fator, zero_bruto, desconhecidos FROM balanca WHERE id = 1')->fetch() ?: null;

$produtos = banco()->query(
    'SELECT p.nome, p.qtd, COUNT(a.id) AS n,
            COALESCE(AVG(a.peso_g), 0) AS media,
            COALESCE(STDDEV_SAMP(a.peso_g), 0) AS desvio
     FROM produtos p
     LEFT JOIN amostras a ON a.produto_id = p.id
     WHERE p.monitorado AND p.ativo
     GROUP BY p.id
     ORDER BY p.id'
)->fetchAll();

$linhas = ['marketauto-balanca'];

if ($config !== null && $config['fator'] !== null) {
    $linhas[] = 'fator=' . number_format((float) $config['fator'], 6, '.', '');
}

if ($config !== null && $config['zero_bruto'] !== null) {
    $linhas[] = 'zero=' . (int) $config['zero_bruto'];
}

$desconhecidos = $config !== null ? json_decode((string) $config['desconhecidos'], true) : [];

foreach (is_array($desconhecidos) ? $desconhecidos : [] as $peso) {
    if (is_numeric($peso) && (float) $peso > 0) {
        $linhas[] = 'desconhecido=' . number_format((float) $peso, 2, '.', '');
    }
}

foreach ($produtos as $produto) {
    $linhas[] = 'produto='
        . (int) $produto['qtd'] . "\t"
        . (int) $produto['n'] . "\t"
        . number_format((float) $produto['media'], 3, '.', '') . "\t"
        . number_format((float) $produto['desvio'], 3, '.', '') . "\t"
        . str_replace(["\t", "\r", "\n"], ' ', $produto['nome']);
}

$linhas[] = 'fim';

header('Content-Type: text/plain; charset=utf-8');
echo implode("\n", $linhas) . "\n";
exit;
