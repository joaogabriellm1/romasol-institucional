<?php

declare(strict_types=1);

if (!defined('ROMASOL_API_ENTRY')) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/solarz-diagnostics.php';
require_once __DIR__ . '/solarz-person.php';

class SolarzRequestException extends RuntimeException
{
    public function __construct(
        public readonly int $status,
        public readonly bool $duplicatePhone = false,
        public readonly bool $contactConflict = false,
    )
    {
        parent::__construct('O CRM recusou a solicitação.');
    }
}

function solarzRequest(string $path, array $payload, string $apiKey, string $apiBase, string $method = 'POST'): array
{
    if (!function_exists('curl_init')) {
        throw new RuntimeException('A extensão cURL do PHP não está disponível.');
    }

    if (!in_array($method, ['GET', 'POST'], true)) {
        throw new InvalidArgumentException('Método SolarZ não suportado.');
    }
    $query = $method === 'GET' && $payload !== []
        ? '?' . http_build_query($payload, '', '&', PHP_QUERY_RFC3986)
        : '';
    $curl = curl_init(rtrim($apiBase, '/') . $path . $query);
    if ($curl === false) {
        throw new RuntimeException('Não foi possível iniciar a comunicação com o CRM.');
    }

    $options = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_HTTPHEADER => [
            'Accept: application/json',
            'Content-Type: application/json',
            'authorization: ' . $apiKey,
        ],
    ];
    if ($method === 'GET') {
        $options[CURLOPT_HTTPGET] = true;
    } else {
        $encodedPayload = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($encodedPayload)) {
            curl_close($curl);
            throw new RuntimeException('Não foi possível serializar os dados do lead.');
        }
        $options[CURLOPT_POST] = true;
        $options[CURLOPT_POSTFIELDS] = $encodedPayload;
    }
    curl_setopt_array($curl, $options);

    $responseBody = curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
    $curlError = curl_error($curl);
    curl_close($curl);

    if ($responseBody === false) {
        error_log('SolarZ falha de rede em ' . $path . '. Detalhes: '
            . solarzErrorDetails(['message' => $curlError], $payload, $apiKey));
        throw new SolarzRequestException(0);
    }

    $decoded = json_decode($responseBody, true);
    if ($status < 200 || $status >= 300) {
        error_log(sprintf(
            'SolarZ respondeu HTTP %d em %s. Detalhes: %s',
            $status,
            $path,
            solarzErrorDetails($decoded, $payload, $apiKey),
        ));
        $duplicatePhone = $status === 400 && $method === 'POST' && $path === '/external/client/person'
            && is_array($decoded) && is_string($decoded['message'] ?? null)
            && preg_match('/já existe uma pessoa com o telefone informado/iu', $decoded['message']) === 1;
        $contactConflict = $status === 400 && $method === 'POST' && $path === '/external/client/person'
            && is_array($decoded) && is_string($decoded['message'] ?? null)
            && preg_match('/já existe uma pessoa com (?:o )?(?:telefone|e-?mail|cpf|identificador) informado/iu', $decoded['message']) === 1;
        throw new SolarzRequestException($status, $duplicatePhone, $contactConflict);
    }

    if (!is_array($decoded)) {
        throw new RuntimeException('O CRM devolveu uma resposta inválida.');
    }
    if ($method === 'GET' && array_key_exists('content', $decoded)) {
        // Associative decoding turns {} into []; do not mistake a malformed
        // page for an empty search and proceed to create a duplicate person.
        $pageBody = json_decode($responseBody);
        if (!is_object($pageBody) || !is_array($pageBody->content ?? null)) {
            throw new RuntimeException('O CRM devolveu uma lista de pessoas inválida.');
        }
    }

    return $decoded;
}

function addCustomField(array &$fields, string $environmentName, string $value): void
{
    $fieldId = optionalPositiveInteger($environmentName);
    if ($fieldId !== null && $value !== '') {
        $fields[] = [
            'dealCustomFieldId' => $fieldId,
            'value' => $value,
        ];
    }
}

function createSolarzPerson(array $lead, string $apiKey, string $apiBase): int
{
    $payload = [
        'name' => $lead['name'],
        'phone' => $lead['phone'],
    ];

    if ($lead['email'] !== '') {
        $payload['email'] = $lead['email'];
    }

    $responsibleSellerId = optionalPositiveInteger('SOLARZ_RESPONSIBLE_SELLER_ID');
    if ($responsibleSellerId !== null) {
        $payload['responsibleSellerId'] = $responsibleSellerId;
    }

    $person = solarzRequest('/external/client/person', $payload, $apiKey, $apiBase);
    $personId = isset($person['id']) ? (int) $person['id'] : 0;
    if ($personId < 1) {
        throw new RuntimeException('O CRM não devolveu o identificador da pessoa.');
    }

    return $personId;
}

function buildSolarzDealPayload(array $lead, int $personId): array
{
    $pipelineId = optionalPositiveInteger('SOLARZ_PIPELINE_ID');
    if ($pipelineId === null) {
        throw new RuntimeException('SOLARZ_PIPELINE_ID deve ser um inteiro positivo.');
    }

    $dealNameParts = [$lead['subject'], $lead['name']];
    if ($lead['city'] !== '') {
        $dealNameParts[] = $lead['city'];
    }

    $payload = [
        'name' => cleanString(implode(' - ', $dealNameParts), 240),
        'pipelineId' => $pipelineId,
        'personId' => $personId,
    ];

    if ($lead['submissionId'] !== '') {
        $payload['externalId'] = $lead['submissionId'];
    }

    $dealValue = parseBrlCurrency($lead['estimatedProject']);
    if ($dealValue !== null) {
        $payload['value'] = $dealValue;
    }

    $optionalDealIds = [
        'pipelineStageId' => 'SOLARZ_PIPELINE_STAGE_ID',
        'ownerId' => 'SOLARZ_OWNER_ID',
        'referralSourceId' => 'SOLARZ_REFERRAL_SOURCE_ID',
    ];
    foreach ($optionalDealIds as $payloadKey => $environmentName) {
        $id = optionalPositiveInteger($environmentName);
        if ($id !== null) {
            $payload[$payloadKey] = $id;
        }
    }

    $customFields = [];
    addCustomField($customFields, 'SOLARZ_CITY_CUSTOM_FIELD_ID', $lead['city']);
    addCustomField($customFields, 'SOLARZ_PROFILE_CUSTOM_FIELD_ID', $lead['profile']);
    addCustomField($customFields, 'SOLARZ_AVERAGE_BILL_CUSTOM_FIELD_ID', $lead['averageBill']);
    addCustomField($customFields, 'SOLARZ_FORM_SOURCE_CUSTOM_FIELD_ID', $lead['formType']);
    if ($customFields !== []) {
        $payload['dealCustomFieldValues'] = $customFields;
    }

    $triggerAutomation = config('SOLARZ_TRIGGER_AUTOMATION');
    if ($triggerAutomation !== null) {
        $payload['triggerAutomation'] = filter_var($triggerAutomation, FILTER_VALIDATE_BOOLEAN);
    }

    return $payload;
}

function createSolarzDeal(
    array $lead,
    int $personId,
    string $apiKey,
    string $apiBase,
): int {
    $payload = buildSolarzDealPayload($lead, $personId);
    $deal = solarzRequest('/external/deal', $payload, $apiKey, $apiBase);
    $dealId = isset($deal['id']) ? (int) $deal['id'] : 0;
    if ($dealId < 1) {
        throw new RuntimeException('O CRM não devolveu o identificador do negócio.');
    }

    return $dealId;
}
