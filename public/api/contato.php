<?php

declare(strict_types=1);

define('ROMASOL_API_ENTRY', true);

require_once __DIR__ . '/_internal/bootstrap.php';
require_once __DIR__ . '/_internal/email.php';
require_once __DIR__ . '/_internal/formulario.php';
require_once __DIR__ . '/_internal/solarz.php';
require_once __DIR__ . '/_internal/lead-service.php';

header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    responderFormulario(405, 'Método não permitido.');
}

try {
    loadEnvironment();
} catch (Throwable $exception) {
    error_log('Falha na configuração do formulário de contato: ' . $exception->getMessage());
    responderFormulario(503, 'O formulário está temporariamente indisponível. Fale com nossa equipe pelo WhatsApp.');
}

processarFormulario();
