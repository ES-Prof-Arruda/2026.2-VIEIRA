<?php
$token = isset($_GET['t']) && is_string($_GET['t']) && preg_match('/^[0-9a-f]{32}$/', $_GET['t']) ? $_GET['t'] : '';
$destino = $token !== '' ? 'leitor.php?t=' . $token : 'index.php';
$login = $token !== '' ? 'login.php?t=' . $token : 'login.php';
?>
<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>MarketAuto - Cadastrar</title>
    <link rel="stylesheet" href="assets/css/app.css">
</head>

<body>
    <header class="topo">
        <div class="topo-interno">
            <a class="topo-botao" href="<?= htmlspecialchars($login) ?>" aria-label="Voltar"><svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 5l-7 7 7 7"/></svg></a>
            <span class="topo-titulo" id="topoTitulo">CRIAR CONTA</span>
            <span class="topo-botao"></span>
        </div>
    </header>

    <main>
        <p class="logo"><span style="color: #EF5A2A">Market</span><span style="color: #693C8F">Auto</span></p>

        <section class="cartao">
            <form novalidate id="formCadastro">
                <div class="campo">
                    <label for="nome">Nome</label>
                    <input type="text" id="nome" name="nome" autocomplete="name" required>
                </div>
                <div class="campo">
                    <label for="cpf">CPF</label>
                    <input type="text" id="cpf" name="cpf" inputmode="numeric" placeholder="000.000.000-00" autocomplete="off" required>
                </div>
                <div class="campo">
                    <label for="usuario">E-mail</label>
                    <input type="email" id="usuario" name="usuario" autocomplete="email" required>
                </div>
                <div class="campo">
                    <label for="senha">Senha</label>
                    <input type="password" id="senha" name="senha" autocomplete="new-password" required>
                </div>
                <div class="campo">
                    <label for="confirme">Confirme a senha</label>
                    <input type="password" id="confirme" name="confirme" autocomplete="new-password" required>
                </div>
                <button type="submit" id="btnCadastrar">Cadastrar</button>
                <p class="estado-leitura erro oculto" id="erro" role="alert"></p>
            </form>
        </section>

        <p class="link">
            J&aacute; tem conta? <a href="<?= htmlspecialchars($login) ?>">Fazer login</a>
        </p>
    </main>

<script src="assets/js/api.js"></script>
<script>
        (function () {
            "use strict";

            var el = {
                form: document.getElementById("formCadastro"),
                nome: document.getElementById("nome"),
                cpf: document.getElementById("cpf"),
                email: document.getElementById("usuario"),
                senha: document.getElementById("senha"),
                confirme: document.getElementById("confirme"),
                botao: document.getElementById("btnCadastrar"),
                erro: document.getElementById("erro")
            };

            function mostrarErro(mensagem) {
                el.erro.textContent = mensagem;
                el.erro.classList.remove("oculto");
            }

            function mascararCpf(valor) {
                var d = valor.replace(/\D/g, "").slice(0, 11);

                if (d.length > 9) { return d.replace(/^(\d{3})(\d{3})(\d{3})(\d{1,2})$/, "$1.$2.$3-$4"); }
                if (d.length > 6) { return d.replace(/^(\d{3})(\d{3})(\d{1,3})$/, "$1.$2.$3"); }
                if (d.length > 3) { return d.replace(/^(\d{3})(\d{1,3})$/, "$1.$2"); }

                return d;
            }

            el.cpf.addEventListener("input", function () {
                var digitosAntes = el.cpf.value.slice(0, el.cpf.selectionStart).replace(/\D/g, "").length;
                var formatado = mascararCpf(el.cpf.value);
                var posicao = 0;
                var contados = 0;

                while (posicao < formatado.length && contados < digitosAntes) {
                    if (/\d/.test(formatado.charAt(posicao))) { contados++; }
                    posicao++;
                }

                el.cpf.value = formatado;
                el.cpf.setSelectionRange(posicao, posicao);
            });

            el.form.addEventListener("submit", function (evento) {
                evento.preventDefault();
                el.erro.classList.add("oculto");

                if (el.senha.value !== el.confirme.value) {
                    mostrarErro("As senhas não conferem.");
                    return;
                }

                el.botao.disabled = true;

                chamarApi("cadastrar", {
                    nome: el.nome.value,
                    cpf: el.cpf.value,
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
