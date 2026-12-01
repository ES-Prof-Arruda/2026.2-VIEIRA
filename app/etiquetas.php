<?php
require_once __DIR__ . '/api/db.php';
require_once __DIR__ . '/api/resposta.php';

$produtos = banco()->query('SELECT codigo, nome, preco_centavos, qtd
                            FROM produtos WHERE ativo AND NOT monitorado ORDER BY codigo')->fetchAll();

function texto(string $valor): string
{
    return htmlspecialchars($valor, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>MarketAuto - Etiquetas</title>
    <link rel="stylesheet" href="assets/css/app.css">
</head>

<body>
    <header class="topo">
        <div class="topo-interno">
            <span class="topo-botao"></span>
            <span class="topo-titulo">ETIQUETAS</span>
            <button type="button" class="topo-botao" id="btnImprimir" aria-label="Imprimir"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 9V4h10v5"/><path d="M7 17H5a2 2 0 0 1-2-2v-4a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v4a2 2 0 0 1-2 2h-2"/><path d="M7 14h10v6H7z"/></svg></button>
        </div>
    </header>

    <main class="etiquetas">
        <h1>Etiquetas dos produtos</h1>
        <h2>Leia o QR Code com o leitor da compra para colocar o produto no carrinho.</h2>

        <?php if (count($produtos) === 0): ?>
            <p class="vazio">Nenhum produto ativo no banco.</p>
        <?php endif; ?>

        <div class="grade-etiquetas">
            <?php foreach ($produtos as $produto): ?>
                <div class="etiqueta">
                    <div class="etiqueta-qr" data-codigo="<?= texto($produto['codigo']) ?>"></div>
                    <div class="etiqueta-nome"><?= texto($produto['nome']) ?></div>
                    <div class="etiqueta-preco"><?= texto(moeda((int) $produto['preco_centavos'])) ?></div>
                    <div class="legenda"><?= texto($produto['codigo']) ?> &middot; Qtd <?= (int) $produto['qtd'] ?></div>
                </div>
            <?php endforeach; ?>
        </div>
    </main>

<script src="vendor/qrcode.min.js"></script>
<script>
    (function () {
        "use strict";

        document.querySelectorAll(".etiqueta-qr").forEach(function (caixa) {
            new QRCode(caixa, {
                text: caixa.getAttribute("data-codigo"),
                width: 200,
                height: 200,
                colorDark: "#1F2024",
                colorLight: "#FFFFFF",
                correctLevel: QRCode.CorrectLevel.M
            });
        });

        document.getElementById("btnImprimir").addEventListener("click", function () {
            window.print();
        });
    })();
</script>
</body>

</html>
