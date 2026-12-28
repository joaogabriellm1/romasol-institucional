<?php

declare(strict_types=1);

if (!defined('ROMASOL_API_ENTRY')) {
    http_response_code(404);
    exit;
}

const CURRICULO_MAX_BYTES = 5 * 1024 * 1024;
const CURRICULO_EXTENSOES = ['pdf' => 'application/pdf', 'doc' => 'application/msword', 'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'];

function formularios(): array
{
    return [
        'contato' => [
            'assunto' => 'Novo contato pelo site da Romasol',
            'obrigado' => '/contato/obrigado/',
            'destino' => 'LEAD_NOTIFICATION_EMAIL',
            'campos' => [
                'nome' => ['Nome', true, 120],
                'whatsapp' => ['WhatsApp', true, 20],
                'email' => ['E-mail', true, 160],
                'solucao' => ['Solução', true, 80],
                'conta' => ['Conta de energia (R$)', false, 12],
                'mensagem' => ['Mensagem', true, 2000],
            ],
        ],
        'newsletter' => [
            'assunto' => 'Nova inscrição na newsletter da Romasol',
            'obrigado' => '/blog/',
            'destino' => 'LEAD_NOTIFICATION_EMAIL',
            'campos' => ['email' => ['E-mail', true, 160]],
        ],
        'trabalhe-conosco' => [
            'assunto' => 'Novo currículo pelo site da Romasol (Trabalhe Conosco)',
            'obrigado' => '/trabalhe-conosco/obrigado/',
            'destino' => 'CURRICULO_NOTIFICATION_EMAIL',
            'campos' => [
                'nome' => ['Nome', true, 120],
                'whatsapp' => ['WhatsApp', true, 20],
                'email' => ['E-mail', true, 160],
                'cidade' => ['Cidade / Estado', true, 80],
                'area' => ['Área de interesse', true, 80],
                'linkedin' => ['LinkedIn', false, 200],
                'mensagem' => ['Mensagem', false, 2000],
            ],
            'anexo' => 'curriculo',
        ],
    ];
}

function querJson(): bool
{
    return str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json');
}

function responderFormulario(int $status, string $mensagem): never
{
    if (querJson()) {
        header('Content-Type: application/json; charset=utf-8');
        respond($status, ['ok' => false, 'message' => $mensagem]);
    }
    http_response_code($status);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Não foi possível enviar</title></head>'
        . '<body style="font-family:Arial,Helvetica,sans-serif;max-width:560px;margin:64px auto;padding:0 20px;color:#020854;line-height:1.5">'
        . '<h1 style="font-size:24px">Não foi possível enviar</h1><p>' . escapeHtml($mensagem) . '</p>'
        . '<p><a href="javascript:history.back()" style="color:#0048FE">Voltar ao formulário</a></p></body></html>';
    exit;
}

function processarFormulario(): void
{
    // acima do post_max_size o PHP descarta o corpo inteiro
    $tamanho = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
    if ($tamanho > 0 && $_POST === [] && $_FILES === []) {
        responderFormulario(413, 'O envio ficou grande demais. Envie um currículo de até 5 MB.');
    }

    if (cleanString($_POST['_honey'] ?? '') !== '') {
        concluir((string) ($_POST['_tipo'] ?? ''));
    }

    $tipo = (string) ($_POST['_tipo'] ?? '');
    $formularios = formularios();
    if (!isset($formularios[$tipo])) {
        responderFormulario(400, 'Formulário inválido.');
    }
    $form = $formularios[$tipo];

    $dados = [];
    foreach ($form['campos'] as $nome => [$rotulo, $obrigatorio, $max]) {
        $valor = $nome === 'mensagem'
            ? limparTexto($_POST[$nome] ?? '', $max)
            : cleanString($_POST[$nome] ?? '', $max);
        if ($obrigatorio && $valor === '') {
            responderFormulario(422, sprintf('Preencha o campo "%s".', $rotulo));
        }
        $dados[$nome] = $valor;
    }

    if (isset($dados['whatsapp']) && normalizeBrazilianPhone($dados['whatsapp']) === null) {
        responderFormulario(422, 'Informe um WhatsApp válido com DDD, por exemplo (34) 99999-9999.');
    }
    if (filter_var($dados['email'], FILTER_VALIDATE_EMAIL) === false) {
        responderFormulario(422, 'Informe um e-mail válido.');
    }
    if (($dados['linkedin'] ?? '') !== '' && !preg_match('#^(https?://)?([a-z0-9-]+\.)*linkedin\.com/#i', $dados['linkedin'])) {
        responderFormulario(422, 'Informe o link do seu perfil no LinkedIn (linkedin.com/in/...).');
    }

    $anexo = isset($form['anexo']) ? lerCurriculo($form['anexo']) : null;
    encaminharFormulario($tipo, $form, $dados, $anexo);
}

function encaminharFormulario(string $tipo, array $form, array $dados, ?array $anexo): void
{
    if ($tipo === 'contato') {
        try {
            validateEnvironment();
        } catch (Throwable $exception) {
            error_log('Falha na configuração comercial: ' . $exception->getMessage());
            responderFormulario(503, 'O formulário está temporariamente indisponível. Fale com nossa equipe pelo WhatsApp.');
        }
        $lead = [
            'name' => $dados['nome'], 'phone' => $dados['whatsapp'], 'email' => $dados['email'],
            'subject' => $form['assunto'] . ' - ' . $dados['solucao'],
            'city' => '', 'profile' => $dados['solucao'], 'averageBill' => $dados['conta'],
            'formType' => 'contato-institucional', 'submissionId' => '', 'estimatedProject' => '',
        ];
        processLead(
            $lead,
            static fn (array $lead, ?int $personId = null, ?int $dealId = null, bool $crmFailed = false): bool
                => enviarFormulario($tipo, $form, $dados, null, $crmFailed),
            static fn (int $status, array $body) => concluir($tipo, $status, $body),
        );
        return;
    }

    if (!enviarFormulario($tipo, $form, $dados, $anexo)) {
        responderFormulario(503, 'O envio está temporariamente indisponível. Tente novamente em alguns instantes ou fale com nossa equipe pelo WhatsApp.');
    }
    concluir($tipo);
}

function concluir(string $tipo, int $status = 200, array $body = []): never
{
    $obrigado = formularios()[$tipo]['obrigado'] ?? '/';
    if (querJson()) {
        header('Content-Type: application/json; charset=utf-8');
        respond($status, array_merge($body, ['ok' => true, 'redirect' => $obrigado]));
    }
    header('Location: ' . $obrigado, true, 303);
    exit;
}

function limparTexto(mixed $valor, int $max): string
{
    if (!is_string($valor)) {
        return '';
    }
    $valor = str_replace(["\r\n", "\r"], "\n", trim($valor));
    $valor = preg_replace('/[^\P{C}\n\t]/u', '', $valor) ?? '';
    return function_exists('mb_substr') ? mb_substr($valor, 0, $max) : substr($valor, 0, $max);
}

function lerCurriculo(string $campo): array
{
    $arquivo = $_FILES[$campo] ?? null;
    $erro = is_array($arquivo) ? (int) ($arquivo['error'] ?? UPLOAD_ERR_NO_FILE) : UPLOAD_ERR_NO_FILE;
    if ($erro === UPLOAD_ERR_NO_FILE) {
        responderFormulario(422, 'Anexe o seu currículo em PDF ou Word.');
    }
    if ($erro === UPLOAD_ERR_INI_SIZE || $erro === UPLOAD_ERR_FORM_SIZE) {
        responderFormulario(413, 'O currículo tem mais do que o servidor aceita. Envie um arquivo de até 5 MB.');
    }
    if ($erro !== UPLOAD_ERR_OK || !is_uploaded_file((string) $arquivo['tmp_name'])) {
        error_log('Falha no upload do currículo: código ' . $erro);
        responderFormulario(400, 'Não foi possível receber o arquivo. Tente anexar novamente.');
    }
    if ((int) $arquivo['size'] > CURRICULO_MAX_BYTES) {
        responderFormulario(413, 'O currículo tem mais de 5 MB. Envie uma versão menor.');
    }

    $nomeOriginal = basename((string) $arquivo['name']);
    $extensao = strtolower(pathinfo($nomeOriginal, PATHINFO_EXTENSION));
    if (!isset(CURRICULO_EXTENSOES[$extensao])) {
        responderFormulario(422, 'Envie o currículo em PDF ou Word (.pdf, .doc ou .docx).');
    }
    $inicio = (string) file_get_contents((string) $arquivo['tmp_name'], false, null, 0, 8);
    $assinaturaOk = match ($extensao) {
        'pdf' => str_starts_with($inicio, '%PDF'),
        'docx' => str_starts_with($inicio, "PK\x03\x04"),
        'doc' => str_starts_with($inicio, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1"),
    };
    if (!$assinaturaOk) {
        responderFormulario(422, 'O arquivo não parece ser um PDF ou Word válido.');
    }

    $base = semAcentos(pathinfo($nomeOriginal, PATHINFO_FILENAME));
    $base = preg_replace('/[^A-Za-z0-9._-]+/', '-', $base) ?? '';
    $base = trim($base, '-.') ?: 'curriculo';
    return [
        'nome' => substr($base, 0, 80) . '.' . $extensao,
        'tipo' => CURRICULO_EXTENSOES[$extensao],
        'conteudo' => (string) file_get_contents((string) $arquivo['tmp_name']),
    ];
}

function semAcentos(string $texto): string
{
    if (class_exists('Normalizer')) {
        $decomposto = Normalizer::normalize($texto, Normalizer::FORM_D);
        if (is_string($decomposto)) {
            return preg_replace('/\p{Mn}+/u', '', $decomposto) ?? $texto;
        }
    }
    return strtr($texto, [
        'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'é' => 'e', 'ê' => 'e', 'è' => 'e', 'í' => 'i', 'ì' => 'i',
        'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ò' => 'o', 'ú' => 'u', 'ù' => 'u', 'ü' => 'u', 'ç' => 'c', 'ñ' => 'n',
        'Á' => 'A', 'À' => 'A', 'Â' => 'A', 'Ã' => 'A', 'É' => 'E', 'Ê' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ô' => 'O', 'Õ' => 'O',
        'Ú' => 'U', 'Ç' => 'C', 'Ñ' => 'N',
    ]);
}

function destinatarios(string $variavelEspecifica): array
{
    // RH must never fall back to the commercial recipient.
    $config = config($variavelEspecifica);
    $lista = [];
    foreach (preg_split('/[,;]/', (string) $config) ?: [] as $candidato) {
        $candidato = trim($candidato);
        if (filter_var($candidato, FILTER_VALIDATE_EMAIL) !== false) {
            $lista[] = $candidato;
        }
    }
    return array_values(array_unique($lista));
}

function enviarFormulario(string $tipo, array $form, array $dados, ?array $anexo, bool $crmFailed = false): bool
{
    $para = destinatarios($form['destino']);
    $de = config('LEAD_FROM_EMAIL');
    $deNome = cleanString(config('LEAD_FROM_NAME', 'Romasol Engenharia'), 100);
    if ($para === [] || $de === null || filter_var($de, FILTER_VALIDATE_EMAIL) === false) {
        error_log('Formulário de contato sem destinatário ou remetente válido no .env.');
        return false;
    }

    $linhas = '';
    if ($crmFailed) {
        $linhas .= '<tr><td colspan="2" style="padding:12px;color:#9a3412">Registro no CRM pendente. Cadastre este contato manualmente no SolarZ.</td></tr>';
    }
    foreach ($form['campos'] as $nome => [$rotulo]) {
        $valor = (string) ($dados[$nome] ?? '');
        if ($valor === '') {
            continue;
        }
        $linhas .= sprintf(
            '<tr><td style="padding:10px 12px;border-bottom:1px solid #e6e8f0;color:#4a536d;font-size:13px;font-weight:700;width:36%%;vertical-align:top">%s</td><td style="padding:10px 12px;border-bottom:1px solid #e6e8f0;color:#020854;font-size:14px;vertical-align:top">%s</td></tr>',
            escapeHtml($rotulo),
            nl2br(escapeHtml($valor)),
        );
    }
    if ($anexo !== null) {
        $linhas .= sprintf(
            '<tr><td style="padding:10px 12px;color:#4a536d;font-size:13px;font-weight:700;vertical-align:top">Currículo</td><td style="padding:10px 12px;color:#020854;font-size:14px">%s (anexado)</td></tr>',
            escapeHtml($anexo['nome']),
        );
    }

    $telefone = '55' . (normalizeBrazilianPhone($dados['whatsapp'] ?? '') ?? '');
    $recebido = (new DateTimeImmutable('now', new DateTimeZone('America/Sao_Paulo')))->format('d/m/Y \à\s H:i');
    $html = sprintf(
        '<!doctype html><html lang="pt-BR"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body style="margin:0;background:#f4f5fa;font-family:Arial,Helvetica,sans-serif;color:#020854"><table role="presentation" width="100%%" cellspacing="0" cellpadding="0" style="background:#f4f5fa;padding:24px 12px"><tr><td align="center"><table role="presentation" width="100%%" cellspacing="0" cellpadding="0" style="max-width:640px;background:#ffffff;border-radius:18px;overflow:hidden"><tr><td style="background:#020854;padding:28px 32px"><p style="margin:0 0 6px;color:#7fa2ff;font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:1.5px">%s</p><h1 style="margin:0;color:#ffffff;font-size:22px;line-height:1.3">%s</h1></td></tr><tr><td style="padding:28px 32px"><table role="presentation" width="100%%" cellspacing="0" cellpadding="0" style="border:1px solid #e6e8f0;border-radius:12px;overflow:hidden">%s</table><div style="margin-top:24px"><a href="https://wa.me/%s" style="display:inline-block;background:#25d366;color:#ffffff;text-decoration:none;font-size:14px;font-weight:700;padding:12px 20px;border-radius:10px">Chamar no WhatsApp</a></div><p style="margin:24px 0 0;color:#78819c;font-size:12px;line-height:1.6">Responda este e-mail para falar direto com %s.<br>Recebido em %s.</p></td></tr></table></td></tr></table></body></html>',
        match ($tipo) { 'contato' => 'Formulário de contato', 'newsletter' => 'Newsletter', default => 'Trabalhe Conosco' },
        escapeHtml($form['assunto']),
        $linhas,
        escapeHtml($telefone),
        escapeHtml($dados['nome'] ?? $dados['email']),
        escapeHtml($recebido),
    );

    if (!isset($dados['whatsapp'])) {
        $html = preg_replace('#<div style="margin-top:24px">.*?</div>#s', '', $html) ?? $html;
    }

    $assunto = sprintf('[Romasol] %s - %s', $form['assunto'], cleanString($dados['nome'] ?? $dados['email'], 120));
    $assunto = function_exists('mb_encode_mimeheader') ? mb_encode_mimeheader($assunto, 'UTF-8', 'B', "\r\n") : $assunto;
    $cabecalhos = [
        'MIME-Version: 1.0',
        sprintf('From: %s <%s>', $deNome, $de),
        sprintf('Reply-To: %s', $dados['email']),
        'X-Mailer: Romasol Formulario Endpoint',
    ];

    if ($anexo === null) {
        $cabecalhos[] = 'Content-Type: text/html; charset=UTF-8';
        $cabecalhos[] = 'Content-Transfer-Encoding: base64';
        $corpo = chunk_split(base64_encode($html), 76, "\r\n");
    } else {
        $limite = 'romasol-' . bin2hex(random_bytes(12));
        $cabecalhos[] = sprintf('Content-Type: multipart/mixed; boundary="%s"', $limite);
        $corpo = "--$limite\r\n"
            . "Content-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
            . chunk_split(base64_encode($html), 76, "\r\n")
            . "--$limite\r\n"
            . sprintf("Content-Type: %s; name=\"%s\"\r\n", $anexo['tipo'], $anexo['nome'])
            . "Content-Transfer-Encoding: base64\r\n"
            . sprintf("Content-Disposition: attachment; filename=\"%s\"\r\n\r\n", $anexo['nome'])
            . chunk_split(base64_encode($anexo['conteudo']), 76, "\r\n")
            . "--$limite--\r\n";
    }

    $enviado = mail(implode(', ', $para), $assunto, $corpo, implode("\r\n", $cabecalhos));
    if (!$enviado) {
        error_log(sprintf('O servidor de e-mail não aceitou o formulário "%s".', $tipo));
    }
    return $enviado;
}
