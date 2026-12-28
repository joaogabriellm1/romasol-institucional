<?php

declare(strict_types=1);

if (!defined('ROMASOL_API_ENTRY')) {
    http_response_code(404);
    exit;
}

function solarzErrorDetails(mixed $response, array $payload, string $apiKey): string
{
    if (!is_array($response)) {
        return 'Resposta sem detalhes JSON de validação.';
    }

    // Never log raw responses, request bodies, headers or rejectedValue.
    $redactions = [$apiKey];
    array_walk_recursive($payload, static function (mixed $value) use (&$redactions): void {
        if (is_string($value) && trim($value) !== '') {
            $redactions[] = trim($value);
            if (preg_match('/^\+?[\d\s().\/-]+$/', $value)) {
                $redactions[] = preg_replace('/\D/', '', $value);
            }
        }
    });
    $redactions = array_values(array_filter(array_unique($redactions), static fn ($value) => $value !== ''));
    usort($redactions, static fn ($left, $right) => strlen($right) <=> strlen($left));

    $allowedKeys = array_merge([
        'message', 'error', 'detail', 'title', 'code', 'reason', 'description',
        'defaultMessage', 'field', 'property', 'errors', 'violations',
        'fieldErrors', 'validationErrors', 'details',
        // Also accept validation maps keyed by documented person/deal fields.
        'name', 'phone', 'email', 'identifier', 'jobPosition', 'organizationId',
        'responsibleSellerId', 'pipedriveId', 'address', 'pipelineId',
        'pipelineStageId', 'personId', 'ownerId', 'referralSourceId',
    ], array_keys($payload));

    $remaining = 40;
    $filter = static function (mixed $value, int $depth = 0) use (&$filter, &$remaining, $allowedKeys, $redactions): mixed {
        if ($remaining-- <= 0 || $depth > 5) {
            return null;
        }
        if (is_array($value)) {
            $result = [];
            foreach ($value as $key => $item) {
                if ($remaining <= 0) {
                    break;
                }
                if (!is_int($key) && !in_array($key, $allowedKeys, true)) {
                    continue;
                }
                $filtered = $filter($item, $depth + 1);
                if ($filtered !== null && $filtered !== []) {
                    // Keep only trusted field names, never arbitrary response keys.
                    $result[$key] = $filtered;
                }
            }
            return $result;
        }
        if (!is_scalar($value)) {
            return null;
        }
        $text = (string) $value;
        // Duplicate errors can append the existing person's name, not present
        // in our payload. Keep the reason, never the other contact's identity.
        $text = preg_replace(
            '/(já existe uma pessoa com (?:o )?(?:telefone|e-?mail|cpf|identificador) informado)\s*:.*$/isu',
            '$1: [cadastro oculto].',
            $text,
        ) ?? '';
        foreach ($redactions as $secret) {
            $text = preg_replace('/' . preg_quote($secret, '/') . '/iu', '[oculto]', $text)
                ?? str_ireplace($secret, '[oculto]', $text);
            $text = str_ireplace(rawurlencode($secret), '[oculto]', $text);
        }
        $text = preg_replace('/\bBearer\s+[^\s,;]+/i', 'Bearer [oculto]', $text) ?? '';
        $text = preg_replace('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', '[email oculto]', $text) ?? '';
        $text = preg_replace('/(?<!\w)\+?\d[\d\s().\/-]{6,}\d(?!\w)/', '[número oculto]', $text) ?? '';
        $text = preg_replace('/[\x00-\x1F\x7F]+/', ' ', $text) ?? '';
        return substr($text, 0, 400);
    };

    $details = $filter($response);
    if ($details === []) {
        return 'Resposta JSON sem detalhes de validação reconhecidos.';
    }
    $encoded = json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    return is_string($encoded) ? substr($encoded, 0, 2000) : 'Detalhes de validação indisponíveis.';
}
