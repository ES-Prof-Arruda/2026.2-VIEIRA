<?php
session_start();

if (!isset($_SESSION['cliente_id'])) {
    header('Location: ./login.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>MarketAuto - Painel</title>
    <link rel="stylesheet" href="assets/css/app.css">
</head>

<body>
    <header class="topo">
        <div class="topo-interno">
            <span class="topo-botao"></span>
            <span class="topo-titulo" id="topoTitulo">PAINEL</span>
            <a class="topo-botao" href="login.php" id="btnSair" aria-label="Sair"><svg viewBox="0 0 24 24" width="22" height="22"
                    fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
                    aria-hidden="true">
                    <path d="M10 5H6a2 2 0 0 0-2 2v10a2 2 0 0 0 2 2h4" />
                    <path d="M20 12H10" />
                    <path d="M17 9l3 3-3 3" />
                </svg></a>
        </div>
    </header>

    <main>
        <h1 id="saudacao">Bem-vindo</h1>
        <h2>Tudo certo com a sua conta.</h2>

        <section class="cartao cartao-roxo">
            <h3>Entrar no mercado</h3>
            <p class="legenda">
                Leia o QR Code exibido na porta para liberar a entrada.
            </p>
            <a class="botao espaco" href="leitor.php" id="btnMercado">Ler QR Code</a>
            <div class="situacao" id="situacaoCompraAgora">Carregando...</div>
        </section>

        <section class="cartao">
            <h3>Suas &uacute;ltimas compras</h3>
            <table>
                <thead>
                    <tr>
                        <th>Pedido</th>
                        <th>Data</th>
                        <th>Valor</th>
                        <th>A&ccedil;&otilde;es</th>
                    </tr>
                </thead>
                <tbody id="ultimasCompras"></tbody>
            </table>
            <p class="vazio oculto" id="semCompras">Voc&ecirc; ainda n&atilde;o fez nenhuma compra.</p>
        </section>
    </main>

    <dialog class="modal" id="modalCompra" aria-labelledby="modalTitulo">
        <div class="modal-topo">
            <h3 id="modalTitulo">Pedido</h3>
            <button type="button" class="modal-fechar" id="btnFecharModal" aria-label="Fechar"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 6l12 12"/><path d="M18 6L6 18"/></svg></button>
        </div>
        <div class="modal-corpo" id="modalCorpo"></div>
    </dialog>

<script src="assets/js/api.js"></script>
<script>
        (function () {
            "use strict";

            var SETA = '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 6l6 6-6 6"/></svg>';
            var SITUACOES = { paga: "Paga", aguardando_pagamento: "Aguardando pagamento", aberta: "Em andamento" };
            var METODOS = { pix: "Pix", cartao: "Cartão" };

            var el = {
                saudacao: document.getElementById("saudacao"),
                mercado: document.getElementById("btnMercado"),
                situacao: document.getElementById("situacaoCompraAgora"),
                compras: document.getElementById("ultimasCompras"),
                semCompras: document.getElementById("semCompras"),
                sair: document.getElementById("btnSair"),
                modal: document.getElementById("modalCompra"),
                modalTitulo: document.getElementById("modalTitulo"),
                modalCorpo: document.getElementById("modalCorpo"),
                fecharModal: document.getElementById("btnFecharModal")
            };

            var detalhesGuardados = {};
            var pedidoAberto = null;
            var origemModal = null;

            function criar(tag, classe, texto) {
                var no = document.createElement(tag);
                if (classe) { no.className = classe; }
                if (texto !== undefined && texto !== null) { no.textContent = texto; }
                return no;
            }

            function formatarData(valor) {
                var partes = /^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/.exec(valor || "");
                return partes
                    ? partes[3] + "/" + partes[2] + "/" + partes[1] + " às " + partes[4] + ":" + partes[5]
                    : "—";
            }

            function linhaDado(lista, rotulo, valor) {
                lista.appendChild(criar("dt", null, rotulo));
                lista.appendChild(criar("dd", null, valor));
            }

            function desenharDetalhes(compra) {
                var corpo = el.modalCorpo;
                corpo.textContent = "";

                corpo.appendChild(criar(
                    "span",
                    "selo " + (compra.situacao === "paga" ? "ok" : "pendente"),
                    SITUACOES[compra.situacao] || compra.situacao
                ));

                var dados = criar("dl", "dados");
                linhaDado(dados, "Entrada", formatarData(compra.aberta_em));
                linhaDado(dados, "Encerrada", formatarData(compra.encerrada_em));
                linhaDado(dados, "Pagamento", formatarData(compra.paga_em));
                linhaDado(dados, "Forma de pagamento", METODOS[compra.metodo_pagamento] || "—");
                linhaDado(dados, "Saída liberada", compra.saida_liberada ? "Sim" : "Não");
                corpo.appendChild(dados);

                var produtos = criar("div", "modal-secao");
                produtos.appendChild(criar("h4", null, "Produtos"));

                if (compra.itens.length === 0) {
                    produtos.appendChild(criar("p", "vazio", "Nenhum produto nesta compra."));
                }

                compra.itens.forEach(function (linha) {
                    var item = criar("div", "item");
                    var esquerda = criar("div");
                    esquerda.appendChild(criar("div", "item-nome", linha.nome));
                    esquerda.appendChild(criar("div", "item-info", linha.quantidade + " x " + linha.preco));
                    item.appendChild(esquerda);
                    item.appendChild(criar("span", "item-valor", linha.subtotal));
                    produtos.appendChild(item);
                });

                var total = criar("div", "total");
                total.appendChild(criar(
                    "span",
                    "total-rotulo",
                    "Total (" + compra.quantidade_itens + (compra.quantidade_itens === 1 ? " item)" : " itens)")
                ));
                total.appendChild(criar("span", "total-valor", compra.total));
                produtos.appendChild(total);
                corpo.appendChild(produtos);

                if (compra.pendencias.length > 0) {
                    var pendencias = criar("div", "modal-secao");
                    pendencias.appendChild(criar("h4", null, "Pendências"));
                    compra.pendencias.forEach(function (pendencia) {
                        pendencias.appendChild(criar("div", "situacao ativa", pendencia.descricao));
                    });
                    corpo.appendChild(pendencias);
                }
            }

            function abrirDetalhes(id, botao) {
                pedidoAberto = id;
                origemModal = botao;
                el.modalTitulo.textContent = "Pedido " + id;
                el.modalCorpo.textContent = "";
                el.modalCorpo.appendChild(criar("p", "vazio", "Carregando..."));

                if (!el.modal.open) { el.modal.showModal(); }

                var busca = detalhesGuardados[id]
                    ? Promise.resolve({ compra: detalhesGuardados[id] })
                    : chamarApi("compra&id=" + encodeURIComponent(id));

                busca.then(function (dados) {
                    if (dados.compra.situacao === "paga") {
                        detalhesGuardados[id] = dados.compra;
                    }

                    if (pedidoAberto === id) {
                        desenharDetalhes(dados.compra);
                    }
                }).catch(function (erro) {
                    if (erro.status === 401) {
                        irParaLogin();
                        return;
                    }

                    if (pedidoAberto === id) {
                        el.modalCorpo.textContent = "";
                        el.modalCorpo.appendChild(criar("p", "estado-leitura erro", erro.message));
                    }
                });
            }

            el.fecharModal.addEventListener("click", function () {
                el.modal.close();
            });

            el.modal.addEventListener("click", function (evento) {
                if (evento.target === el.modal) {
                    el.modal.close();
                }
            });

            el.modal.addEventListener("close", function () {
                pedidoAberto = null;

                if (origemModal) {
                    origemModal.focus();
                    origemModal = null;
                }
            });

            function mostrarCompraAgora(compra, aguardandoSaida) {
                if (!compra && aguardandoSaida) {
                    el.mercado.textContent = "Ler QR Code para sair";
                    el.situacao.className = "situacao ativa";
                    el.situacao.textContent = "Compra paga. Leia o QR Code da porta para sair.";
                    return;
                }

                if (!compra) {
                    el.situacao.className = "situacao";
                    el.situacao.textContent = "Nenhuma compra em andamento.";
                    return;
                }

                el.mercado.href = "compra.php";
                el.mercado.textContent = "Continuar compra";
                el.situacao.className = "situacao ativa";
                el.situacao.textContent = compra.situacao === "aguardando_pagamento"
                    ? "Sua compra de " + compra.total + " está aguardando pagamento."
                    : "Você tem uma compra em andamento.";
            }

            function mostrarCompras(compras) {
                el.compras.textContent = "";
                el.semCompras.classList.toggle("oculto", compras.length > 0);

                compras.forEach(function (compra) {
                    var linha = document.createElement("tr");

                    [compra.id, compra.data, compra.total].forEach(function (texto) {
                        var celula = document.createElement("td");
                        celula.textContent = texto;
                        linha.appendChild(celula);
                    });

                    var acoes = document.createElement("td");
                    var detalhes = document.createElement("button");
                    detalhes.type = "button";
                    detalhes.className = "acao-linha";
                    detalhes.setAttribute("aria-label", "Ver detalhes do pedido " + compra.id);
                    detalhes.innerHTML = SETA;
                    detalhes.addEventListener("click", function () {
                        abrirDetalhes(compra.id, detalhes);
                    });
                    acoes.appendChild(detalhes);
                    linha.appendChild(acoes);

                    el.compras.appendChild(linha);
                });
            }

            function irParaLogin() {
                window.location.replace("login.php");
            }

            el.sair.addEventListener("click", function (evento) {
                evento.preventDefault();
                chamarApi("logout", {}).then(irParaLogin, irParaLogin);
            });

            chamarApi("painel").then(function (dados) {
                el.saudacao.textContent = "Bem-vindo, " + dados.cliente.nome.split(" ")[0];
                mostrarCompraAgora(dados.compra_aberta, dados.aguardando_saida);
                mostrarCompras(dados.ultimas_compras);
            }).catch(function (erro) {
                if (erro.status === 401) {
                    irParaLogin();
                    return;
                }

                el.situacao.className = "situacao";
                el.situacao.textContent = erro.message;
            });
        })();
</script>
</body>

</html>
