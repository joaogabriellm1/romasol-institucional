<?php

declare(strict_types=1);

if (!defined('ROMASOL_API_ENTRY')) {
    http_response_code(404);
    exit;
}

const SOLARZ_DEFAULT_API_BASE = 'https://api.crm.solarz.com.br/api';
const MAX_REQUEST_BYTES = 32768;

require_once __DIR__ . '/environment.php';

function respond(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function cleanString(mixed $value, int $maxLength = 255): string
{
    if (!is_string($value)) {
        return '';
    }

    $value = preg_replace('/\s+/u', ' ', trim($value));
    if (!is_string($value)) {
        return '';
    }

    return function_exists('mb_substr')
        ? mb_substr($value, 0, $maxLength)
        : substr($value, 0, $maxLength);
}

function optionalPositiveInteger(string $name): ?int
{
    $value = config($name);
    if ($value === null || !ctype_digit($value) || (int) $value < 1) {
        return null;
    }

    return (int) $value;
}

function normalizeBrazilianPhone(string $phone): ?string
{
    $phone = trim($phone);
    if (!preg_match('/^(?:\+55\s*)?[0-9\s().-]+$/', $phone)) {
        return null;
    }
    $digits = preg_replace('/\D/', '', $phone) ?? '';
    if (str_starts_with($phone, '+') && !in_array(strlen($digits), [12, 13], true)) {
        return null;
    }
    if ((strlen($digits) === 12 || strlen($digits) === 13) && str_starts_with($digits, '55')) {
        $digits = substr($digits, 2);
    }
    return preg_match('/^[1-9][0-9]{9,10}$/', $digits) ? $digits : null;
}

function parseBrlCurrency(string $value): ?float
{
    $normalized = preg_replace('/[^0-9,.-]/', '', $value);
    if (!is_string($normalized) || $normalized === '') {
        return null;
    }

    $normalized = str_replace('.', '', $normalized);
    $normalized = str_replace(',', '.', $normalized);
    if (!is_numeric($normalized)) {
        return null;
    }

    $amount = (float) $normalized;
    return $amount > 0 ? $amount : null;
}
