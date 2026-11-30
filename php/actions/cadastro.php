<?php
require_once __DIR__ . '/../../config/seguranca.php';
iniciarSessaoSegura();

function falharCadastro($motivo)
{
    header('Location: ../../cadastro.php?erro=' . rawurlencode($motivo));
    exit;
}

if (!cadastroPublicoHabilitado()) {
    http_response_code(403);
    exit('O cadastro de novas contas está desativado.');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Método não permitido.');
}

if (!validarTokenCsrf($_POST['csrf_token'] ?? null)) {
    falharCadastro('sessao');
}

$nome = isset($_POST['nome']) && is_string($_POST['nome']) ? trim($_POST['nome']) : '';
$telefone = isset($_POST['telefone']) && is_string($_POST['telefone']) ? trim($_POST['telefone']) : '';
$email = isset($_POST['email']) && is_string($_POST['email']) ? strtolower(trim($_POST['email'])) : '';
$senha = isset($_POST['senha']) && is_string($_POST['senha']) ? $_POST['senha'] : '';

$formularioValido = textoTamanhoValido($nome, 2, 150)
    && telefoneBrasileiroValido($telefone)
    && strlen($email) <= 255
    && emailCadastroValido($email)
    && strlen($senha) >= 8
    && strlen($senha) <= 4096;

if (!$formularioValido) {
    falharCadastro('validacao');
}

require_once __DIR__ . '/../../config/conexao.php';

try {
    $hash = password_hash($senha, algoritmoHashSenha());
    if (!is_string($hash)) {
        throw new RuntimeException('Não foi possível gerar o hash da senha.');
    }

    $stmt = $conn->prepare('INSERT INTO usuarios (nome, telefone, email, senha) VALUES (?, ?, ?, ?)');
    $stmt->bind_param('ssss', $nome, $telefone, $email, $hash);
    $stmt->execute();
    $stmt->close();
    $conn->close();

    header('Location: ../../login.php?cadastro=sucesso');
    exit;
} catch (mysqli_sql_exception $erro) {
    if ((int) $erro->getCode() === 1062) {
        falharCadastro('email');
    }

    error_log('Falha ao criar conta da biblioteca (código ' . (int) $erro->getCode() . ').');
    falharCadastro('indisponivel');
} catch (Throwable $erro) {
    error_log('Falha ao criar conta da biblioteca (código ' . (int) $erro->getCode() . ').');
    falharCadastro('indisponivel');
}
