<?php
session_start();

if (!isset($_SESSION['cliente_id'])) {
    $token = isset($_GET['t']) && is_string($_GET['t']) && preg_match('/^[0-9a-f]{32}$/', $_GET['t']) ? $_GET['t'] : '';
    header('Location: ' . ($token !== '' ? 'login.php?t=' . $token : 'login.php'));
    exit;
}
?>
<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>MarketAuto - Ler QR Code</title>
    <link rel="stylesheet" href="assets/css/app.css">
</head>

<body>
    <header class="topo">
        <div class="topo-interno">
            <a class="topo-botao" href="index.php" aria-label="Voltar"><svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 5l-7 7 7 7"/></svg></a>
            <span class="topo-titulo" id="topoTitulo">LER QR CODE</span>
            <span class="topo-botao"></span>
        </div>
    </header>

    <main>

        <section id="telaLeitor">
            <h2>Aponte a c&acirc;mera para o c&oacute;digo exibido na porta do mercado.</h2>

            <div class="visor" id="visor">
                <video id="camera" playsinline muted></video>

                <div class="visor-aviso" id="visorAviso">
                    <svg viewBox="0 0 24 24" width="40" height="40" fill="none"
                         stroke="currentColor" stroke-width="1.6"
                         stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M3 8a2 2 0 0 1 2-2h2.2l1.2-1.8A1 1 0 0 1 9.2 4h5.6a1 1 0 0 1 .8.4L16.8 6H19a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>
                        <circle cx="12" cy="12.5" r="3.4"/>
                    </svg>
                    <p id="visorAvisoTexto">A c&acirc;mera aparece aqui.</p>
                </div>

                <div class="visor-moldura">
                    <span class="canto canto-se"></span>
                    <span class="canto canto-sd"></span>
                    <span class="canto canto-ie"></span>
                    <span class="canto canto-id"></span>
                </div>
            </div>

            <p class="estado-leitura" id="estadoLeitura">
                Toque em <strong>Ativar c&acirc;mera</strong> para come&ccedil;ar.
            </p>

            <button type="button" id="btnAtivar">Ativar c&acirc;mera</button>
            <a class="botao botao-vazado espaco" href="index.php">Cancelar</a>
        </section>

        <section id="telaSucesso" class="oculto">
            <div class="cartao aviso">
                <div class="simbolo ok" id="simboloResultado">&#10003;</div>
                <h1 id="tituloResultado">QR Code validado</h1>
                <h2 id="textoSucesso">Liberando a porta...</h2>
                <div class="destaque ok" id="destaqueSucesso">Pode entrar</div>
            </div>
            <a class="botao espaco oculto" href="compra.php" id="btnIrCompra">Ir para a compra</a>
            <a class="botao espaco oculto" href="index.php" id="btnVoltarInicio">Voltar ao in&iacute;cio</a>
        </section>

    </main>

<script src="./vendor/jsqr.min.js"></script>
<script src="assets/js/api.js"></script>
<script>
    (function () {
        "use strict";

        var PROXIMA_TELA = "compra.php?entrada=1";
        var INTERVALO_PORTA = 1000;
        var FORMATO_TOKEN = /^[0-9a-f]{32}$/;

        var el = {
            telaLeitor:  document.getElementById("telaLeitor"),
            telaSucesso: document.getElementById("telaSucesso"),
            textoSucesso: document.getElementById("textoSucesso"),
            destaqueSucesso: document.getElementById("destaqueSucesso"),
            simboloResultado: document.getElementById("simboloResultado"),
            tituloResultado: document.getElementById("tituloResultado"),
            btnIrCompra: document.getElementById("btnIrCompra"),
            btnVoltarInicio: document.getElementById("btnVoltarInicio"),
            visor:       document.getElementById("visor"),
            video:       document.getElementById("camera"),
            aviso:       document.getElementById("visorAviso"),
            avisoTexto:  document.getElementById("visorAvisoTexto"),
            estado:      document.getElementById("estadoLeitura"),
            btnAtivar:   document.getElementById("btnAtivar")
        };

        var fluxo = null;
        var quadro = null;
        var lendo = false;
        var tela = document.createElement("canvas");
        var pincel = tela.getContext("2d", { willReadFrequently: true });

        var LADO_ANALISE = 360;
        var cameraDisponivel = !!(navigator.mediaDevices && navigator.mediaDevices.getUserMedia);

        function dizer(texto, classe) {
            el.estado.textContent = texto;
            el.estado.className = "estado-leitura" + (classe ? " " + classe : "");
        }

        function ativarCamera() {

            el.btnAtivar.disabled = true;
            dizer("Pedindo acesso à câmera...");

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
                el.btnAtivar.classList.add("oculto");
                lendo = true;
                dizer("Centralize o QR Code dentro da moldura.");
                quadro = requestAnimationFrame(procurar);
            })
            .catch(function (erro) {
                el.btnAtivar.disabled = false;
                if (erro && erro.name === "NotAllowedError") {
                    semCamera("Permissão de câmera negada.");
                } else if (erro && erro.name === "NotFoundError") {
                    semCamera("Nenhuma câmera encontrada no aparelho.");
                } else {
                    semCamera("Não foi possível abrir a câmera.");
                }
            });
        }

        function semCamera(motivo) {
            el.avisoTexto.textContent = motivo;
            dizer(motivo , "erro");
        }

        function desligarCamera() {
            lendo = false;
            if (quadro) { cancelAnimationFrame(quadro); quadro = null; }
            if (fluxo) {
                fluxo.getTracks().forEach(function (faixa) { faixa.stop(); });
                fluxo = null;
            }
            el.visor.classList.remove("lendo");
        }

        function extrairToken(conteudo) {
            var texto = conteudo.trim();

            try {
                texto = new URL(texto).searchParams.get("t") || texto;
            } catch (e) { }

            return texto;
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
                    var token = extrairToken(codigo.data);

                    if (FORMATO_TOKEN.test(token)) {
                        entrar(token);
                        return;
                    }

                    dizer("Este QR Code não é o da porta do MarketAuto.", "erro");
                }
            }

            quadro = requestAnimationFrame(procurar);
        }

        function mostrarResultado(classeSimbolo, simbolo, titulo, texto, classeDestaque, destaque) {
            el.simboloResultado.className = "simbolo " + classeSimbolo;
            el.simboloResultado.textContent = simbolo;
            el.tituloResultado.textContent = titulo;
            el.textoSucesso.textContent = texto;
            el.destaqueSucesso.className = "destaque " + classeDestaque;
            el.destaqueSucesso.textContent = destaque;
            el.telaLeitor.classList.add("oculto");
            el.telaSucesso.classList.remove("oculto");
            window.scrollTo(0, 0);
        }

        function acompanharPorta(token, saida) {
            chamarApi("porta_status&t=" + encodeURIComponent(token)).then(function (dados) {
                if (dados.porta === "confirmada") {
                    if (saida) {
                        mostrarResultado("ok", "✓", "Até a próxima!", "Você saiu do mercado. Obrigado pela preferência!", "ok", "Visita encerrada");
                        setTimeout(function () {
                            window.location.replace("index.php");
                        }, 3000);
                    } else {
                        mostrarResultado("ok", "✓", "Porta fechada", "Tudo certo! Sua compra começou.", "ok", "Boas compras");
                        setTimeout(function () {
                            window.location.replace(PROXIMA_TELA);
                        }, 1200);
                    }
                    return;
                }

                if (dados.porta === "cancelada") {
                    mostrarResultado(
                        "pendente",
                        "!",
                        "A porta não foi aberta",
                        saida
                            ? "Sua saída foi cancelada. Leia o QR Code da porta de novo para sair."
                            : "Sua entrada foi cancelada. Leia o QR Code da porta de novo para entrar.",
                        "pendente",
                        "Leia o QR Code de novo"
                    );
                    el.btnVoltarInicio.classList.remove("oculto");
                    return;
                }

                setTimeout(function () {
                    acompanharPorta(token, saida);
                }, INTERVALO_PORTA);
            }).catch(function () {
                setTimeout(function () {
                    acompanharPorta(token, saida);
                }, INTERVALO_PORTA * 2);
            });
        }

        function entrar(token) {
            desligarCamera();
            dizer("Validando o código...");

            chamarApi("entrar", { token: token }).then(function (dados) {
                if (dados.resultado === "negado") {
                    mostrarResultado(
                        "pendente",
                        "!",
                        "Aguardando finalização da compra",
                        dados.motivo === "pendencia"
                            ? "Existe uma pendência nesta compra. Procure o suporte."
                            : "Você está com produtos em posse. Finalize a compra para liberar a saída ou devolva o produto.",
                        "pendente",
                        "Saída bloqueada"
                    );
                    el.btnIrCompra.classList.remove("oculto");
                    return;
                }

                var saida = dados.resultado === "saida";

                if (!dados.porta_abriu) {
                    mostrarResultado(
                        "pendente",
                        "!",
                        "A porta não respondeu",
                        "Leia o QR Code da porta de novo. Se continuar, chame o suporte.",
                        "pendente",
                        "Porta não liberada"
                    );
                    el.btnVoltarInicio.classList.remove("oculto");
                    return;
                }

                mostrarResultado(
                    "ok",
                    "✓",
                    saida ? "Saída liberada" : "Porta liberada",
                    saida
                        ? "Abra a porta, saia e feche a porta ao passar."
                        : "Abra a porta, entre e feche a porta para começar suas compras.",
                    "pendente",
                    saida ? "Feche a porta ao sair" : "Feche a porta para começar"
                );

                acompanharPorta(token, saida);
            }).catch(function (erro) {
                if (erro.status === 401) {
                    window.location.replace("login.php");
                    return;
                }

                dizer(erro.message, "erro");

                if (cameraDisponivel) {
                    el.btnAtivar.textContent = "Ler novamente";
                    el.btnAtivar.disabled = false;
                    el.btnAtivar.classList.remove("oculto");
                }
            });
        }

        el.btnAtivar.addEventListener("click", ativarCamera);

        window.addEventListener("pagehide", desligarCamera);

        if (!cameraDisponivel) {
            el.avisoTexto.textContent = window.isSecureContext
                ? "Câmera indisponível neste navegador."
                : "A câmera só funciona com o site em HTTPS.";
            dizer("Leia o QR Code da porta com a câmera do celular.", "erro");
            el.btnAtivar.disabled = true;
        }

        var tokenNaUrl = new URLSearchParams(window.location.search).get("t");

        if (tokenNaUrl) {
            history.replaceState(null, "", window.location.pathname);
            entrar(tokenNaUrl.trim());
        }

    })();
</script>
</body>

</html>
