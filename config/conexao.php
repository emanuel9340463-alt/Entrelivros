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

    $usuarioExistente = $conn->query(
        'SELECT id FROM usuarios ORDER BY id LIMIT 1'
    );
    $usuarioExistente = $usuarioExistente ? $usuarioExistente->fetch_assoc() : null;
    $usuarioMigracaoId = $usuarioExistente ? (int) $usuarioExistente['id'] : 0;

    $tabelasComUsuario = [
        'alunos',
        'livros',
        'emprestimos',
    ];

    foreach ($tabelasComUsuario as $tabela) {
        $resultadoTabela = $conn->query(
            "SELECT COLUMN_NAME
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = '" . $tabela . "'"
        );
        $colunasTabela = [];
        if ($resultadoTabela) {
            while ($coluna = $resultadoTabela->fetch_assoc()) {
                $colunasTabela[$coluna['COLUMN_NAME']] = true;
            }
            $resultadoTabela->free();
        }

        if (!isset($colunasTabela['usuario_id'])) {
            $conn->query("ALTER TABLE {$tabela} ADD COLUMN usuario_id INT NULL");
        }

        if ($usuarioMigracaoId > 0) {
            $stmtAtribuir = $conn->prepare(
                "UPDATE {$tabela} SET usuario_id = ? WHERE usuario_id IS NULL"
            );
            if ($stmtAtribuir) {
                $stmtAtribuir->bind_param('i', $usuarioMigracaoId);
                $stmtAtribuir->execute();
                $stmtAtribuir->close();
            }
        }

        $conn->query("ALTER TABLE {$tabela} MODIFY usuario_id INT NOT NULL");

        $resultadoIndice = $conn->query(
            "SELECT 1 FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = '" . $tabela . "'
               AND INDEX_NAME = 'idx_" . $tabela . "_usuario'
             LIMIT 1"
        );
        if (!$resultadoIndice || $resultadoIndice->num_rows === 0) {
            $conn->query("ALTER TABLE {$tabela} ADD INDEX idx_" . $tabela . "_usuario (usuario_id)");
        }
        if ($resultadoIndice) {
            $resultadoIndice->free();
        }

        $resultadoForeignKey = $conn->query(
            "SELECT 1 FROM information_schema.REFERENTIAL_CONSTRAINTS
             WHERE CONSTRAINT_SCHEMA = DATABASE()
               AND TABLE_NAME = '" . $tabela . "'
               AND CONSTRAINT_NAME = 'fk_" . $tabela . "_usuario'
             LIMIT 1"
        );
        if ($usuarioMigracaoId > 0 && (!$resultadoForeignKey || $resultadoForeignKey->num_rows === 0)) {
            $conn->query(
                "ALTER TABLE {$tabela} ADD CONSTRAINT fk_" . $tabela .
                "_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id)"
            );
        }
        if ($resultadoForeignKey) {
            $resultadoForeignKey->free();
        }
    }

    $resultadoQuantidade = $conn->query(
        "SELECT 1 FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = 'livros'
           AND COLUMN_NAME = 'quantidade'
         LIMIT 1"
    );
    if (!$resultadoQuantidade || $resultadoQuantidade->num_rows === 0) {
        $conn->query(
            'ALTER TABLE livros ADD COLUMN quantidade INT UNSIGNED NOT NULL DEFAULT 1'
        );
    }
    if ($resultadoQuantidade) {
        $resultadoQuantidade->free();
    }

    $resultadoDevolucaoReal = $conn->query(
        "SELECT 1 FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = 'emprestimos'
           AND COLUMN_NAME = 'data_devolucao_real'
         LIMIT 1"
    );
    if (!$resultadoDevolucaoReal || $resultadoDevolucaoReal->num_rows === 0) {
        $conn->query(
            'ALTER TABLE emprestimos ADD COLUMN data_devolucao_real DATE NULL'
        );
    }
    if ($resultadoDevolucaoReal) {
        $resultadoDevolucaoReal->free();
    }

    $resultadoIndiceIsbn = $conn->query(
        "SELECT 1 FROM information_schema.STATISTICS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = 'livros'
           AND INDEX_NAME = 'isbn'
         LIMIT 1"
    );
    if ($resultadoIndiceIsbn && $resultadoIndiceIsbn->num_rows > 0) {
        $conn->query('ALTER TABLE livros DROP INDEX isbn');
    }
    if ($resultadoIndiceIsbn) {
        $resultadoIndiceIsbn->free();
    }

    $resultadoIndiceCodigo = $conn->query(
        "SELECT 1 FROM information_schema.STATISTICS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = 'livros'
           AND INDEX_NAME = 'codigo_bibli'
         LIMIT 1"
    );
    if ($resultadoIndiceCodigo && $resultadoIndiceCodigo->num_rows > 0) {
        $conn->query('ALTER TABLE livros DROP INDEX codigo_bibli');
    }
    if ($resultadoIndiceCodigo) {
        $resultadoIndiceCodigo->free();
    }

    foreach (
        [
            'uq_livros_usuario_isbn' => '(usuario_id, isbn)',
            'uq_livros_usuario_codigo' => '(usuario_id, codigo_bibli)',
        ] as $nomeIndice => $colunasIndice
    ) {
        $resultadoIndiceComposto = $conn->query(
            "SELECT 1 FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'livros'
               AND INDEX_NAME = '" . $nomeIndice . "'
             LIMIT 1"
        );
        if (!$resultadoIndiceComposto || $resultadoIndiceComposto->num_rows === 0) {
            $conn->query(
                'ALTER TABLE livros ADD UNIQUE INDEX ' . $nomeIndice . ' ' . $colunasIndice
            );
        }
        if ($resultadoIndiceComposto) {
            $resultadoIndiceComposto->free();
        }
    }
} catch (Throwable $erro) {
    error_log('Falha ao conectar ao banco da biblioteca (código ' . (int) $erro->getCode() . ').');
    http_response_code(503);
    exit('Não foi possível conectar ao banco de dados. Verifique a configuração e tente novamente.');
}