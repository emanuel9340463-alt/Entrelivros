<?php

require_once __DIR__ . '/seguranca.php';
iniciarSessaoSegura();

// Dados usados pelo XAMPP para acessar o MySQL local.
$host = "localhost";
$usuario = "root";
$senhaBanco = "";
$banco = "biblioteca_luan";

// Cria a conexão compartilhada sem revelar detalhes internos em respostas HTTP.
try {
    $conn = new mysqli($host, $usuario, $senhaBanco, $banco);
    $conn->set_charset("utf8mb4");

    $colunasUsuario = [];
    $resultadoColunas = $conn->query(
        "SELECT COLUMN_NAME
         FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = 'usuarios'"
    );
    if ($resultadoColunas) {
        while ($coluna = $resultadoColunas->fetch_assoc()) {
            $colunasUsuario[$coluna['COLUMN_NAME']] = true;
        }
        $resultadoColunas->free();
    }

    if (!isset($colunasUsuario['nome'])) {
        $conn->query("ALTER TABLE usuarios ADD COLUMN nome VARCHAR(150) NOT NULL DEFAULT ''");
    }
    if (!isset($colunasUsuario['telefone'])) {
        $conn->query("ALTER TABLE usuarios ADD COLUMN telefone VARCHAR(30) NOT NULL DEFAULT ''");
    }
} catch (Throwable $erro) {
    error_log('Falha ao conectar ao banco da biblioteca (código ' . (int) $erro->getCode() . ').');
    http_response_code(503);
    exit('Não foi possível conectar ao banco de dados. Verifique a configuração e tente novamente.');
}