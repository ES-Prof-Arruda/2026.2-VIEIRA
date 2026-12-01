(function () {
    "use strict";

    var ROTA = new URL("../../api/rota.php?acao=", document.currentScript.src).href;

    function chamarApi(acao, corpo) {
        var opcoes = {
            credentials: "same-origin",
            headers: { "Accept": "application/json" }
        };

        if (corpo !== undefined) {
            opcoes.method = "POST";
            opcoes.headers["Content-Type"] = "application/json";
            opcoes.body = JSON.stringify(corpo);
        }

        return fetch(ROTA + acao, opcoes).then(function (resposta) {
            return resposta.json().catch(function () {
                return { ok: false, codigo: "RESPOSTA_INVALIDA", erro: "Resposta inesperada do servidor." };
            }).then(function (dados) {
                if (!dados.ok) {
                    var erro = new Error(dados.erro || "Falha na requisição.");
                    erro.codigo = dados.codigo;
                    erro.status = resposta.status;
                    throw erro;
                }

                return dados;
            });
        }, function () {
            throw new Error("Não foi possível falar com o servidor.");
        });
    }

    window.chamarApi = chamarApi;
})();
