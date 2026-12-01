<?php

function exigirChaveDispositivo(): void
{
    $chave = $_SERVER['HTTP_X_CHAVE'] ?? '';

    if (!is_string($chave) || !hash_equals(ESP32_CHAVE, $chave)) {
        falhar('CHAVE_INVALIDA', 'Dispositivo nao autorizado.', 403);
    }
}

function salvarBalanca(array $campos): void
{
    banco()->prepare('INSERT INTO balanca (id, atualizado_em) VALUES (1, ?) ON CONFLICT (id) DO NOTHING')
        ->execute([agora()]);

    $partes = [];
    $valores = [];

    foreach ($campos as $coluna => $valor) {
        if ($coluna === 'desconhecidos') {
            $partes[] = 'desconhecidos = CAST(? AS JSONB)';
            $valores[] = json_encode(array_values($valor));
        } else {
            $partes[] = $coluna . ' = ?';
            $valores[] = $valor;
        }
    }

    $partes[] = 'atualizado_em = ?';
    $valores[] = agora();

    banco()->prepare('UPDATE balanca SET ' . implode(', ', $partes) . ' WHERE id = 1')->execute($valores);
}

function pesosDaBalanca(array $dados, string $campo): array
{
    $lista = isset($dados[$campo]) && is_array($dados[$campo]) ? $dados[$campo] : [];
    $pesos = [];

    foreach ($lista as $valor) {
        if (is_numeric($valor) && (float) $valor > 0 && (float) $valor < 1000000) {
            $pesos[] = round((float) $valor, 2);
        }
    }

    return $pesos;
}

function produtoPorNome(string $nome, bool $travar = false): ?array
{
    $sql = 'SELECT * FROM produtos WHERE LOWER(nome) = LOWER(?)
            ORDER BY monitorado DESC, ativo DESC, id
            LIMIT 1' . ($travar ? ' FOR UPDATE' : '');

    $consulta = banco()->prepare($sql);
    $consulta->execute([$nome]);
    $linha = $consulta->fetch();

    return $linha ?: null;
}

function textoDaBalanca(array $dados, string $campo): string
{
    $valor = isset($dados[$campo]) && is_string($dados[$campo]) ? trim($dados[$campo]) : '';

    return mb_substr($valor, 0, 120);
}

function inteiroDaBalanca(array $dados, string $campo, int $padrao): int
{
    return isset($dados[$campo]) && is_numeric($dados[$campo])
        ? (int) round((float) $dados[$campo])
        : $padrao;
}

function proximoCodigoProduto(): string
{
    $sql = "SELECT COALESCE(MAX(CAST(SUBSTRING(codigo FROM 4) AS INTEGER)), 0) + 1
            FROM produtos WHERE codigo ~ '^MA-[0-9]+$'";

    return sprintf('MA-%04d', (int) banco()->query($sql)->fetchColumn());
}

function criarProdutoDaBalanca(string $nome, int $pesoG, int $precoCentavos, int $qtd): array
{
    $sql = 'INSERT INTO produtos (codigo, nome, preco_centavos, peso_g, qtd, monitorado, ativo)
            VALUES (?, ?, ?, ?, ?, TRUE, TRUE)
            RETURNING *';

    $consulta = banco()->prepare($sql);
    $consulta->execute([proximoCodigoProduto(), $nome, $precoCentavos, $pesoG, $qtd]);

    return $consulta->fetch();
}

function resumoProduto(array $produto): array
{
    return [
        'codigo'         => $produto['codigo'],
        'nome'           => $produto['nome'],
        'preco_centavos' => (int) $produto['preco_centavos'],
        'preco'          => moeda((int) $produto['preco_centavos']),
        'peso_g'         => (int) $produto['peso_g'],
        'qtd'            => (int) $produto['qtd'],
    ];
}

function cadastrarProdutoBalanca(array $dados): array
{
    $nome  = textoDaBalanca($dados, 'nome');
    $preco = inteiroDaBalanca($dados, 'preco_centavos', -1);
    $qtd   = max(0, inteiroDaBalanca($dados, 'qtd', 0));
    $pesos = pesosDaBalanca($dados, 'amostras');

    if ($nome === '') {
        falhar('PRODUTO_INVALIDO', 'Informe o nome do produto.', 422);
    }

    $produto = produtoPorNome($nome, true);
    $novo = $produto === null;

    if ($novo) {
        if (count($pesos) === 0) {
            falhar('SEM_AMOSTRAS', 'Produto novo precisa de pelo menos uma amostra.', 422);
        }

        $produto = criarProdutoDaBalanca($nome, 1, max(0, $preco), $qtd);
    } else {
        $sql = 'UPDATE produtos SET qtd = ?, monitorado = TRUE, ativo = TRUE'
            . ($preco >= 0 ? ', preco_centavos = ?' : '')
            . ' WHERE id = ? RETURNING *';

        $parametros = $preco >= 0
            ? [$qtd, $preco, $produto['id']]
            : [$qtd, $produto['id']];

        $consulta = banco()->prepare($sql);
        $consulta->execute($parametros);
        $produto = $consulta->fetch();
    }

    $produtoId = (int) $produto['id'];
    $inserir = banco()->prepare('INSERT INTO amostras (produto_id, peso_g, criada_em) VALUES (?, ?, ?)');

    foreach ($pesos as $peso) {
        $inserir->execute([$produtoId, $peso, agora()]);
    }

    $consulta = banco()->prepare('SELECT COUNT(*) AS n, AVG(peso_g) AS media FROM amostras WHERE produto_id = ?');
    $consulta->execute([$produtoId]);
    $estatistica = $consulta->fetch();

    if ((int) $estatistica['n'] === 0) {
        falhar('SEM_AMOSTRAS', $produto['nome'] . ' nao tem amostras. Treine com m ' . $produto['nome'] . '.', 422);
    }

    $consulta = banco()->prepare('UPDATE produtos SET peso_g = ? WHERE id = ? RETURNING *');
    $consulta->execute([(int) round((float) $estatistica['media']), $produtoId]);
    $produto = $consulta->fetch();

    $precoFinal = (int) $produto['preco_centavos'];

    $mensagem = $produto['nome'] . ($novo ? ' cadastrado' : ' atualizado') . ' como ' . $produto['codigo']
        . ($precoFinal > 0
            ? ' por ' . moeda($precoFinal)
            : ' SEM PRECO. Use: m ' . $produto['nome'] . ' = 8,90')
        . ' | ' . (int) $estatistica['n'] . ' amostras no banco, media ' . $produto['peso_g'] . ' g';

    return [
        'produto'  => resumoProduto($produto),
        'novo'     => $novo,
        'amostras_recebidas' => count($pesos),
        'mensagem' => $mensagem,
    ];
}

function removerProdutoBalanca(array $dados): array
{
    $nome = textoDaBalanca($dados, 'nome');
    $produto = $nome !== '' ? produtoPorNome($nome, true) : null;

    if ($produto === null) {
        return ['mensagem' => $nome . ' nao existe no banco, nada a remover'];
    }

    $consulta = banco()->prepare('DELETE FROM amostras WHERE produto_id = ?');
    $consulta->execute([$produto['id']]);
    $apagadas = $consulta->rowCount();

    banco()->prepare('UPDATE produtos SET monitorado = FALSE, qtd = 0 WHERE id = ?')->execute([$produto['id']]);

    return ['mensagem' => $produto['nome'] . ' saiu da balanca, ' . $apagadas . ' amostras apagadas'];
}

function apagarCatalogoBalanca(): array
{
    $apagadas = banco()->exec('DELETE FROM amostras');
    $produtos = banco()->exec('UPDATE produtos SET monitorado = FALSE, qtd = 0 WHERE monitorado');
    salvarBalanca(['desconhecidos' => []]);

    return ['mensagem' => $produtos . ' produtos sairam da balanca, ' . $apagadas . ' amostras apagadas'];
}

function calibrarBalanca(array $dados, bool $comFator): array
{
    $campos = [];

    if ($comFator) {
        if (!isset($dados['fator']) || !is_numeric($dados['fator']) || (float) $dados['fator'] == 0.0) {
            falhar('FATOR_INVALIDO', 'Fator de calibracao invalido.', 422);
        }

        $campos['fator'] = round((float) $dados['fator'], 6);
    }

    if (isset($dados['zero_bruto']) && is_numeric($dados['zero_bruto'])) {
        $campos['zero_bruto'] = (int) round((float) $dados['zero_bruto']);
    }

    if (count($campos) === 0) {
        falhar('BALANCA_INVALIDA', 'Nada para salvar.', 422);
    }

    salvarBalanca($campos);

    return [
        'mensagem' => $comFator
            ? 'Calibracao salva no banco (fator ' . $campos['fator'] . ')'
            : 'Zero da balanca salvo no banco',
    ];
}

function sincronizarPrateleira(array $dados): array
{
    $itens = isset($dados['itens']) && is_array($dados['itens']) ? $dados['itens'] : [];
    $sincronizados = 0;

    foreach ($itens as $item) {
        if (!is_array($item)) {
            continue;
        }

        $nome = textoDaBalanca($item, 'nome');
        $produto = $nome !== '' ? produtoPorNome($nome, true) : null;

        if ($produto === null) {
            continue;
        }

        banco()->prepare('UPDATE produtos SET qtd = ? WHERE id = ?')
            ->execute([max(0, inteiroDaBalanca($item, 'qtd', 0)), $produto['id']]);
        $sincronizados++;
    }

    if (isset($dados['desconhecidos'])) {
        salvarBalanca(['desconhecidos' => pesosDaBalanca($dados, 'desconhecidos')]);
    }

    return [
        'sincronizados' => $sincronizados,
        'mensagem'      => $sincronizados . ' produto(s) da prateleira sincronizado(s)',
    ];
}

function visitaNaLoja(): ?array
{
    $sql = 'SELECT * FROM sessoes_compra
            WHERE saida_liberada_em IS NULL AND entrada_confirmada_em IS NOT NULL
            ORDER BY id DESC LIMIT 1 FOR UPDATE';

    $linha = banco()->query($sql)->fetch();

    return $linha ?: null;
}

function clientesNaLoja(): int
{
    return (int) banco()->query('SELECT COUNT(*) FROM sessoes_compra WHERE saida_liberada_em IS NULL AND entrada_confirmada_em IS NOT NULL')->fetchColumn();
}

function colocarNoCarrinho(int $sessaoId, array $produto): void
{
    $consulta = banco()->prepare('UPDATE itens_sessao SET quantidade = quantidade + 1 WHERE sessao_id = ? AND produto_id = ?');
    $consulta->execute([$sessaoId, (int) $produto['id']]);

    if ($consulta->rowCount() === 0) {
        $sql = 'INSERT INTO itens_sessao (sessao_id, produto_id, quantidade, preco_unitario_centavos)
                VALUES (?, ?, 1, ?)';
        banco()->prepare($sql)->execute([$sessaoId, (int) $produto['id'], (int) $produto['preco_centavos']]);
    }
}

function tirarDoCarrinho(int $sessaoId, int $produtoId): bool
{
    $consulta = banco()->prepare('SELECT id, quantidade FROM itens_sessao WHERE sessao_id = ? AND produto_id = ? FOR UPDATE');
    $consulta->execute([$sessaoId, $produtoId]);
    $item = $consulta->fetch();

    if (!$item) {
        return false;
    }

    if ((int) $item['quantidade'] > 1) {
        banco()->prepare('UPDATE itens_sessao SET quantidade = quantidade - 1 WHERE id = ?')->execute([(int) $item['id']]);
    } else {
        banco()->prepare('DELETE FROM itens_sessao WHERE id = ?')->execute([(int) $item['id']]);
    }

    return true;
}

function reabrirPelaPrateleira(int $sessaoId): void
{
    banco()->prepare('UPDATE sessoes_compra SET situacao = ?, encerrada_em = NULL, total_centavos = 0 WHERE id = ?')
        ->execute(['aberta', $sessaoId]);
}

function processarEventoPrateleira(array $dados): array
{
    $nome    = textoDaBalanca($dados, 'produto');
    $acao    = textoDaBalanca($dados, 'evento');
    $produto = $nome !== '' ? produtoPorNome($nome, true) : null;

    if ($produto !== null && isset($dados['qtd']) && is_numeric($dados['qtd'])) {
        banco()->prepare('UPDATE produtos SET qtd = ? WHERE id = ?')
            ->execute([max(0, (int) $dados['qtd']), $produto['id']]);
    }

    $visita = visitaNaLoja();

    $resultado = [
        'sessao_id'       => $visita ? (int) $visita['id'] : null,
        'clientes_na_loja' => clientesNaLoja(),
        'efeito'          => 'nenhum',
    ];

    if ($produto === null || $visita === null || !in_array($acao, ['saiu', 'voltou', 'entrou'], true)) {
        return $resultado;
    }

    $sessaoId  = (int) $visita['id'];
    $produtoId = (int) $produto['id'];

    if ($acao === 'saiu') {
        if ($visita['situacao'] === 'paga') {
            $sql = 'INSERT INTO pendencias (sessao_id, produto_id, descricao, criada_em) VALUES (?, ?, ?, ?)';
            banco()->prepare($sql)->execute([
                $sessaoId,
                $produtoId,
                'Retirou ' . $produto['nome'] . ' depois de pagar',
                agora(),
            ]);

            $resultado['efeito'] = 'pendencia_criada';
            return $resultado;
        }

        if ($visita['situacao'] === 'aguardando_pagamento') {
            reabrirPelaPrateleira($sessaoId);
        }

        colocarNoCarrinho($sessaoId, $produto);
        $resultado['efeito'] = 'entrou_no_carrinho';
        return $resultado;
    }

    if ($visita['situacao'] === 'paga') {
        $sql = 'UPDATE pendencias SET resolvida = TRUE
                WHERE id = (
                    SELECT id FROM pendencias
                    WHERE sessao_id = ? AND produto_id = ? AND NOT resolvida
                    ORDER BY id LIMIT 1
                )';
        $consulta = banco()->prepare($sql);
        $consulta->execute([$sessaoId, $produtoId]);

        if ($consulta->rowCount() > 0) {
            $resultado['efeito'] = 'pendencia_resolvida';
        }

        return $resultado;
    }

    if (tirarDoCarrinho($sessaoId, $produtoId)) {
        if ($visita['situacao'] === 'aguardando_pagamento') {
            reabrirPelaPrateleira($sessaoId);
        }

        $resultado['efeito'] = 'saiu_do_carrinho';
    }

    return $resultado;
}
