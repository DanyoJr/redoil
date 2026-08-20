<?php
// ============================================================
//  ReOil – Configuração do Banco de Dados
//  Preencha com os dados fornecidos pelo painel do InfinityFree
// ============================================================

define('DB_HOST',   'sql_host_aqui');      // Ex: sql305.infinityfree.com
define('DB_USER',   'usuario_aqui');       // Ex: if0_12345678
define('DB_PASS',   'senha_aqui');         // Sua senha do banco
define('DB_NAME',   'nome_banco_aqui');    // Ex: if0_12345678_reoil
define('DB_CHARSET','utf8mb4');

function getConnection(): mysqli {
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    $conn->set_charset(DB_CHARSET);

    if ($conn->connect_error) {
        http_response_code(500);
        die(json_encode([
            'success' => false,
            'message' => 'Erro de conexão com o banco de dados.'
        ]));
    }

    return $conn;
}
