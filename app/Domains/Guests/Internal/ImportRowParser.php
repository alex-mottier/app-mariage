<?php

declare(strict_types=1);

namespace App\Domains\Guests\Internal;

use App\Domains\Core\Public\PersonKind;
use App\Domains\Guests\Public\Data\ColumnMapping;
use App\Domains\Guests\Public\Data\HouseholdInput;
use App\Domains\Guests\Public\Data\HouseholdMemberInput;
use Illuminate\Support\Facades\Validator;

/**
 * Transforme les lignes d'un tableur en foyers à créer, selon la correspondance des colonnes. Une ligne invalide est écartée
 * (et signalée par son numéro et un code, jamais par sa valeur) sans empêcher les autres. Les mêmes règles que le formulaire
 * du foyer (longueurs, e-mail, téléphone).
 *
 * Regroupement : les lignes qui portent le même foyer (sans tenir compte de la casse) forment un foyer ; une ligne sans foyer
 * en forme un à elle seule, nommé d'après son nom (ou son prénom). Le contact et l'adresse du foyer sont ceux de sa première ligne qui en a un.
 *
 * Cellule dangereuse (S15) : une valeur qui commence par `=`, `@` ou `-`, ou par `+` hors téléphone, serait lue comme une formule
 * par un tableur qui rouvrirait l'export ; la ligne est refusée (`unsafe_cell`). Le lecteur a déjà retiré les tabulations
 * et retours chariot de tête.
 */
final readonly class ImportRowParser
{
    public const string FIRST_NAME_MISSING = 'first_name_missing';

    public const string TOO_LONG = 'too_long';

    public const string UNSAFE_CELL = 'unsafe_cell';

    public const string EMAIL_INVALID = 'email_invalid';

    public const string PHONE_INVALID = 'phone_invalid';

    public const string KIND_INVALID = 'kind_invalid';

    public const string HOUSEHOLD_FULL = 'household_full';

    /** Même plafond que le formulaire du foyer (`SaveHouseholdRequest::ADDRESS_MAX`). */
    private const int ADDRESS_MAX = 300;

    /** Même motif que le formulaire du foyer (`SaveHouseholdRequest`). */
    private const string PHONE_PATTERN = '/^\+?[0-9 ().\/-]{6,32}$/';

    private const array ADULT = ['', 'adulte', 'adult', 'a', 'adultes'];

    private const array CHILD = ['enfant', 'child', 'e', 'c', 'enf', 'kid', 'enfants', 'children'];

    /**
     * @param  list<list<string>>  $rows
     */
    public function __invoke(array $rows, ColumnMapping $mapping, bool $hasHeader, int $maxHouseholdMembers): ParsedImport
    {
        /** @var array<string, list<HouseholdMemberInput>> $members */
        $members = [];
        /** @var array<string, string> $names */
        $names = [];
        /** @var array<string, string> $addresses */
        $addresses = [];
        /** @var list<array{row: int, reason: string}> $problems */
        $problems = [];

        foreach ($rows as $index => $row) {
            if ($index === 0 && $hasHeader) {
                continue;
            }

            $cells = $this->cells($row, $mapping);

            if (implode('', $cells) === '') {
                continue;
            }

            $number = $index + 1;
            $problem = $this->problemOf($cells);

            if ($problem !== null) {
                $problems[] = ['row' => $number, 'reason' => $problem];

                continue;
            }

            $key = $cells['household'] === '' ? "row:{$number}" : 'household:'.mb_strtolower($cells['household']);

            if (count($members[$key] ?? []) >= $maxHouseholdMembers) {
                $problems[] = ['row' => $number, 'reason' => self::HOUSEHOLD_FULL];

                continue;
            }

            $names[$key] ??= $cells['household'] !== '' ? $cells['household'] : ($cells['last_name'] !== '' ? $cells['last_name'] : $cells['first_name']);
            if ($cells['address'] !== '') {
                $addresses[$key] ??= $cells['address'];
            }

            $members[$key][] = new HouseholdMemberInput(
                null,
                $cells['first_name'],
                $cells['last_name'] === '' ? null : $cells['last_name'],
                in_array(mb_strtolower($cells['kind']), self::CHILD, true) ? PersonKind::Child : PersonKind::Adult,
                $cells['email'] === '' ? null : $cells['email'],
                $cells['phone'] === '' ? null : $cells['phone'],
            );
        }

        $households = [];

        foreach ($members as $key => $list) {
            $households[] = new HouseholdInput(
                $names[$key],
                $this->firstFilled(array_map(fn (HouseholdMemberInput $member): ?string => $member->email, $list)),
                $this->firstFilled(array_map(fn (HouseholdMemberInput $member): ?string => $member->phone, $list)),
                $list,
                address: $addresses[$key] ?? null,
            );
        }

        return new ParsedImport($households, $problems);
    }

    /**
     * @param  list<string>  $row
     * @return array{first_name: string, last_name: string, household: string, kind: string, email: string, phone: string, address: string}
     */
    private function cells(array $row, ColumnMapping $mapping): array
    {
        $at = static fn (?int $column): string => $column === null ? '' : ($row[$column] ?? '');

        return [
            'first_name' => $at($mapping->firstName),
            'last_name' => $at($mapping->lastName),
            'household' => $at($mapping->household),
            'kind' => $at($mapping->kind),
            'email' => $at($mapping->email),
            'phone' => $at($mapping->phone),
            'address' => $at($mapping->address),
        ];
    }

    /**
     * @param  array{first_name: string, last_name: string, household: string, kind: string, email: string, phone: string, address: string}  $cells
     */
    private function problemOf(array $cells): ?string
    {
        foreach ($cells as $field => $value) {
            if ($this->looksLikeFormula($value, $field === 'phone')) {
                return self::UNSAFE_CELL;
            }
        }

        if ($cells['first_name'] === '') {
            return self::FIRST_NAME_MISSING;
        }

        if (mb_strlen($cells['first_name']) > 100 || mb_strlen($cells['last_name']) > 100 || mb_strlen($cells['household']) > 120 || mb_strlen($cells['address']) > self::ADDRESS_MAX) {
            return self::TOO_LONG;
        }

        if (! in_array(mb_strtolower($cells['kind']), [...self::ADULT, ...self::CHILD], true)) {
            return self::KIND_INVALID;
        }

        if ($cells['email'] !== '' && Validator::make(['email' => $cells['email']], ['email' => ['email:rfc', 'max:254']])->fails()) {
            return self::EMAIL_INVALID;
        }

        if ($cells['phone'] !== '' && preg_match(self::PHONE_PATTERN, $cells['phone']) !== 1) {
            return self::PHONE_INVALID;
        }

        return null;
    }

    private function looksLikeFormula(string $value, bool $isPhone): bool
    {
        if ($value === '') {
            return false;
        }

        $first = $value[0];

        return $first === '=' || $first === '@' || $first === '-' || ($first === '+' && ! $isPhone);
    }

    /**
     * @param  list<string|null>  $values
     */
    private function firstFilled(array $values): ?string
    {
        foreach ($values as $value) {
            if ($value !== null) {
                return $value;
            }
        }

        return null;
    }
}
