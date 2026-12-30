<?php
if (!defined('WHMCS')) {
    die('Acesso direto negado.');
}
foreach (['Api', 'Rc', 'Clientes', 'Importacoes', 'Dominios', 'Precos', 'Pedidos', 'Contas', 'Rotinas'] as $classe) {
    require_once __DIR__ . "/$classe.php";
}
