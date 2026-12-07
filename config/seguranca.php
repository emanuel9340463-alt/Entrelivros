<?php

ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('error_log', '');
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
ini_set('session.use_trans_sid', '0');

function iniciarSessaoSegura()
{
    if (!headers_sent()) {
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('X-Frame-Options: DENY');
        header('Permissions-Policy: camera=(self), geolocation=(), microphone=(), payment=()');
        header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net; style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net; img-src 'self' data: blob: https://covers.openlibrary.org https://books.google.com https://www.google.com; connect-src 'self' https://www.googleapis.com https://openlibrary.org https://covers.openlibrary.org; font-src 'self' https://cdn.jsdelivr.net");
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        if (
            isset($_SESSION['ultima_atividade']) &&
            time() - (int) $_SESSION['ultima_atividade'] > 1800
        ) {
            $_SESSION = [];
        }
        $_SESSION['ultima_atividade'] = time();
        return;
    }

    $https = isset($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off';
    $https = $https || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443);

    if ($https) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }

    session_name('biblioteca_session');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();

    if (
        isset($_SESSION['ultima_atividade']) &&
        time() - (int) $_SESSION['ultima_atividade'] > 1800
    ) {
        $_SESSION = [];
    }
    $_SESSION['ultima_atividade'] = time();
}

function tokenCsrf()
{
    iniciarSessaoSegura();

    if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function validarTokenCsrf($token)
{
    iniciarSessaoSegura();

    return is_string($token)
        && isset($_SESSION['csrf_token'])
        && is_string($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $token);
}

function cadastroPublicoHabilitado()
{
    $configuracao = getenv('ALLOW_PUBLIC_REGISTRATION');
    if ($configuracao === false) {
        return true;
    }

    return in_array(strtolower(trim($configuracao)), ['1', 'true', 'yes', 'on'], true);
}

function algoritmoHashSenha()
{
    if (
        defined('PASSWORD_ARGON2ID') &&
        function_exists('password_algos') &&
        in_array('argon2id', password_algos(), true)
    ) {
        return PASSWORD_ARGON2ID;
    }

    return PASSWORD_DEFAULT;
}

function chavesTentativaLogin($email)
{
    $ip = isset($_SERVER['REMOTE_ADDR']) && is_string($_SERVER['REMOTE_ADDR'])
        ? $_SERVER['REMOTE_ADDR'] : '';
    if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
        $ip = 'desconhecido';
    }

    $email = is_string($email) ? strtolower(trim($email)) : '';
    $email = substr($email, 0, 255);

    return [
        hash('sha256', 'ip:' . $ip),
        hash('sha256', 'email:' . $email),
    ];
}

function loginTemBloqueio(mysqli $conn, array $chaves)
{
    $stmt = $conn->prepare(
        'SELECT 1 FROM login_tentativas WHERE chave_hash = ? AND bloqueado_ate > NOW() LIMIT 1'
    );

    foreach ($chaves as $chave) {
        $stmt->bind_param('s', $chave);
        $stmt->execute();
        $bloqueado = $stmt->get_result()->num_rows > 0;
        if ($bloqueado) {
            $stmt->close();
            return true;
        }
    }

    $stmt->close();
    return false;
}

function registrarFalhaLogin(mysqli $conn, array $chaves)
{
    $conn->query(
        'DELETE FROM login_tentativas WHERE ultima_tentativa < DATE_SUB(NOW(), INTERVAL 1 DAY)'
    );

    $upsert = $conn->prepare(
        'INSERT INTO login_tentativas (chave_hash, falhas, ultima_tentativa) ' .
        'VALUES (?, 1, NOW()) ' .
        'ON DUPLICATE KEY UPDATE ' .
        'falhas = IF(ultima_tentativa < DATE_SUB(NOW(), INTERVAL 1 HOUR), 1, LEAST(falhas + 1, 12)), ' .
        'ultima_tentativa = NOW()'
    );
    $consulta = $conn->prepare(
        'SELECT falhas FROM login_tentativas WHERE chave_hash = ?'
    );

    foreach ($chaves as $chave) {
        $upsert->bind_param('s', $chave);
        $upsert->execute();

        $consulta->bind_param('s', $chave);
        $consulta->execute();
        $falhas = (int) $consulta->get_result()->fetch_assoc()['falhas'];

        $segundosBloqueio = $falhas >= 12 ? 900 : ($falhas >= 8 ? 120 : ($falhas >= 5 ? 30 : 0));
        if ($segundosBloqueio > 0) {
            $atualizar = $conn->prepare(
                'UPDATE login_tentativas SET bloqueado_ate = DATE_ADD(NOW(), INTERVAL ' .
                (int) $segundosBloqueio . ' SECOND) WHERE chave_hash = ?'
            );
            $atualizar->bind_param('s', $chave);
            $atualizar->execute();
            $atualizar->close();
        }
    }

    $upsert->close();
    $consulta->close();
}

function limparTentativasLogin(mysqli $conn, array $chaves)
{
    $stmt = $conn->prepare('DELETE FROM login_tentativas WHERE chave_hash = ?');
    foreach ($chaves as $chave) {
        $stmt->bind_param('s', $chave);
        $stmt->execute();
    }
    $stmt->close();
}

function exigirAutenticacao($json = false)
{
    iniciarSessaoSegura();

    if (isset($_SESSION['usuario_id']) && (int) $_SESSION['usuario_id'] > 0) {
        return;
    }

    if ($json) {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(
            ['erro' => 'Sua sessão expirou. Entre novamente para continuar.'],
            JSON_UNESCAPED_UNICODE
        );
        exit;
    }

    $script = isset($_SERVER['SCRIPT_NAME']) ? str_replace('\\', '/', $_SERVER['SCRIPT_NAME']) : '';
    $prefixo = strpos($script, '/php/') !== false ? '../../' : '';
    header('Location: ' . $prefixo . 'login.php');
    exit;
}

function usuarioIdAtual()
{
    iniciarSessaoSegura();
    return isset($_SESSION['usuario_id']) ? (int) $_SESSION['usuario_id'] : 0;
}

function dataIsoValida($data)
{
    if (!is_string($data) || !preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $data)) {
        return false;
    }

    return checkdate((int) substr($data, 5, 2), (int) substr($data, 8, 2), (int) substr($data, 0, 4));
}

function datasEmprestimoValidas($dataEmprestimo, $dataDevolucao, $hoje = null)
{
    $hoje = $hoje === null ? date('Y-m-d') : $hoje;

    return dataIsoValida($dataEmprestimo)
        && dataIsoValida($dataDevolucao)
        && dataIsoValida($hoje)
        && $dataEmprestimo <= $hoje
        && $dataDevolucao >= $dataEmprestimo;
}

function textoTamanhoValido($texto, $minimo, $maximo)
{
    return is_string($texto)
        && preg_match('/\A.{'.$minimo.','.$maximo.'}\z/us', $texto) === 1;
}

function emailCadastroValido($email)
{
    if (!is_string($email) || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        return false;
    }

    $separador = strrpos($email, '@');
    if ($separador === false) {
        return false;
    }

    $partesDominio = explode('.', substr($email, $separador + 1));
    if (count($partesDominio) < 2) {
        return false;
    }

    $extensao = strtolower((string) end($partesDominio));
    return preg_match('/\A(?:[a-z]{2,63}|xn--[a-z0-9-]{2,59})\z/', $extensao) === 1;
}

function telefoneBrasileiroValido($telefone)
{
    return is_string($telefone)
        && preg_match('/\A\(\d{2}\) \d \d{4}-\d{4}\z/', $telefone) === 1;
}

function isbnValido($isbn)
{
    if (!is_string($isbn)) {
        return false;
    }

    if (preg_match('/\A[0-9Xx -]+\z/', $isbn) !== 1) {
        return false;
    }

    $isbn = strtoupper(str_replace([' ', '-'], '', $isbn));

    if (preg_match('/\A97[89]\d{10}\z/', $isbn)) {
        $soma = 0;
        for ($indice = 0; $indice < 12; $indice++) {
            $soma += (int) $isbn[$indice] * ($indice % 2 === 0 ? 1 : 3);
        }

        return (10 - ($soma % 10)) % 10 === (int) $isbn[12];
    }

    if (preg_match('/\A\d{9}[\dX]\z/', $isbn)) {
        $soma = 0;
        for ($indice = 0; $indice < 10; $indice++) {
            $digito = $isbn[$indice] === 'X' ? 10 : (int) $isbn[$indice];
            $soma += $digito * (10 - $indice);
        }

        return $soma % 11 === 0;
    }

    return false;
}
