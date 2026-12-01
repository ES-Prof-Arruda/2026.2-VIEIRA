<?php
session_start();

$token = isset($_GET['t']) && is_string($_GET['t']) && preg_match('/^[0-9a-f]{32}$/', $_GET['t']) ? $_GET['t'] : '';
$destino = $token !== '' ? 'leitor.php?t=' . $token : 'index.php';
$cadastro = $token !== '' ? 'registrar.php?t=' . $token : 'registrar.php';

if (isset($_SESSION['cliente_id'])) {
    header('Location: ' . $destino);
    exit;
}
?>
<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>MarketAuto - Login</title>
    <link rel="stylesheet" href="assets/css/app.css">
</head>

<body>
    <header class="topo">
        <div class="topo-interno">
            <span class="topo-botao"></span>
            <span class="topo-titulo" id="topoTitulo">ENTRAR</span>
            <span class="topo-botao"></span>
        </div>
    </header>

    <main>
        <p class="logo"><span style="color: #EF5A2A">Market</span><span style="color: #693C8F">Auto</span></p>

        <section class="cartao">
            <form novalidate id="formLogin">
                <div class="campo">
                    <label for="usuario">E-mail</label>
                    <input type="email" id="usuario" name="usuario" autocomplete="email" required>
                </div>
                <div class="campo">
                    <label for="senha">Senha</label>
                    <input type="password" id="senha" name="senha" autocomplete="current-password" required>
                </div>
                <button type="submit" id="btnEntrar">Entrar</button>
                <p class="estado-leitura erro oculto" id="erro" role="alert"></p>
            </form>
        </section>

        <p class="link">
            Ainda n&atilde;o tem conta? <a href="<?= htmlspecialchars($cadastro) ?>">Crie seu cadastro</a>
        </p>
    </main>

<script src="assets/js/api.js"></script>
<script>
        (function () {
            "use strict";

            var el = {
                form: document.getElementById("formLogin"),
                email: document.getElementById("usuario"),
                senha: document.getElementById("senha"),
                botao: document.getElementById("btnEntrar"),
                erro: document.getElementById("erro")
            };

            function mostrarErro(mensagem) {
                el.erro.textContent = mensagem;
                el.erro.classList.remove("oculto");
            }

            el.form.addEventListener("submit", function (evento) {
                evento.preventDefault();
                el.erro.classList.add("oculto");
                el.botao.disabled = true;

                chamarApi("login", {
                    email: el.email.value,
                    senha: el.senha.value
                }).then(function () {
                    window.location.replace(<?= json_encode($destino) ?>);
                }).catch(function (erro) {
                    mostrarErro(erro.message);
                    el.botao.disabled = false;
                });
            });
        })();
</script>
</body>

</html>
