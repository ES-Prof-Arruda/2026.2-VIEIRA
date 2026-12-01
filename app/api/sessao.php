<?php

function sessaoAberta(int $clienteId): ?array
{
    $sql = 'SELECT * FROM sessoes_compra
            WHERE cliente_id = ? AND situacao IN (?, ?) AND entrada_confirmada_em IS NOT NULL
            ORDER BY id DESC LIMIT 1';

    $consulta = banco()->prepare($sql);
    $consulta->execute([$clienteId, 'aberta', 'aguardando_pagamento']);
    $linha = $consulta->fetch();

    return $linha ?: null;
}

function exigirSessaoAberta(int $clienteId): array
{
    $sessao = sessaoAberta($clienteId);

    if ($sessao === null) {
        falhar('SEM_SESSAO', 'Voce nao tem uma compra em andamento.', 409);
    }

    return $sessao;
}

function travarSessaoAberta(int $clienteId): array
{
    $pdo = banco();
    $pdo->beginTransaction();

    $sql = 'SELECT * FROM sessoes_compra
            WHERE cliente_id = ? AND situacao IN (?, ?) AND entrada_confirmada_em IS NOT NULL
            ORDER BY id DESC
            LIMIT 1
            FOR UPDATE';

    $consulta = $pdo->prepare($sql);
    $consulta->execute([$clienteId, 'aberta', 'aguardando_pagamento']);
    $sessao = $consulta->fetch();

    if (!$sessao) {
        $pdo->rollBack();
        falhar('SEM_SESSAO', 'Voce nao tem uma compra em andamento.', 409);
    }

    return $sessao;
}

function visitaEmAndamento(int $clienteId, bool $travar = false): ?array
{
    $sql = 'SELECT * FROM sessoes_compra
            WHERE cliente_id = ? AND saida_liberada_em IS NULL
            ORDER BY id DESC LIMIT 1' . ($travar ? ' FOR UPDATE' : '');

    $consulta = banco()->prepare($sql);
    $consulta->execute([$clienteId]);
    $linha = $consulta->fetch();

    return $linha ?: null;
}

function visitaPendente(array $visita): bool
{
    $id = (int) $visita['id'];

    if (count(pendenciasAbertas($id)) > 0) {
        return true;
    }

    if ($visita['situacao'] === 'paga') {
        return false;
    }

    return $visita['situacao'] === 'aguardando_pagamento'
        || count(itensDaSessao($id)) > 0;
}

function itensDaSessao(int $sessaoId): array
{
    $sql = 'SELECT i.produto_id, i.quantidade, i.preco_unitario_centavos,
                   p.codigo, p.nome, p.peso_g, p.monitorado::int AS monitorado
            FROM itens_sessao i
            JOIN produtos p ON p.id = i.produto_id
            WHERE i.sessao_id = ?
            ORDER BY i.id';

    $consulta = banco()->prepare($sql);
    $consulta->execute([$sessaoId]);

    $itens = [];

    foreach ($consulta->fetchAll() as $linha) {
        $subtotal = (int) $linha['preco_unitario_centavos'] * (int) $linha['quantidade'];

        $itens[] = [
            'produto_id'      => (int) $linha['produto_id'],
            'codigo'          => $linha['codigo'],
            'nome'            => $linha['nome'],
            'quantidade'      => (int) $linha['quantidade'],
            'preco_centavos'  => (int) $linha['preco_unitario_centavos'],
            'preco'           => moeda((int) $linha['preco_unitario_centavos']),
            'subtotal_centavos' => $subtotal,
            'subtotal'        => moeda($subtotal),
            'peso_g'          => (int) $linha['peso_g'],
            'monitorado'      => (int) $linha['monitorado'] === 1,
        ];
    }

    return $itens;
}

function totalDaSessao(int $sessaoId): int
{
    $sql = 'SELECT COALESCE(SUM(quantidade * preco_unitario_centavos), 0) AS total
            FROM itens_sessao WHERE sessao_id = ?';

    $consulta = banco()->prepare($sql);
    $consulta->execute([$sessaoId]);

    return (int) $consulta->fetchColumn();
}

function pendenciasAbertas(int $sessaoId): array
{
    $sql = 'SELECT id, descricao, criada_em FROM pendencias
            WHERE sessao_id = ? AND NOT resolvida ORDER BY id';

    $consulta = banco()->prepare($sql);
    $consulta->execute([$sessaoId]);

    return $consulta->fetchAll();
}

function montarSessao(array $sessao): array
{
    $id    = (int) $sessao['id'];
    $itens = itensDaSessao($id);
    $total = $sessao['situacao'] === 'aberta'
        ? totalDaSessao($id)
        : (int) $sessao['total_centavos'];

    return [
        'id'              => $id,
        'situacao'        => $sessao['situacao'],
        'itens'           => $itens,
        'quantidade_itens' => array_sum(array_column($itens, 'quantidade')),
        'total_centavos'  => $total,
        'total'           => moeda($total),
        'metodo_pagamento' => $sessao['metodo_pagamento'],
        'aberta_em'       => $sessao['aberta_em'],
        'encerrada_em'    => $sessao['encerrada_em'],
        'paga_em'         => $sessao['paga_em'],
        'saida_liberada'  => $sessao['saida_liberada_em'] !== null,
        'entrada_confirmada' => $sessao['entrada_confirmada_em'] !== null,
        'saida_autorizada' => $sessao['saida_autorizada_em'] !== null,
        'pendencias'      => pendenciasAbertas($id),
    ];
}

function sessaoDaPorta(array $dados, string $condicao): ?array
{
    $id = isset($dados['sessao_id']) && is_numeric($dados['sessao_id']) ? (int) $dados['sessao_id'] : 0;

    if ($id > 0) {
        $consulta = banco()->prepare(
            'SELECT * FROM sessoes_compra
             WHERE id = ? AND saida_liberada_em IS NULL AND ' . $condicao . '
             FOR UPDATE'
        );
        $consulta->execute([$id]);
    } else {
        $consulta = banco()->prepare(
            'SELECT * FROM sessoes_compra
             WHERE saida_liberada_em IS NULL AND ' . $condicao . '
             ORDER BY id DESC LIMIT 1
             FOR UPDATE'
        );
        $consulta->execute();
    }

    $linha = $consulta->fetch();

    return $linha ?: null;
}

function confirmarEntrada(array $dados): array
{
    $sessao = sessaoDaPorta($dados, 'entrada_confirmada_em IS NULL');

    if ($sessao === null) {
        return ['sessao_id' => null, 'efeito' => 'nenhum'];
    }

    banco()->prepare('UPDATE sessoes_compra SET entrada_confirmada_em = ? WHERE id = ?')
        ->execute([agora(), $sessao['id']]);

    return ['sessao_id' => (int) $sessao['id'], 'efeito' => 'compra_iniciada'];
}

function cancelarEntrada(array $dados): array
{
    $sessao = sessaoDaPorta($dados, 'entrada_confirmada_em IS NULL');

    if ($sessao === null) {
        return ['sessao_id' => null, 'efeito' => 'nenhum'];
    }

    banco()->prepare('UPDATE sessoes_compra SET situacao = ?, encerrada_em = ?, total_centavos = 0, saida_liberada_em = ? WHERE id = ?')
        ->execute(['paga', agora(), agora(), $sessao['id']]);

    return ['sessao_id' => (int) $sessao['id'], 'efeito' => 'entrada_cancelada'];
}

function confirmarSaida(array $dados): array
{
    $sessao = sessaoDaPorta($dados, 'entrada_confirmada_em IS NOT NULL AND saida_autorizada_em IS NOT NULL');

    if ($sessao === null) {
        return ['sessao_id' => null, 'efeito' => 'nenhum'];
    }

    $id = (int) $sessao['id'];

    if ($sessao['situacao'] === 'aberta' && count(itensDaSessao($id)) === 0) {
        banco()->prepare('UPDATE sessoes_compra SET situacao = ?, encerrada_em = ?, total_centavos = 0, saida_liberada_em = ? WHERE id = ?')
            ->execute(['paga', agora(), agora(), $id]);

        return ['sessao_id' => $id, 'efeito' => 'saida_concluida'];
    }

    if (visitaPendente($sessao)) {
        banco()->prepare('INSERT INTO pendencias (sessao_id, descricao, criada_em) VALUES (?, ?, ?)')
            ->execute([$id, 'Saiu com a compra pendente', agora()]);
    }

    banco()->prepare('UPDATE sessoes_compra SET saida_liberada_em = ? WHERE id = ?')
        ->execute([agora(), $id]);

    return ['sessao_id' => $id, 'efeito' => 'saida_concluida'];
}

function cancelarSaida(array $dados): array
{
    $sessao = sessaoDaPorta($dados, 'saida_autorizada_em IS NOT NULL');

    if ($sessao === null) {
        return ['sessao_id' => null, 'efeito' => 'nenhum'];
    }

    banco()->prepare('UPDATE sessoes_compra SET saida_autorizada_em = NULL WHERE id = ?')
        ->execute([$sessao['id']]);

    return ['sessao_id' => (int) $sessao['id'], 'efeito' => 'saida_cancelada'];
}

function estadoDaPorta(int $clienteId, string $tipo): ?string
{
    if ($tipo !== 'entrada' && $tipo !== 'saida') {
        return null;
    }

    $consulta = banco()->prepare('SELECT * FROM sessoes_compra WHERE cliente_id = ? ORDER BY id DESC LIMIT 1');
    $consulta->execute([$clienteId]);
    $sessao = $consulta->fetch();

    if (!$sessao) {
        return $tipo === 'entrada' ? 'cancelada' : 'confirmada';
    }

    if ($tipo === 'entrada') {
        if ($sessao['entrada_confirmada_em'] !== null) {
            return 'confirmada';
        }

        return $sessao['saida_liberada_em'] !== null ? 'cancelada' : 'aguardando';
    }

    if ($sessao['saida_liberada_em'] !== null) {
        return 'confirmada';
    }

    return $sessao['saida_autorizada_em'] !== null ? 'aguardando' : 'cancelada';
}

function comandarEsp32(string $rota): array
{
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'erro' => 'cURL indisponivel'];
    }

    $ch = curl_init(ESP32_URL . $rota);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => ESP32_TIMEOUT,
        CURLOPT_CONNECTTIMEOUT => ESP32_TIMEOUT,
        CURLOPT_HTTPHEADER     => ['X-Chave: ' . ESP32_CHAVE],
    ]);

    $corpo  = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $erro   = curl_error($ch);

    if ($corpo === false || $status !== 200) {
        return ['ok' => false, 'erro' => $erro !== '' ? $erro : 'HTTP ' . $status];
    }

    return ['ok' => true, 'resposta' => $corpo];
}
