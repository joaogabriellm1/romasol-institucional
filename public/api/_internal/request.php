<?php

declare(strict_types=1);

if (!defined('ROMASOL_API_ENTRY')) {
    http_response_code(404);
    exit;
}

function readLeadRequest(): array
{
    if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > MAX_REQUEST_BYTES) {
        respond(413, ['ok' => false, 'message' => 'Solicitação muito grande.']);
    }

    $rawBody = file_get_contents('php://input');
    $input = is_string($rawBody) ? json_decode($rawBody, true) : null;
    if (!is_array($input)) {
        respond(400, ['ok' => false, 'message' => 'JSON inválido.']);
    }

    if (cleanString($input['_honey'] ?? '') !== '') {
        respond(200, ['ok' => true]);
    }

    $lead = [
        'name' => cleanString($input['nome'] ?? '', 160),
        'phone' => cleanString($input['whatsapp'] ?? '', 40),
        'email' => cleanString($input['email'] ?? '', 200),
        'city' => cleanString($input['cidade'] ?? '', 160),
        'profile' => cleanString($input['perfil'] ?? '', 100),
        'averageBill' => cleanString($input['valor_medio_conta'] ?? '', 80),
        'formType' => cleanString($input['_form_type'] ?? 'lead', 80),
        'submissionId' => cleanString($input['_submission_id'] ?? '', 80),
        'subject' => cleanString($input['_subject'] ?? 'Lead LP Romasol', 160),
        'estimatedProject' => cleanString($input['valor_projeto_estimado'] ?? '', 100),
        'monthlySavings' => cleanString($input['economia_mensal_estimada'] ?? '', 100),
        'monthlyGeneration' => cleanString($input['geracao_mensal_estimada'] ?? '', 100),
        'installedPower' => cleanString($input['potencia_instalada_estimada'] ?? '', 100),
        'modules' => cleanString($input['quantidade_modulos_estimada'] ?? '', 100),
        'inverter' => cleanString($input['inversor_estimado'] ?? '', 200),
    ];

    if ($lead['name'] === '' || $lead['phone'] === '') {
        respond(422, ['ok' => false, 'message' => 'Nome e telefone são obrigatórios.']);
    }

    if (normalizeBrazilianPhone($lead['phone']) === null) {
        respond(422, ['ok' => false, 'message' => 'Informe um telefone válido com DDD e, opcionalmente, o código +55.']);
    }

    if ($lead['email'] !== '' && filter_var($lead['email'], FILTER_VALIDATE_EMAIL) === false) {
        respond(422, ['ok' => false, 'message' => 'E-mail inválido.']);
    }

    return $lead;
}
