<?php

require_once __DIR__ . '/seguranca.php';
iniciarSessaoSegura();

// Variáveis de ambiente permitem credenciais próprias fora do código-fonte.
$host = getenv('DB_HOST');
$usuario = getenv('DB_USER');
$senhaBanco = getenv('DB_PASSWORD');
$banco = getenv('DB_NAME');
$porta = getenv('DB_PORT');

$host = is_string($host) && trim($host) !== '' ? trim($host) : 'localhost';
$usuario = is_string($usuario) && trim($usuario) !== '' ? trim($usuario) : 'root';
$senhaBanco = is_string($senhaBanco) ? $senhaBanco : '';
$banco = is_string($banco) && trim($banco) !== '' ? trim($banco) : 'biblioteca_luan';
$porta = is_string($porta) && ctype_digit($porta) ? (int) $porta : 3306;

if (
    $usuario === 'root'
    && $senhaBanco === ''
    && !in_array(strtolower($host), ['localhost', '127.0.0.1', '::1'], true)
) {
    error_log('Configuração insegura do banco: root sem senha em servidor remoto.');
    http_response_code(503);
    exit('A configuração do banco não foi aceita. Configure um usuário dedicado.');
}

// Cria a conexão compartilhada sem revelar detalhes internos em respostas HTTP.
try {
    $conn = new mysqli($host, $usuario, $senhaBanco, $banco, $porta);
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