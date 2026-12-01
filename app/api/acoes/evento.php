<?php

exigirMetodo('POST');
exigirChaveDispositivo();

$dados = corpoJson();
$tipo  = campo($dados, 'tipo');
$extra = isset($dados['dados']) && is_array($dados['dados']) ? $dados['dados'] : [];

$idEvento = isset($dados['id_evento']) && is_string($dados['id_evento'])
    ? mb_substr(trim($dados['id_evento']), 0, 40)
    : '';

if ($idEvento !== '') {
    $consulta = banco()->prepare("SELECT 1 FROM eventos WHERE dados->>'id_evento' = ? LIMIT 1");
    $consulta->execute([$idEvento]);

    if ($consulta->fetchColumn()) {
        sucesso(['tipo' => $tipo, 'repetido' => true]);
    }
}

$pdo = banco();
$pdo->beginTransaction();

$resposta = ['tipo' => $tipo];
$sessaoId = null;
$registro = $extra;

if ($tipo === 'produto_cadastrado') {
    $resposta += cadastrarProdutoBalanca($extra);
    $registro['amostras'] = count(pesosDaBalanca($extra, 'amostras'));
} elseif ($tipo === 'produto_removido') {
    $resposta += removerProdutoBalanca($extra);
} elseif ($tipo === 'catalogo_apagado') {
    $resposta += apagarCatalogoBalanca();
} elseif ($tipo === 'balanca_calibrada') {
    $resposta += calibrarBalanca($extra, true);
} elseif ($tipo === 'balanca_zerada') {
    $resposta += calibrarBalanca($extra, false);
} elseif ($tipo === 'prateleira_sync') {
    $resposta += sincronizarPrateleira($extra);
} elseif (in_array($tipo, ['entrada_confirmada', 'entrada_expirada', 'saida_confirmada', 'saida_expirada'], true)) {
    $acoesPorta = [
        'entrada_confirmada' => 'confirmarEntrada',
        'entrada_expirada'   => 'cancelarEntrada',
        'saida_confirmada'   => 'confirmarSaida',
        'saida_expirada'     => 'cancelarSaida',
    ];
    $efeito = $acoesPorta[$tipo]($extra);
    $sessaoId = $efeito['sessao_id'];
    $registro['efeito'] = $efeito['efeito'];
    $resposta += $efeito;
} elseif ($tipo === 'prateleira') {
    $efeito = processarEventoPrateleira($extra);
    $sessaoId = $efeito['sessao_id'];
    $registro['efeito'] = $efeito['efeito'];
    $resposta += $efeito;
} else {
    $consulta = $pdo->prepare('SELECT id FROM sessoes_compra WHERE situacao = ? ORDER BY id DESC LIMIT 1');
    $consulta->execute(['aberta']);
    $encontrado = $consulta->fetchColumn();
    $sessaoId = $encontrado ? (int) $encontrado : null;
}

if ($idEvento !== '') {
    $registro['id_evento'] = $idEvento;
}

try {
    registrarEvento($sessaoId, $tipo, $registro);
    $pdo->commit();
} catch (PDOException $e) {
    $pdo->rollBack();

    if ($e->getCode() === '23505') {
        sucesso(['tipo' => $tipo, 'repetido' => true]);
    }

    throw $e;
}

$resposta['sessao_id'] = $sessaoId;

sucesso($resposta);
