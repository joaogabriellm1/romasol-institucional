<?php
declare(strict_types=1);

// php -n disables cURL; disabling mail lets this fixture intercept all delivery.
define('ROMASOL_API_ENTRY', true);
foreach (['CURLOPT_POST', 'CURLOPT_RETURNTRANSFER', 'CURLOPT_CONNECTTIMEOUT',
    'CURLOPT_TIMEOUT', 'CURLOPT_HTTPHEADER', 'CURLOPT_POSTFIELDS', 'CURLINFO_HTTP_CODE',
    'CURLOPT_HTTPGET'] as $index => $name) {
    define($name, $index + 1);
}
if (!function_exists('ctype_digit')) {
    function ctype_digit(mixed $value): bool { return is_string($value) && preg_match('/^[0-9]+$/D', $value) === 1; }
}
$scenario = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
$requests = [];
$emails = [];
function curl_init(string $url): object { return (object) ['url' => $url, 'options' => []]; }
function curl_setopt_array(object $curl, array $options): bool { $curl->options = $options; return true; }
function curl_exec(object $curl): string|false
{
    $GLOBALS['requests'][] = [
        'path' => parse_url($curl->url, PHP_URL_PATH),
        'body' => isset($curl->options[CURLOPT_POSTFIELDS]) ? json_decode($curl->options[CURLOPT_POSTFIELDS], true) : null,
    ];
    if (!empty($GLOBALS['scenario']['crmFailure'])) return false;
    if (isset($curl->options[CURLOPT_HTTPGET])) return '{"content":[],"last":true,"number":0}';
    return '{"id":123}';
}
function curl_getinfo(object $curl, int $option): int { return 200; }
function curl_error(object $curl): string { return 'Simulated CRM outage'; }
function curl_close(object $curl): void {}
function mail(string $to, string $subject, string $message, string $headers): bool
{
    $GLOBALS['emails'][] = compact('to', 'subject', 'message', 'headers');
    return empty($GLOBALS['scenario']['emailFailure']);
}
require __DIR__ . '/../../public/api/_internal/bootstrap.php';
require __DIR__ . '/../../public/api/_internal/email.php';
require __DIR__ . '/../../public/api/_internal/solarz.php';
require __DIR__ . '/../../public/api/_internal/lead-service.php';
require __DIR__ . '/../../public/api/_internal/formulario.php';
$_ENV = array_merge([
    'SOLARZ_API_KEY' => 'fake-key', 'SOLARZ_API_BASE' => 'https://unused.invalid/api',
    'SOLARZ_PIPELINE_ID' => '18542', 'LEAD_EMAIL_ONLY' => 'false',
    'LEAD_NOTIFICATION_EMAIL' => 'commercial@example.com', 'LEAD_FROM_EMAIL' => 'sender@example.com',
    'CURRICULO_NOTIFICATION_EMAIL' => 'rh@romasolengenharia.com.br',
    // This legacy override must no longer divert commercial contact emails.
    'CONTATO_NOTIFICATION_EMAIL' => 'old-recipient@example.com',
], $scenario['env'] ?? []);
$_SERVER['HTTP_ACCEPT'] = 'application/json';
$tipo = $scenario['type'] ?? 'contato';
$dados = [
    'nome' => 'Pessoa de teste', 'whatsapp' => '(11) 98765-4321', 'email' => 'person@example.com',
    'solucao' => 'Energia Solar', 'conta' => 'R$ 450,00', 'mensagem' => 'Preciso de um orçamento.',
    'cidade' => 'Uberlândia / MG', 'area' => 'Engenharia', 'linkedin' => '',
];
if ($tipo === 'newsletter') $dados = ['email' => 'subscriber@example.com'];
http_response_code(200);
ob_start();
register_shutdown_function(static function (): void {
    $output = ob_get_clean();
    echo json_encode([
        'status' => http_response_code(), 'result' => json_decode($output, true),
        'requests' => $GLOBALS['requests'], 'emails' => $GLOBALS['emails'],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
});
if ($tipo === 'simulator') {
    processLead([
        'name' => $dados['nome'], 'phone' => $dados['whatsapp'], 'email' => $dados['email'],
        'subject' => 'Simulador institucional', 'city' => '', 'profile' => 'Residencial',
        'averageBill' => 'R$ 450,00', 'formType' => 'simulator', 'submissionId' => '', 'estimatedProject' => '',
    ]);
} elseif (!empty($scenario['validate'])) {
    $_POST = array_merge(['_tipo' => $tipo], $scenario['post'] ?? []);
    processarFormulario();
} else {
    $anexo = $tipo === 'trabalhe-conosco' ? ['nome' => 'curriculo.pdf', 'tipo' => 'application/pdf', 'conteudo' => '%PDF-mock'] : null;
    encaminharFormulario($tipo, formularios()[$tipo], $dados, $anexo);
}
