-- Cria o banco usado pela aplicação e o seleciona para os próximos comandos.
CREATE DATABASE IF NOT EXISTS biblioteca_luan;
USE biblioteca_luan;

-- Armazena os dados dos leitores cadastrados.
CREATE TABLE IF NOT EXISTS alunos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(100) NOT NULL,
    data_nascimento DATE NOT NULL,
    turma VARCHAR(5) NOT NULL,
    usuario_id INT NOT NULL,
    INDEX idx_alunos_usuario (usuario_id)
);

CREATE TABLE IF NOT EXISTS livros (
    id INT AUTO_INCREMENT PRIMARY KEY,
    titulo VARCHAR(200) NOT NULL,
    autor VARCHAR(100) NOT NULL,
    isbn VARCHAR(100) NOT NULL,
    genero VARCHAR(50) NOT NULL,
    codigo_bibli VARCHAR(20) NOT NULL,
    status_livro VARCHAR(20) DEFAULT 'disponivel',
    quantidade INT UNSIGNED NOT NULL DEFAULT 1,
    usuario_id INT NOT NULL,
    INDEX idx_livros_usuario (usuario_id),
    UNIQUE KEY uq_livros_usuario_isbn (usuario_id, isbn),
    UNIQUE KEY uq_livros_usuario_codigo (usuario_id, codigo_bibli)
);

-- Compatibilização: adiciona quantidade caso o banco seja de uma versão anterior.
SET @coluna_quantidade_existe = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'livros'
      AND column_name = 'quantidade'
);
SET @migracao_quantidade = IF(
    @coluna_quantidade_existe = 0,
    'ALTER TABLE livros ADD quantidade INT UNSIGNED NOT NULL DEFAULT 1',
    'SELECT 1'
);
PREPARE stmt_migracao_quantidade FROM @migracao_quantidade;
EXECUTE stmt_migracao_quantidade;
DEALLOCATE PREPARE stmt_migracao_quantidade;

CREATE TABLE IF NOT EXISTS usuarios (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(150) NOT NULL DEFAULT '',
    telefone VARCHAR(30) NOT NULL DEFAULT '',
    email VARCHAR(255) NOT NULL UNIQUE,
    senha VARCHAR(255) NOT NULL
);

-- Compatibilização: adiciona os dados de contato sem remover usuários existentes.
SET @coluna_nome_usuario_existe = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'usuarios'
      AND column_name = 'nome'
);
SET @migracao_nome_usuario = IF(
    @coluna_nome_usuario_existe = 0,
    'ALTER TABLE usuarios ADD nome VARCHAR(150) NOT NULL DEFAULT ''''',
    'SELECT 1'
);
PREPARE stmt_migracao_nome_usuario FROM @migracao_nome_usuario;
EXECUTE stmt_migracao_nome_usuario;
DEALLOCATE PREPARE stmt_migracao_nome_usuario;

SET @coluna_telefone_usuario_existe = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'usuarios'
      AND column_name = 'telefone'
);
SET @migracao_telefone_usuario = IF(
    @coluna_telefone_usuario_existe = 0,
    'ALTER TABLE usuarios ADD telefone VARCHAR(30) NOT NULL DEFAULT ''''',
    'SELECT 1'
);
PREPARE stmt_migracao_telefone_usuario FROM @migracao_telefone_usuario;
EXECUTE stmt_migracao_telefone_usuario;
DEALLOCATE PREPARE stmt_migracao_telefone_usuario;

-- Guarda somente identificadores hash para limitar tentativas de login.
CREATE TABLE IF NOT EXISTS login_tentativas (
    chave_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    falhas TINYINT UNSIGNED NOT NULL DEFAULT 0,
    ultima_tentativa DATETIME NOT NULL,
    bloqueado_ate DATETIME NULL,
    INDEX idx_login_tentativas_data (ultima_tentativa)
);

-- Cada linha representa uma retirada registrada no sistema.
CREATE TABLE IF NOT EXISTS emprestimos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    aluno_id INT NOT NULL,
    livro_id INT NOT NULL,
    data_emprestimo DATE NOT NULL,
    data_devolucao DATE,
    usuario_id INT NOT NULL,
    INDEX idx_emprestimos_usuario (usuario_id),
    FOREIGN KEY (aluno_id) REFERENCES alunos(id),
    FOREIGN KEY (livro_id) REFERENCES livros(id)
);

-- Adiciona a data real de devolução em bancos anteriores sem remover registros.
SET @coluna_devolucao_real_existe = (
    SELECT COUNT(*)
    FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = 'emprestimos'
      AND column_name = 'data_devolucao_real'
);
SET @migracao_devolucao_real = IF(
    @coluna_devolucao_real_existe = 0,
    'ALTER TABLE emprestimos ADD COLUMN data_devolucao_real DATE NULL',
    'SELECT 1'
);
PREPARE stmt_migracao_devolucao_real FROM @migracao_devolucao_real;
EXECUTE stmt_migracao_devolucao_real;
DEALLOCATE PREPARE stmt_migracao_devolucao_real;

-- Remove a conta padrão antiga somente quando já existir uma conta substituta.
-- Os registros dessa conta são transferidos antes da exclusão para não ficar órfãos.
SET @usuario_padrao_id = (
    SELECT id
    FROM usuarios
    WHERE email = 'admin@gmail.com'
      AND senha = '$argon2id$v=19$m=65536,t=4,p=1$eEcvaWphMDFvQmcvbmtQTw$hTlxyCCC9s1ckjl/1nI+6TJ9U8582bhpnKQIETBrcdk'
    LIMIT 1
);
SET @usuario_substituto_id = (
    SELECT MIN(id)
    FROM usuarios
    WHERE (@usuario_padrao_id IS NULL OR id <> @usuario_padrao_id)
);
UPDATE alunos SET usuario_id = @usuario_substituto_id
WHERE @usuario_padrao_id IS NOT NULL
  AND @usuario_substituto_id IS NOT NULL
  AND usuario_id = @usuario_padrao_id;
UPDATE livros SET usuario_id = @usuario_substituto_id
WHERE @usuario_padrao_id IS NOT NULL
  AND @usuario_substituto_id IS NOT NULL
  AND usuario_id = @usuario_padrao_id;
UPDATE emprestimos SET usuario_id = @usuario_substituto_id
WHERE @usuario_padrao_id IS NOT NULL
  AND @usuario_substituto_id IS NOT NULL
  AND usuario_id = @usuario_padrao_id;
DELETE FROM usuarios
WHERE @usuario_padrao_id IS NOT NULL
  AND @usuario_substituto_id IS NOT NULL
  AND id = @usuario_padrao_id;

-- Compatibilização: separa os dados existentes por usuário.
-- Os registros antigos passam a pertencer ao primeiro usuário cadastrado.
SET @usuario_existente = (SELECT MIN(id) FROM usuarios);

SET @coluna_aluno_usuario_existe = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'alunos' AND column_name = 'usuario_id'
);
SET @migracao_aluno_usuario = IF(
    @coluna_aluno_usuario_existe = 0,
    'ALTER TABLE alunos ADD COLUMN usuario_id INT NULL',
    'SELECT 1'
);
PREPARE stmt_migracao_aluno_usuario FROM @migracao_aluno_usuario;
EXECUTE stmt_migracao_aluno_usuario;
DEALLOCATE PREPARE stmt_migracao_aluno_usuario;
UPDATE alunos SET usuario_id = @usuario_existente WHERE usuario_id IS NULL;
ALTER TABLE alunos MODIFY usuario_id INT NOT NULL;

SET @coluna_livro_usuario_existe = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'livros' AND column_name = 'usuario_id'
);
SET @migracao_livro_usuario = IF(
    @coluna_livro_usuario_existe = 0,
    'ALTER TABLE livros ADD COLUMN usuario_id INT NULL',
    'SELECT 1'
);
PREPARE stmt_migracao_livro_usuario FROM @migracao_livro_usuario;
EXECUTE stmt_migracao_livro_usuario;
DEALLOCATE PREPARE stmt_migracao_livro_usuario;
UPDATE livros SET usuario_id = @usuario_existente WHERE usuario_id IS NULL;
ALTER TABLE livros MODIFY usuario_id INT NOT NULL;

SET @coluna_emprestimo_usuario_existe = (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'emprestimos' AND column_name = 'usuario_id'
);
SET @migracao_emprestimo_usuario = IF(
    @coluna_emprestimo_usuario_existe = 0,
    'ALTER TABLE emprestimos ADD COLUMN usuario_id INT NULL',
    'SELECT 1'
);
PREPARE stmt_migracao_emprestimo_usuario FROM @migracao_emprestimo_usuario;
EXECUTE stmt_migracao_emprestimo_usuario;
DEALLOCATE PREPARE stmt_migracao_emprestimo_usuario;
UPDATE emprestimos SET usuario_id = @usuario_existente WHERE usuario_id IS NULL;
ALTER TABLE emprestimos MODIFY usuario_id INT NOT NULL;

SET @indice_alunos_usuario = (
    SELECT COUNT(*) FROM information_schema.statistics
    WHERE table_schema = DATABASE() AND table_name = 'alunos' AND index_name = 'idx_alunos_usuario'
);
SET @sql_alunos_usuario = IF(@indice_alunos_usuario = 0, 'ALTER TABLE alunos ADD INDEX idx_alunos_usuario (usuario_id)', 'SELECT 1');
PREPARE stmt_alunos_usuario FROM @sql_alunos_usuario;
EXECUTE stmt_alunos_usuario;
DEALLOCATE PREPARE stmt_alunos_usuario;

SET @indice_livros_usuario = (
    SELECT COUNT(*) FROM information_schema.statistics
    WHERE table_schema = DATABASE() AND table_name = 'livros' AND index_name = 'idx_livros_usuario'
);
SET @sql_livros_usuario = IF(@indice_livros_usuario = 0, 'ALTER TABLE livros ADD INDEX idx_livros_usuario (usuario_id)', 'SELECT 1');
PREPARE stmt_livros_usuario FROM @sql_livros_usuario;
EXECUTE stmt_livros_usuario;
DEALLOCATE PREPARE stmt_livros_usuario;

SET @indice_emprestimos_usuario = (
    SELECT COUNT(*) FROM information_schema.statistics
    WHERE table_schema = DATABASE() AND table_name = 'emprestimos' AND index_name = 'idx_emprestimos_usuario'
);
SET @sql_emprestimos_usuario = IF(@indice_emprestimos_usuario = 0, 'ALTER TABLE emprestimos ADD INDEX idx_emprestimos_usuario (usuario_id)', 'SELECT 1');
PREPARE stmt_emprestimos_usuario FROM @sql_emprestimos_usuario;
EXECUTE stmt_emprestimos_usuario;
DEALLOCATE PREPARE stmt_emprestimos_usuario;

SET @fk_alunos_usuario = (
    SELECT COUNT(*) FROM information_schema.referential_constraints
    WHERE constraint_schema = DATABASE() AND table_name = 'alunos' AND constraint_name = 'fk_alunos_usuario'
);
SET @sql_fk_alunos_usuario = IF(@fk_alunos_usuario = 0, 'ALTER TABLE alunos ADD CONSTRAINT fk_alunos_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id)', 'SELECT 1');
PREPARE stmt_fk_alunos_usuario FROM @sql_fk_alunos_usuario;
EXECUTE stmt_fk_alunos_usuario;
DEALLOCATE PREPARE stmt_fk_alunos_usuario;

SET @fk_livros_usuario = (
    SELECT COUNT(*) FROM information_schema.referential_constraints
    WHERE constraint_schema = DATABASE() AND table_name = 'livros' AND constraint_name = 'fk_livros_usuario'
);
SET @sql_fk_livros_usuario = IF(@fk_livros_usuario = 0, 'ALTER TABLE livros ADD CONSTRAINT fk_livros_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id)', 'SELECT 1');
PREPARE stmt_fk_livros_usuario FROM @sql_fk_livros_usuario;
EXECUTE stmt_fk_livros_usuario;
DEALLOCATE PREPARE stmt_fk_livros_usuario;

SET @fk_emprestimos_usuario = (
    SELECT COUNT(*) FROM information_schema.referential_constraints
    WHERE constraint_schema = DATABASE() AND table_name = 'emprestimos' AND constraint_name = 'fk_emprestimos_usuario'
);
SET @sql_fk_emprestimos_usuario = IF(@fk_emprestimos_usuario = 0, 'ALTER TABLE emprestimos ADD CONSTRAINT fk_emprestimos_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id)', 'SELECT 1');
PREPARE stmt_fk_emprestimos_usuario FROM @sql_fk_emprestimos_usuario;
EXECUTE stmt_fk_emprestimos_usuario;
DEALLOCATE PREPARE stmt_fk_emprestimos_usuario;

-- Torna ISBN e código exclusivos dentro de cada biblioteca.
SET @indice_isbn_existe = (
    SELECT COUNT(*) FROM information_schema.statistics
    WHERE table_schema = DATABASE() AND table_name = 'livros' AND index_name = 'isbn'
);
SET @remover_indice_isbn = IF(@indice_isbn_existe > 0, 'ALTER TABLE livros DROP INDEX isbn', 'SELECT 1');
PREPARE stmt_remover_isbn FROM @remover_indice_isbn;
EXECUTE stmt_remover_isbn;
DEALLOCATE PREPARE stmt_remover_isbn;

SET @indice_codigo_existe = (
    SELECT COUNT(*) FROM information_schema.statistics
    WHERE table_schema = DATABASE() AND table_name = 'livros' AND index_name = 'codigo_bibli'
);
SET @remover_indice_codigo = IF(@indice_codigo_existe > 0, 'ALTER TABLE livros DROP INDEX codigo_bibli', 'SELECT 1');
PREPARE stmt_remover_codigo FROM @remover_indice_codigo;
EXECUTE stmt_remover_codigo;
DEALLOCATE PREPARE stmt_remover_codigo;

SET @uq_livro_isbn = (
    SELECT COUNT(*) FROM information_schema.statistics
    WHERE table_schema = DATABASE() AND table_name = 'livros' AND index_name = 'uq_livros_usuario_isbn'
);
SET @sql_uq_livro_isbn = IF(@uq_livro_isbn = 0, 'ALTER TABLE livros ADD UNIQUE INDEX uq_livros_usuario_isbn (usuario_id, isbn)', 'SELECT 1');
PREPARE stmt_uq_livro_isbn FROM @sql_uq_livro_isbn;
EXECUTE stmt_uq_livro_isbn;
DEALLOCATE PREPARE stmt_uq_livro_isbn;

SET @uq_livro_codigo = (
    SELECT COUNT(*) FROM information_schema.statistics
    WHERE table_schema = DATABASE() AND table_name = 'livros' AND index_name = 'uq_livros_usuario_codigo'
);
SET @sql_uq_livro_codigo = IF(@uq_livro_codigo = 0, 'ALTER TABLE livros ADD UNIQUE INDEX uq_livros_usuario_codigo (usuario_id, codigo_bibli)', 'SELECT 1');
PREPARE stmt_uq_livro_codigo FROM @sql_uq_livro_codigo;
EXECUTE stmt_uq_livro_codigo;
DEALLOCATE PREPARE stmt_uq_livro_codigo;