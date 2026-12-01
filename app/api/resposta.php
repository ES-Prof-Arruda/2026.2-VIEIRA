<?php

function responder(array $dados, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($dados, JSON_UNESCAPED_UNICODE);
    exit;
}

function sucesso(array $dados = []): void
{
    responder(array_merge(['ok' => true], $dados));
}

function falhar(string $codigo, string $mensagem, int $status = 400): void
{
    responder(['ok' => false, 'codigo' => $codigo, 'erro' => $mensagem], $status);
}

function corpoJson(): array
{
    $bruto = file_get_contents('php://input');

    if ($bruto === '' || $bruto === false) {
        return [];
    }

    $dados = json_decode($bruto, true);

    if (!is_array($dados)) {
        falhar('JSON_INVALIDO', 'O corpo da requisicao nao e um JSON valido.', 400);
    }

    return $dados;
}

function campo(array $dados, string $nome): string
{
    $valor = isset($dados[$nome]) ? trim((string) $dados[$nome]) : '';

    if ($valor === '') {
        falhar('CAMPO_OBRIGATORIO', 'O campo "' . $nome . '" e obrigatorio.', 422);
    }

    return $valor;
}

function exigirMetodo(string $metodo): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== $metodo) {
        falhar('METODO_INVALIDO', 'Esta acao aceita apenas ' . $metodo . '.', 405);
    }
}

function clienteLogado(): ?int
{
    return isset($_SESSION['cliente_id']) ? (int) $_SESSION['cliente_id'] : null;
}

function exigirLogin(): int
{
    $id = clienteLogado();

    if ($id === null) {
        falhar('NAO_AUTENTICADO', 'Faca login para continuar.', 401);
    }

    return $id;
}

function moeda(int $centavos): string
{
    return 'R$ ' . number_format($centavos / 100, 2, ',', '.');
}

function registrarEvento(?int $sessaoId, string $tipo, array $dados = []): void
{
    $sql = 'INSERT INTO eventos (sessao_id, tipo, dados, criado_em) VALUES (?, ?, ?, ?)';
    banco()->prepare($sql)->execute([
        $sessaoId,
        $tipo,
        $dados ? json_encode($dados, JSON_UNESCAPED_UNICODE) : null,
        agora(),
    ]);
}
