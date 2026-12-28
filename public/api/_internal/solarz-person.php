<?php

declare(strict_types=1);

if (!defined('ROMASOL_API_ENTRY')) {
    http_response_code(404);
    exit;
}

class SolarzContactConflictException extends RuntimeException
{
    public const CLIENT_MESSAGE = 'Não foi possível identificar seu cadastro com segurança. Fale com nossa equipe pelo WhatsApp para concluir o atendimento.';

    public function __construct(string $reason = 'Mais de uma pessoa corresponde ao telefone informado.')
    {
        parent::__construct($reason);
    }
}

function solarzPhonesMatch(string $left, string $right): bool
{
    $canonical = static function (string $phone): ?string {
        $digits = normalizeBrazilianPhone($phone);
        if ($digits === null) {
            return null;
        }
        // Only mobile numbers: never equate a landline with a prefixed 9.
        if (preg_match('/^[1-9][0-9]9[6-9][0-9]{7}$/', $digits)) {
            $digits = substr($digits, 0, 2) . substr($digits, 3);
        }
        return $digits;
    };
    $normalizedLeft = $canonical($left);
    return $normalizedLeft !== null && $normalizedLeft === $canonical($right);
}

function findSolarzPersonByPhone(string $phone, string $apiKey, string $apiBase): ?int
{
    $digits = normalizeBrazilianPhone($phone);
    if ($digits === null) {
        throw new InvalidArgumentException('Telefone inválido para consultar o CRM.');
    }

    $matchedIds = [];
    // The API allows partial matches. Check every page and never pick the first
    // result blindly. Stop safely if a response cannot be fully disambiguated.
    for ($page = 0; $page < 5; $page++) {
        $result = solarzRequest('/v2/open-api/client/persons', [
            'phone' => $digits, 'page' => $page, 'size' => 50,
        ], $apiKey, $apiBase, 'GET');
        if (!isset($result['content']) || !is_array($result['content']) || !array_is_list($result['content'])) {
            throw new RuntimeException('O CRM devolveu uma lista de pessoas inválida.');
        }
        if (isset($result['number']) && $result['number'] !== $page) {
            throw new RuntimeException('O CRM devolveu uma página de pessoas inesperada.');
        }
        foreach ($result['content'] as $person) {
            if (!is_array($person)) {
                throw new RuntimeException('O CRM devolveu um cadastro inválido.');
            }
            if (!is_string($person['phone'] ?? null) || !solarzPhonesMatch($digits, $person['phone'])) {
                continue;
            }
            $rawId = $person['id'] ?? null;
            $id = is_int($rawId) || is_string($rawId)
                ? filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
                : false;
            if ($id === false) {
                throw new RuntimeException('O CRM não devolveu o identificador da pessoa encontrada.');
            }
            $matchedIds[$id] = true;
            if (count($matchedIds) > 1) {
                throw new SolarzContactConflictException();
            }
        }

        if (isset($result['totalPages']) && (!is_int($result['totalPages']) || $result['totalPages'] < 0)) {
            throw new RuntimeException('O CRM devolveu um total de páginas inválido.');
        }
        if (array_key_exists('last', $result)) {
            if (!is_bool($result['last'])) {
                throw new RuntimeException('O CRM devolveu uma paginação de pessoas inválida.');
            }
            $last = $result['last'];
        } elseif (isset($result['totalPages']) && is_int($result['totalPages']) && $result['totalPages'] >= 0) {
            $last = $page + 1 >= $result['totalPages'];
        } else {
            throw new RuntimeException('O CRM devolveu uma paginação de pessoas inválida.');
        }
        if (isset($result['totalPages']) && ($last !== ($page + 1 >= $result['totalPages'])
            || ($result['totalPages'] === 0 && $result['content'] !== []))) {
            throw new RuntimeException('O CRM devolveu uma paginação de pessoas inconsistente.');
        }
        if ($last) {
            return $matchedIds === [] ? null : (int) array_key_first($matchedIds);
        }
        if ($result['content'] === []) {
            throw new RuntimeException('O CRM devolveu uma página vazia antes do fim da consulta.');
        }
    }
    throw new SolarzContactConflictException('A consulta de pessoas ultrapassou o limite seguro de páginas.');
}

function findOrCreateSolarzPerson(array $lead, string $apiKey, string $apiBase): int
{
    $personId = findSolarzPersonByPhone($lead['phone'], $apiKey, $apiBase);
    if ($personId !== null) {
        return $personId;
    }
    try {
        return createSolarzPerson($lead, $apiKey, $apiBase);
    } catch (SolarzRequestException $exception) {
        if (!$exception->duplicatePhone) {
            throw $exception;
        }
        // Another submission may have created the contact between GET and POST.
        $personId = findSolarzPersonByPhone($lead['phone'], $apiKey, $apiBase);
        if ($personId !== null) {
            return $personId;
        }
        throw new SolarzContactConflictException('A duplicidade de telefone não pôde ser resolvida pela consulta.');
    }
}
