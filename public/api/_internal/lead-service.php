<?php

declare(strict_types=1);

if (!defined('ROMASOL_API_ENTRY')) {
    http_response_code(404);
    exit;
}

function processLead(array $lead, ?callable $notify = null, ?callable $onSuccess = null): void
{
    $notify ??= 'sendLeadNotification';
    $emailOnly = filter_var(config('LEAD_EMAIL_ONLY', 'false'), FILTER_VALIDATE_BOOLEAN);
    if ($emailOnly) {
        try {
            $emailSent = $notify($lead);
        } catch (Throwable $exception) {
            error_log('Falha na notificação do lead em modo somente e-mail: ' . $exception->getMessage());
            $emailSent = false;
        }

        if (!$emailSent) {
            respond(503, ['ok' => false, 'message' => 'O envio está temporariamente indisponível. Tente novamente em alguns instantes ou fale com nossa equipe pelo WhatsApp.']);
        }

        respondLeadSuccess(201, ['ok' => true, 'emailSent' => true, 'mode' => 'email_only'], $onSuccess);
    }

    $apiKey = config('SOLARZ_API_KEY');
    $apiBase = config('SOLARZ_API_BASE', SOLARZ_DEFAULT_API_BASE);
    if ($apiKey === null || $apiBase === null) {
        error_log('Integração SolarZ sem SOLARZ_API_KEY válida.');
        respond(503, ['ok' => false, 'message' => 'O formulário está temporariamente indisponível. Fale com nossa equipe pelo WhatsApp.']);
    }

    $personId = null;
    $dealId = null;
    $crmFailed = false;
    try {
        $personId = findOrCreateSolarzPerson($lead, $apiKey, $apiBase);
        $dealId = createSolarzDeal($lead, $personId, $apiKey, $apiBase);
    } catch (Throwable $exception) {
        $crmFailed = true;
        error_log('Falha na integração SolarZ: ' . $exception->getMessage());
        // CRM conflicts or outages must not prevent the team receiving the lead.
    }

    $emailSent = false;
    try {
        $emailSent = $notify($lead, $personId, $dealId, $crmFailed);
    } catch (Throwable $exception) {
        error_log('Falha na notificação do lead: ' . $exception->getMessage());
    }

    if ($crmFailed) {
        if (!$emailSent) {
            respond(503, ['ok' => false, 'message' => 'Não foi possível receber sua solicitação agora. Tente novamente em alguns instantes ou fale com nossa equipe pelo WhatsApp.']);
        }
        error_log('Lead aceito por e-mail; registro do negócio no SolarZ pendente de atendimento manual.');
        respondLeadSuccess(202, ['ok' => true, 'emailSent' => true, 'crmSent' => false], $onSuccess);
    }

    respondLeadSuccess(201, ['ok' => true, 'emailSent' => $emailSent], $onSuccess);
}

function respondLeadSuccess(int $status, array $body, ?callable $onSuccess): never
{
    if ($onSuccess !== null) {
        $onSuccess($status, $body);
    }
    respond($status, $body);
}
