<?php

exigirMetodo('GET');

$clienteId = exigirLogin();
$sessao = exigirSessaoAberta($clienteId);

sucesso(['sessao' => montarSessao($sessao)]);
