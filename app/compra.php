<?php
session_start();

if (!isset($_SESSION['cliente_id'])) {
    header('Location: login.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>MarketAuto - Minha compra</title>
    <link rel="stylesheet" href="assets/css/app.css">
</head>

<body>
    <header class="topo">
        <div class="topo-interno">
            <a class="topo-botao" href="index.php" aria-label="Voltar"><svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 5l-7 7 7 7"/></svg></a>
            <span class="topo-titulo" id="topoTitulo">MINHA COMPRA</span>
            <span class="topo-botao"></span>
        </div>
    </header>

    <main>

        <div class="etapas">
            <span class="etapa feita" id="etapa1"></span>
            <span class="etapa" id="etapa2"></span>
            <span class="etapa" id="etapa3"></span>
            <span class="etapa" id="etapa4"></span>
        </div>

        <section id="passoEntrada" class="oculto">
            <div class="cartao aviso">
                <div class="simbolo ok">&#10003;</div>
                <h1>Porta liberada</h1>
                <h2>QR Code validado. Pode entrar no mercado.</h2>
                <div class="destaque ok">Feche a porta ao passar</div>
            </div>
            <button class="espaco" id="btnEntrei">Entrei, come&ccedil;ar a compra</button>
        </section>

        <section id="passoCompra" class="oculto">
            <h2>Retire o produto da prateleira e ele entra no carrinho sozinho. Produtos fora da prateleira, escaneie o c&oacute;digo.</h2>

            <button class="espaco" id="btnAbrirLeitor">Escanear produto</button>

            <div class="cartao oculto" id="painelLeitor">
                <h3>Leitor de produto</h3>

                <div class="visor" id="visor">
                    <video id="camera" playsinline muted></video>

                    <div class="visor-aviso" id="visorAviso">
                        <svg viewBox="0 0 24 24" width="40" height="40" fill="none"
                             stroke="currentColor" stroke-width="1.6"
                             stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M3 8a2 2 0 0 1 2-2h2.2l1.2-1.8A1 1 0 0 1 9.2 4h5.6a1 1 0 0 1 .8.4L16.8 6H19a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>
                            <circle cx="12" cy="12.5" r="3.4"/>
                        </svg>
                        <p id="visorAvisoTexto">Abrindo a c&acirc;mera...</p>
                    </div>

                    <div class="visor-moldura">
                        <span class="canto canto-se"></span>
                        <span class="canto canto-sd"></span>
                        <span class="canto canto-ie"></span>
                        <span class="canto canto-id"></span>
                    </div>
                </div>

                <p class="estado-leitura" id="estadoLeitura">Centralize o c&oacute;digo do produto.</p>

                <button type="button" class="botao-vazado" id="btnFecharLeitor">Terminei de escanear</button>
            </div>

            <div class="cartao">
                <h3>Produtos em posse</h3>
                <div id="listaItens"></div>
                <p class="estado-leitura ok oculto" id="avisoPrateleira" role="status"></p>
                <div class="total">
                    <span class="total-rotulo">Total</span>
                    <span class="total-valor" id="totalCompra">R$ 0,00</span>
                </div>
            </div>

            <button class="espaco" id="btnEncerrar" disabled>Encerrar compra</button>
            <p class="estado-leitura erro oculto" id="erroCompra" role="alert"></p>
        </section>

        <section id="passoPagamento" class="oculto">
            <h2>Confira os produtos e finalize para liberar a sa&iacute;da.</h2>

            <div class="cartao">
                <h3>Resumo</h3>
                <div id="resumoItens"></div>
                <div class="total">
                    <span class="total-rotulo">Total a pagar</span>
                    <span class="total-valor" id="totalPagamento">R$ 0,00</span>
                </div>
            </div>

            <div class="cartao">
                <h3>Forma de pagamento</h3>
                <div class="opcoes">
                    <button type="button" id="btnPix">Pix</button>
                    <button type="button" id="btnCartao">Cart&atilde;o</button>
                </div>
                <p class="legenda espaco" id="metodoEscolhido">Escolha uma forma de pagamento.</p>
            </div>

            <button class="botao-verde espaco" id="btnPagar" disabled>Pagar</button>
            <button class="botao-vazado espaco" id="btnVoltarCompra">Voltar para a compra</button>
            <p class="estado-leitura erro oculto" id="erroPagamento" role="alert"></p>
        </section>

        <section id="passoFim" class="oculto">
            <div class="cartao aviso">
                <div class="simbolo ok">&#10003;</div>
                <h1 id="tituloFim">Pagamento aprovado</h1>
                <h2 id="textoFim">Nenhum produto pendente.</h2>
                <div class="destaque ok">Leia o QR Code da porta para sair</div>
            </div>
            <a class="botao espaco" href="leitor.php">Ler QR Code da porta</a>
            <button class="botao-vazado espaco" id="btnNovaSessao">Voltar ao painel</button>
        </section>

    </main>

<script src="./vendor/jsqr.min.js"></script>
<script src="assets/js/api.js"></script>
<script>
    (function () {
        "use strict";

        var METODOS = { pix: "Pix", cartao: "Cartão" };
        var ICONE_MENOS = '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M5 12h14"/></svg>';
        var ICONE_MAIS = '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14"/><path d="M5 12h14"/></svg>';
        var ICONE_LIXEIRA = '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7h16"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M6 7l1 12a2 2 0 0 0 2 2h6a2 2 0 0 0 2-2l1-12"/><path d="M9 7V4h6v3"/></svg>';

        var sessao = null;
        var metodo = null;
        var ocupado = false;
        var versao = 0;
        var passoAtual = 0;
        var esperaAviso = null;
        var INTERVALO_CARRINHO = 2000;
        var TEMPO_AVISO = 5000;

        var el = {
            passoEntrada:    document.getElementById("passoEntrada"),
            passoCompra:     document.getElementById("passoCompra"),
            passoPagamento:  document.getElementById("passoPagamento"),
            passoFim:        document.getElementById("passoFim"),
            listaItens:      document.getElementById("listaItens"),
            resumoItens:     document.getElementById("resumoItens"),
            totalCompra:     document.getElementById("totalCompra"),
            totalPagamento:  document.getElementById("totalPagamento"),
            btnEncerrar:     document.getElementById("btnEncerrar"),
            btnPagar:        document.getElementById("btnPagar"),
            metodoEscolhido: document.getElementById("metodoEscolhido"),
            tituloFim:       document.getElementById("tituloFim"),
            textoFim:        document.getElementById("textoFim"),
            erroCompra:      document.getElementById("erroCompra"),
            erroPagamento:   document.getElementById("erroPagamento"),
            painelLeitor:    document.getElementById("painelLeitor"),
            btnAbrirLeitor:  document.getElementById("btnAbrirLeitor"),
            visor:           document.getElementById("visor"),
            video:           document.getElementById("camera"),
            visorAvisoTexto: document.getElementById("visorAvisoTexto"),
            estadoLeitura:   document.getElementById("estadoLeitura"),
            avisoPrateleira: document.getElementById("avisoPrateleira"),
            etapas: [
                document.getElementById("etapa1"),
                document.getElementById("etapa2"),
                document.getElementById("etapa3"),
                document.getElementById("etapa4")
            ]
        };

        function mostrarErro(alvo, mensagem) {
            alvo.textContent = mensagem;
            alvo.classList.remove("oculto");
        }

        function falhou(erro, mostrar) {
            if (erro.status === 401) {
                window.location.replace("login.php");
                return;
            }

            if (erro.codigo === "SEM_SESSAO") {
                window.location.replace("index.php");
                return;
            }

            mostrar(erro.message);
        }

        function atualizar(novaSessao) {
            sessao = novaSessao;
            versao++;
            desenharCompra();
        }

        function alterarQuantidade(acao, produtoId) {
            if (ocupado) { return; }

            ocupado = true;
            el.erroCompra.classList.add("oculto");

            chamarApi(acao, { produto_id: produtoId }).then(function (dados) {
                atualizar(dados.sessao);
            }).catch(function (erro) {
                falhou(erro, function (mensagem) { mostrarErro(el.erroCompra, mensagem); });
            }).then(function () {
                ocupado = false;
            });
        }

        function criarBotaoQuantidade(icone, rotulo, acao, produtoId) {
            var botao = document.createElement("button");
            botao.type = "button";
            botao.className = "quantidade-botao";
            botao.innerHTML = icone;
            botao.setAttribute("aria-label", rotulo);
            botao.addEventListener("click", function () {
                alterarQuantidade(acao, produtoId);
            });
            return botao;
        }

        function criarControleQuantidade(linha) {
            var controle = document.createElement("div");
            controle.className = "quantidade";
            controle.setAttribute("role", "group");
            controle.setAttribute("aria-label", "Quantidade de " + linha.nome);

            var valor = document.createElement("span");
            valor.className = "quantidade-valor";
            valor.textContent = linha.quantidade;

            controle.appendChild(linha.quantidade > 1
                ? criarBotaoQuantidade(ICONE_MENOS, "Diminuir " + linha.nome, "devolver", linha.produto_id)
                : criarBotaoQuantidade(ICONE_LIXEIRA, "Remover " + linha.nome, "devolver", linha.produto_id));
            controle.appendChild(valor);
            controle.appendChild(criarBotaoQuantidade(ICONE_MAIS, "Aumentar " + linha.nome, "adicionar", linha.produto_id));

            return controle;
        }

        function desenharCompra() {
            el.listaItens.innerHTML = "";

            if (sessao.itens.length === 0) {
                var vazio = document.createElement("p");
                vazio.className = "vazio";
                vazio.textContent = "Nenhum produto ainda.";
                el.listaItens.appendChild(vazio);
            } else {
                sessao.itens.forEach(function (linha) {
                    var item = document.createElement("div");
                    item.className = "item";

                    var esquerda = document.createElement("div");
                    var nome = document.createElement("div");
                    nome.className = "item-nome";
                    nome.textContent = linha.nome;
                    var info = document.createElement("div");
                    info.className = "item-info";
                    info.textContent = linha.preco + " cada";
                    esquerda.appendChild(nome);
                    esquerda.appendChild(info);

                    if (linha.monitorado) {
                        var origem = document.createElement("div");
                        origem.className = "item-info";
                        origem.textContent = linha.quantidade + (linha.quantidade === 1 ? " unidade" : " unidades")
                            + " retirada" + (linha.quantidade === 1 ? "" : "s") + " da prateleira";
                        esquerda.appendChild(origem);
                    } else {
                        esquerda.appendChild(criarControleQuantidade(linha));
                    }

                    var valor = document.createElement("span");
                    valor.className = "item-valor";
                    valor.textContent = linha.subtotal;

                    item.appendChild(esquerda);
                    item.appendChild(valor);
                    el.listaItens.appendChild(item);
                });
            }

            el.totalCompra.textContent = sessao.total;
            el.btnEncerrar.textContent = sessao.itens.length === 0 ? "Sair sem comprar" : "Encerrar compra";
            el.btnEncerrar.disabled = false;
        }

        function desenharResumo() {
            el.resumoItens.innerHTML = "";

            sessao.itens.forEach(function (linha) {
                var item = document.createElement("div");
                item.className = "item";

                var esquerda = document.createElement("div");
                var nome = document.createElement("div");
                nome.className = "item-nome";
                nome.textContent = linha.nome;
                var info = document.createElement("div");
                info.className = "item-info";
                info.textContent = "Quantidade: " + linha.quantidade;
                esquerda.appendChild(nome);
                esquerda.appendChild(info);

                var valor = document.createElement("span");
                valor.className = "item-valor";
                valor.textContent = linha.subtotal;

                item.appendChild(esquerda);
                item.appendChild(valor);
                el.resumoItens.appendChild(item);
            });

            el.totalPagamento.textContent = sessao.total;
        }

        var fluxo = null;
        var quadro = null;
        var lendo = false;
        var ultimoCodigo = null;
        var ultimoInstante = 0;
        var ESPERA_REPETICAO = 2500;
        var LADO_ANALISE = 360;

        var tela = document.createElement("canvas");
        var pincel = tela.getContext("2d", { willReadFrequently: true });

        function dizer(texto, classe) {
            el.estadoLeitura.textContent = texto;
            el.estadoLeitura.className = "estado-leitura" + (classe ? " " + classe : "");
        }

        function abrirLeitor() {
            el.painelLeitor.classList.remove("oculto");
            el.btnAbrirLeitor.classList.add("oculto");
            el.painelLeitor.scrollIntoView({ block: "start" });

            if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                var motivo = window.isSecureContext
                    ? "Câmera indisponível neste navegador."
                    : "A câmera só funciona com o site em HTTPS.";
                el.visorAvisoTexto.textContent = motivo;
                dizer(motivo, "erro");
                return;
            }

            navigator.mediaDevices.getUserMedia({
                video: { facingMode: { ideal: "environment" } },
                audio: false
            })
            .then(function (stream) {
                fluxo = stream;
                el.video.srcObject = stream;
                return el.video.play();
            })
            .then(function () {
                el.visor.classList.add("lendo");
                lendo = true;
                dizer("Centralize o código do produto.");
                quadro = requestAnimationFrame(procurar);
            })
            .catch(function (erro) {
                var motivo = "Não foi possível abrir a câmera.";
                if (erro && erro.name === "NotAllowedError") {
                    motivo = "Permissão de câmera negada.";
                } else if (erro && erro.name === "NotFoundError") {
                    motivo = "Nenhuma câmera encontrada.";
                }
                el.visorAvisoTexto.textContent = motivo;
                dizer(motivo, "erro");
            });
        }

        function fecharLeitor() {
            lendo = false;
            if (quadro) { cancelAnimationFrame(quadro); quadro = null; }
            if (fluxo) {
                fluxo.getTracks().forEach(function (faixa) { faixa.stop(); });
                fluxo = null;
            }
            el.visor.classList.remove("lendo");
            el.painelLeitor.classList.add("oculto");
            el.btnAbrirLeitor.classList.remove("oculto");
            dizer("Centralize o código do produto.");
        }

        function procurar() {
            if (!lendo) { return; }

            if (el.video.readyState === el.video.HAVE_ENOUGH_DATA) {
                var largura = el.video.videoWidth;
                var altura = el.video.videoHeight;
                var lado = Math.min(largura, altura);

                tela.width = LADO_ANALISE;
                tela.height = LADO_ANALISE;
                pincel.drawImage(
                    el.video,
                    (largura - lado) / 2, (altura - lado) / 2, lado, lado,
                    0, 0, LADO_ANALISE, LADO_ANALISE
                );

                var imagem = pincel.getImageData(0, 0, LADO_ANALISE, LADO_ANALISE);
                var codigo = window.jsQR(imagem.data, imagem.width, imagem.height, {
                    inversionAttempts: "dontInvert"
                });

                if (codigo && codigo.data) {
                    registrarLeitura(codigo.data.trim());
                }
            }

            quadro = requestAnimationFrame(procurar);
        }

        function registrarLeitura(texto) {
            var agora = Date.now();

            if (ocupado || (texto === ultimoCodigo && agora - ultimoInstante < ESPERA_REPETICAO)) {
                return;
            }

            ultimoCodigo = texto;
            ultimoInstante = agora;
            ocupado = true;

            chamarApi("escanear", { codigo: texto }).then(function (dados) {
                atualizar(dados.sessao);
                dizer(dados.produto.nome + " adicionado.", "ok");
            }).catch(function (erro) {
                falhou(erro, function (mensagem) { dizer(mensagem, "erro"); });
            }).then(function () {
                ultimoInstante = Date.now();
                ocupado = false;
            });
        }

        var TITULOS = ["ENTRADA", "MINHA COMPRA", "PAGAMENTO", "CONCLUÍDO"];

        function assinar(alvo) {
            return alvo.situacao + "|" + alvo.itens.map(function (linha) {
                return linha.produto_id + ":" + linha.quantidade;
            }).join(",");
        }

        function descreverMudanca(antes, depois) {
            var anteriores = {};
            var frases = [];

            antes.itens.forEach(function (linha) {
                anteriores[linha.produto_id] = linha;
            });

            depois.itens.forEach(function (linha) {
                var antiga = anteriores[linha.produto_id];
                var quantidadeAntes = antiga ? antiga.quantidade : 0;

                if (linha.quantidade > quantidadeAntes) {
                    frases.push(linha.nome + " entrou no carrinho");
                } else if (linha.quantidade < quantidadeAntes) {
                    frases.push(linha.nome + " saiu do carrinho");
                }

                delete anteriores[linha.produto_id];
            });

            Object.keys(anteriores).forEach(function (chave) {
                frases.push(anteriores[chave].nome + " saiu do carrinho");
            });

            return frases.join(". ");
        }

        function avisar(texto) {
            if (!texto) { return; }

            el.avisoPrateleira.textContent = texto + ".";
            el.avisoPrateleira.classList.remove("oculto");
            clearTimeout(esperaAviso);
            esperaAviso = setTimeout(function () {
                el.avisoPrateleira.classList.add("oculto");
            }, TEMPO_AVISO);
        }

        function acompanharCarrinho() {
            if (passoAtual === 4 || ocupado || document.hidden || !sessao) {
                setTimeout(acompanharCarrinho, INTERVALO_CARRINHO);
                return;
            }

            var marca = versao;

            chamarApi("carrinho").then(function (dados) {
                var nova = dados.sessao;

                if (marca !== versao || passoAtual === 4 || assinar(nova) === assinar(sessao)) {
                    return;
                }

                var mudanca = descreverMudanca(sessao, nova);
                sessao = nova;
                versao++;

                if (nova.situacao === "aberta") {
                    desenharCompra();

                    if (passoAtual === 3) {
                        mostrarPasso(2);
                        mudanca = "A compra foi reaberta pela prateleira. " + mudanca;
                    }
                } else {
                    desenharResumo();
                }

                avisar(mudanca);
            }).catch(function (erro) {
                if (erro.status === 401 || erro.codigo === "SEM_SESSAO") {
                    falhou(erro, function () { });
                }
            }).then(function () {
                setTimeout(acompanharCarrinho, INTERVALO_CARRINHO);
            });
        }

        function mostrarPasso(numero) {
            passoAtual = numero;
            document.getElementById("topoTitulo").textContent = TITULOS[numero - 1];

            if (numero !== 2 && lendo) { fecharLeitor(); }

            el.passoEntrada.classList.add("oculto");
            el.passoCompra.classList.add("oculto");
            el.passoPagamento.classList.add("oculto");
            el.passoFim.classList.add("oculto");

            if (numero === 1) { el.passoEntrada.classList.remove("oculto"); }
            if (numero === 2) { el.passoCompra.classList.remove("oculto"); }
            if (numero === 3) { el.passoPagamento.classList.remove("oculto"); }
            if (numero === 4) { el.passoFim.classList.remove("oculto"); }

            el.etapas.forEach(function (etapa, indice) {
                if (indice < numero) {
                    etapa.classList.add("feita");
                } else {
                    etapa.classList.remove("feita");
                }
            });

            window.scrollTo(0, 0);
        }

        function concluir(titulo, texto) {
            el.tituloFim.textContent = titulo;
            el.textoFim.textContent = texto;
            mostrarPasso(4);
        }

        function escolherMetodo(chave, botao) {
            metodo = chave;
            document.getElementById("btnPix").classList.remove("selecionado");
            document.getElementById("btnCartao").classList.remove("selecionado");
            botao.classList.add("selecionado");
            el.metodoEscolhido.textContent = "Forma escolhida: " + METODOS[chave] + ".";
            el.btnPagar.disabled = false;
        }

        document.getElementById("btnEntrei").addEventListener("click", function () {
            history.replaceState(null, "", window.location.pathname);
            mostrarPasso(2);
        });

        el.btnAbrirLeitor.addEventListener("click", abrirLeitor);
        document.getElementById("btnFecharLeitor").addEventListener("click", fecharLeitor);

        el.btnEncerrar.addEventListener("click", function () {
            if (ocupado) { return; }

            if (sessao && sessao.itens.length === 0) {
                fecharLeitor();
                window.location.href = "leitor.php";
                return;
            }

            ocupado = true;
            el.btnEncerrar.disabled = true;
            el.erroCompra.classList.add("oculto");
            fecharLeitor();

            chamarApi("encerrar", {}).then(function (dados) {
                sessao = dados.sessao;
                versao++;
                desenharResumo();
                mostrarPasso(3);
            }).catch(function (erro) {
                falhou(erro, function (mensagem) { mostrarErro(el.erroCompra, mensagem); });
            }).then(function () {
                ocupado = false;
                el.btnEncerrar.disabled = false;
            });
        });

        document.getElementById("btnVoltarCompra").addEventListener("click", function () {
            el.erroPagamento.classList.add("oculto");

            chamarApi("reabrir", {}).then(function (dados) {
                atualizar(dados.sessao);
                mostrarPasso(2);
            }).catch(function (erro) {
                falhou(erro, function (mensagem) { mostrarErro(el.erroPagamento, mensagem); });
            });
        });

        document.getElementById("btnPix").addEventListener("click", function () {
            escolherMetodo("pix", this);
        });

        document.getElementById("btnCartao").addEventListener("click", function () {
            escolherMetodo("cartao", this);
        });

        el.btnPagar.addEventListener("click", function () {
            el.btnPagar.disabled = true;
            el.erroPagamento.classList.add("oculto");

            chamarApi("pagar", { metodo: metodo }).then(function (dados) {
                sessao = dados.sessao;
                versao++;
                concluir(
                    "Pagamento aprovado",
                    "Pagamento de " + sessao.total + " por " + METODOS[metodo] + ". Nenhum produto pendente."
                );
            }).catch(function (erro) {
                el.btnPagar.disabled = false;
                falhou(erro, function (mensagem) { mostrarErro(el.erroPagamento, mensagem); });
            });
        });

        document.getElementById("btnNovaSessao").addEventListener("click", function () {
            window.location.href = "index.php";
        });

        window.addEventListener("pagehide", fecharLeitor);

        chamarApi("carrinho").then(function (dados) {
            sessao = dados.sessao;
            versao++;

            if (sessao.situacao === "aguardando_pagamento") {
                desenharResumo();
                mostrarPasso(3);
                return;
            }

            desenharCompra();
            mostrarPasso(new URLSearchParams(window.location.search).has("entrada") ? 1 : 2);
        }).catch(function (erro) {
            falhou(erro, function (mensagem) {
                mostrarPasso(2);
                mostrarErro(el.erroCompra, mensagem);
            });
        }).then(function () {
            setTimeout(acompanharCarrinho, INTERVALO_CARRINHO);
        });

    })();
</script>
</body>

</html>
