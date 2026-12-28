<?php

declare(strict_types=1);

define('ROMASOL_API_ENTRY', true);

require_once __DIR__ . '/_internal/bootstrap.php';
require_once __DIR__ . '/_internal/request.php';
require_once __DIR__ . '/_internal/solarz.php';
require_once __DIR__ . '/_internal/email.php';
require_once __DIR__ . '/_internal/lead-service.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    respond(405, ['ok' => false, 'message' => 'Método não permitido.']);
}

$lead = readLeadRequest();
try {
    loadEnvironment();
    validateEnvironment();
} catch (Throwable $exception) {
    error_log('Falha na configuração do formulário: ' . $exception->getMessage());
    respond(503, ['ok' => false, 'message' => 'O formulário está temporariamente indisponível. Fale com nossa equipe pelo WhatsApp.']);
}
processLead($lead);
