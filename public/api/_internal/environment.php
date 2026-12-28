<?php

declare(strict_types=1);

if (!defined('ROMASOL_API_ENTRY')) {
    http_response_code(404);
    exit;
}

// Single source of the path, also consulted by the deployment script.
// Production can live under www/energia-solar; private stays outside www.
// Local public/dist continue to use their sibling private directory.
function environmentFilePath(?string $publicDirectory = null): string
{
    $publicDirectory ??= dirname(__DIR__, 2);
    $directory = $publicDirectory;
    while (dirname($directory) !== $directory) {
        if (basename($directory) === 'www') {
            return dirname($directory) . '/private/.env';
        }
        $directory = dirname($directory);
    }
    return dirname($publicDirectory) . '/private/.env';
}

function loadEnvironment(?string $path = null): void
{
    $path ??= environmentFilePath();
    if (!@is_readable($path)) {
        throw new RuntimeException('Arquivo .env inacessível. Verifique permissões e open_basedir.');
    }

    $lines = @file($path, FILE_IGNORE_NEW_LINES);
    if ($lines === false) {
        throw new RuntimeException('Não foi possível ler o arquivo .env.');
    }

    // Parse completely before changing configuration. Do not evaluate shell
    // expressions or interpolate other variables in credentials.
    $values = [];
    foreach ($lines as $index => $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }

        if (!preg_match('/^([A-Z_][A-Z0-9_]*)\s*=\s*(.*)$/', $line, $matches)) {
            throw new RuntimeException('Sintaxe inválida no .env, linha ' . ($index + 1) . '.');
        }

        [, $name, $value] = $matches;
        if (str_starts_with($value, '"')) {
            try {
                $value = json_decode($value, true, 512, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                // Never include the invalid credential in logs or responses.
                throw new RuntimeException('Valor inválido no .env, linha ' . ($index + 1) . '.');
            }
            if (!is_string($value)) {
                throw new RuntimeException('Valor inválido no .env, linha ' . ($index + 1) . '.');
            }
        } elseif (str_starts_with($value, "'")) {
            if (strlen($value) < 2 || !str_ends_with($value, "'")) {
                throw new RuntimeException('Valor inválido no .env, linha ' . ($index + 1) . '.');
            }
            $value = substr($value, 1, -1);
        }

        $values[$name] = $value;
    }

    foreach ($values as $name => $value) {
        $_ENV[$name] = $value;
    }
}

function config(string $name, ?string $default = null): ?string
{
    $value = getenv($name);
    if ($value !== false && trim($value) !== '') {
        return trim($value);
    }

    if (isset($_ENV[$name]) && trim((string) $_ENV[$name]) !== '') {
        return trim((string) $_ENV[$name]);
    }

    return $default;
}

function validateEnvironment(): void
{
    foreach (['LEAD_NOTIFICATION_EMAIL', 'LEAD_FROM_EMAIL'] as $name) {
        if (config($name) === null) {
            throw new RuntimeException('Configuração obrigatória ausente: ' . $name . '.');
        }
    }

    $emailOnly = filter_var(config('LEAD_EMAIL_ONLY', 'false'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
    if ($emailOnly === null) {
        throw new RuntimeException('LEAD_EMAIL_ONLY deve ser um booleano válido.');
    }
    if (!$emailOnly && config('SOLARZ_API_KEY') === null) {
        throw new RuntimeException('Configuração obrigatória ausente: SOLARZ_API_KEY.');
    }
    if (!$emailOnly) {
        $pipelineId = config('SOLARZ_PIPELINE_ID');
        if ($pipelineId === null || filter_var($pipelineId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
            throw new RuntimeException('SOLARZ_PIPELINE_ID deve ser um inteiro positivo.');
        }
        $stageId = config('SOLARZ_PIPELINE_STAGE_ID');
        if ($stageId !== null && filter_var($stageId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
            throw new RuntimeException('SOLARZ_PIPELINE_STAGE_ID deve ser um inteiro positivo.');
        }
    }
}
