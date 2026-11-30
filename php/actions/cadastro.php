<?php
require_once __DIR__ . '/../../config/seguranca.php';
iniciarSessaoSegura();
http_response_code(403);
header('Location: ../../login.php');
exit;
