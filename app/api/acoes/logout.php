<?php

exigirMetodo('POST');

$_SESSION = [];
session_destroy();

sucesso();
