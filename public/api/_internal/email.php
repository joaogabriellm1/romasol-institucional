<?php

declare(strict_types=1);

if (!defined('ROMASOL_API_ENTRY')) {
    http_response_code(404);
    exit;
}

function escapeHtml(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function sendLeadNotification(
    array $lead,
    ?int $personId = null,
    ?int $dealId = null,
    bool $crmFailed = false,
): bool
{
    $recipientConfig = config('LEAD_NOTIFICATION_EMAIL');
    $fromEmail = config('LEAD_FROM_EMAIL');
    $fromName = cleanString(config('LEAD_FROM_NAME', 'Romasol Engenharia'), 100);

    if ($recipientConfig === null || $fromEmail === null) {
        error_log('Notificação de lead sem LEAD_NOTIFICATION_EMAIL ou LEAD_FROM_EMAIL.');
        return false;
    }

    $recipientCandidates = preg_split('/[,;]/', $recipientConfig);
    $recipients = [];
    if (is_array($recipientCandidates)) {
        foreach ($recipientCandidates as $candidate) {
            $candidate = trim($candidate);
            if (filter_var($candidate, FILTER_VALIDATE_EMAIL) !== false) {
                $recipients[] = $candidate;
            }
        }
    }

    if ($recipients === [] || filter_var($fromEmail, FILTER_VALIDATE_EMAIL) === false) {
        error_log('Configuração de e-mail do lead contém um endereço inválido.');
        return false;
    }

    $email = (string) ($lead['email'] ?? '');
    $replyTo = filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? $email : $fromEmail;
    $phoneDigits = preg_replace('/\D+/', '', (string) ($lead['phone'] ?? ''));
    if (is_string($phoneDigits) && strlen($phoneDigits) >= 10 && strlen($phoneDigits) <= 11) {
        $phoneDigits = '55' . $phoneDigits;
    }

    $fieldLabels = [
        'name' => 'Nome',
        'phone' => 'WhatsApp',
        'email' => 'E-mail',
        'city' => 'Cidade',
        'profile' => 'Perfil',
        'averageBill' => 'Valor médio da conta',
        'estimatedProject' => 'Valor estimado do projeto',
        'monthlySavings' => 'Economia mensal estimada',
        'monthlyGeneration' => 'Geração mensal estimada',
        'installedPower' => 'Potência instalada estimada',
        'modules' => 'Quantidade de módulos',
        'inverter' => 'Inversor estimado',
        'formType' => 'Origem do formulário',
    ];

    $rows = '';
    foreach ($fieldLabels as $field => $label) {
        $value = cleanString($lead[$field] ?? '', 500);
        if ($value === '') {
            continue;
        }

        $rows .= sprintf(
            '<tr><td style="padding:10px 12px;border-bottom:1px solid #e8eee9;color:#45604d;font-size:13px;font-weight:700;width:42%%;vertical-align:top">%s</td><td style="padding:10px 12px;border-bottom:1px solid #e8eee9;color:#153923;font-size:14px;vertical-align:top">%s</td></tr>',
            escapeHtml($label),
            escapeHtml($value),
        );
    }

    $receivedAt = new DateTimeImmutable('now', new DateTimeZone('America/Sao_Paulo'));
    $whatsappButton = '';
    if (is_string($phoneDigits) && $phoneDigits !== '') {
        $whatsappButton = sprintf(
            '<a href="https://wa.me/%s" style="display:inline-block;background:#25d366;color:#ffffff;text-decoration:none;font-size:14px;font-weight:700;padding:12px 20px;border-radius:10px;margin-right:8px">Chamar no WhatsApp</a>',
            escapeHtml($phoneDigits),
        );
    }

    $crmCreated = $personId !== null && $dealId !== null;
    if ($crmFailed) {
        $intro = 'Recebemos a solicitação pelo site, mas não foi possível concluir o registro no SolarZ CRM. Confira os dados abaixo e faça o atendimento e a conferência do cadastro manualmente no CRM.';
        $deliverySummary = 'Registro do negócio no CRM pendente; solicitação recebida por e-mail';
    } else {
        $intro = $crmCreated
            ? 'O lead já foi registrado no SolarZ CRM. Confira abaixo os dados enviados pela landing page.'
            : 'Confira abaixo os dados enviados pela landing page. O modo de teste por e-mail está ativo e o lead não foi registrado no CRM.';
        $deliverySummary = $crmCreated
            ? sprintf('Pessoa #%d · Negócio #%d', $personId, $dealId)
            : 'Envio realizado em modo somente e-mail';
    }
    $html = sprintf(
        '<!doctype html><html lang="pt-BR"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body style="margin:0;background:#f3f7f4;font-family:Arial,Helvetica,sans-serif;color:#153923"><table role="presentation" width="100%%" cellspacing="0" cellpadding="0" style="background:#f3f7f4;padding:24px 12px"><tr><td align="center"><table role="presentation" width="100%%" cellspacing="0" cellpadding="0" style="max-width:640px;background:#ffffff;border-radius:18px;overflow:hidden;box-shadow:0 8px 30px rgba(21,57,35,.08)"><tr><td style="background:#153923;padding:28px 32px"><p style="margin:0 0 6px;color:#86d64b;font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:1.5px">Novo lead recebido</p><h1 style="margin:0;color:#ffffff;font-size:24px;line-height:1.3">%s</h1></td></tr><tr><td style="padding:28px 32px"><p style="margin:0 0 20px;color:#45604d;font-size:14px;line-height:1.6">%s</p><table role="presentation" width="100%%" cellspacing="0" cellpadding="0" style="border:1px solid #e8eee9;border-radius:12px;overflow:hidden">%s</table><div style="margin-top:24px">%s</div><p style="margin:24px 0 0;color:#78907f;font-size:12px;line-height:1.6">%s<br>%s</p></td></tr></table></td></tr></table></body></html>',
        escapeHtml((string) ($lead['subject'] ?? 'Novo lead pelo site da Romasol')),
        escapeHtml($intro),
        $rows,
        $whatsappButton,
        escapeHtml($deliverySummary),
        escapeHtml('Recebido em ' . $receivedAt->format('d/m/Y \à\s H:i')),
    );

    $subjectText = sprintf(
        '[Romasol] %s - %s',
        cleanString($lead['subject'] ?? 'Novo lead', 120),
        cleanString($lead['name'] ?? '', 120),
    );
    $emailSubject = function_exists('mb_encode_mimeheader')
        ? mb_encode_mimeheader($subjectText, 'UTF-8', 'B', "\r\n")
        : $subjectText;
    $headers = [
        'MIME-Version: 1.0',
        'Content-Type: text/html; charset=UTF-8',
        'Content-Transfer-Encoding: base64',
        sprintf('From: %s <%s>', $fromName, $fromEmail),
        sprintf('Reply-To: %s', $replyTo),
        'X-Mailer: Romasol Lead Endpoint',
    ];

    // SMTP transports reject lines longer than their limit. Keep each encoded
    // body line short even though the HTML template is assembled as one line.
    $encodedHtml = chunk_split(base64_encode($html), 76, "\r\n");

    $sent = mail(
        implode(', ', array_unique($recipients)),
        $emailSubject,
        $encodedHtml,
        implode("\r\n", $headers),
    );
    if (!$sent) {
        $context = $dealId !== null
            ? sprintf('do negócio SolarZ #%d', $dealId)
            : ($crmFailed ? 'do lead com registro no CRM pendente' : 'do lead em modo somente e-mail');
        error_log(sprintf('Exim4 não aceitou a notificação %s.', $context));
    }

    return $sent;
}
