<?php

declare(strict_types=1);

namespace App\Domains\Guests\Internal;

use App\Domains\Guests\Public\Data\ColumnMapping;
use Illuminate\Support\Str;

/**
 * Propose la correspondance des colonnes d'après la ligne d'en-têtes (« Prénom », « Nom de famille », « Foyer », « E-mail »,
 * « Tél. »… et leurs équivalents anglais). Un en-tête se compare sans accent, sans majuscule ni ponctuation. Une colonne
 * ne sert qu'à un champ ; ce qui n'est pas reconnu reste sans colonne, l'utilisateur corrige dans l'aperçu.
 */
final readonly class ColumnGuesser
{
    /**
     * Champ => en-têtes reconnus tels quels. L'ordre compte : un champ pris par un en-tête n'est pas repris par un autre.
     *
     * @var array<string, list<string>>
     */
    private const array EXACT = [
        'first_name' => ['prenom', 'prenoms', 'firstname', 'first', 'givenname', 'name1'],
        'household' => ['foyer', 'famille', 'household', 'family', 'menage'],
        'last_name' => ['nom', 'nomdefamille', 'lastname', 'last', 'surname', 'familyname', 'name2'],
        'kind' => ['type', 'age', 'categorie', 'kind', 'adulteenfant', 'adultchild', 'statut'],
        'email' => ['email', 'mail', 'courriel', 'emailaddress', 'adresseemail', 'adressemail', 'adresseelectronique'],
        'phone' => ['telephone', 'tel', 'mobile', 'portable', 'phone', 'gsm', 'numerodetelephone', 'numero'],
        'address' => ['adresse', 'adressepostale', 'adressedufoyer', 'rue', 'address', 'postaladdress', 'streetaddress', 'street', 'homeaddress'],
    ];

    /**
     * Fragments d'un en-tête plus long (« Nom du foyer », « Numéro de téléphone mobile »), cherchés après les en-têtes exacts.
     *
     * @var array<string, list<string>>
     */
    private const array CONTAINS = [
        'household' => ['foyer', 'famille', 'household'],
        'first_name' => ['prenom', 'firstname'],
        'email' => ['mail', 'courriel'],
        'phone' => ['telephone', 'mobile', 'portable', 'phone'],
        'last_name' => ['lastname', 'surname'],
        'address' => ['adresse', 'address', 'street'],
    ];

    /** Un en-tête qui parle de courrier électronique n'est jamais une adresse postale (« Adresse e-mail 2 »). */
    private const array NOT_POSTAL = ['mail', 'courriel', 'electronique'];

    /**
     * @param  list<string>  $headers
     */
    public function __invoke(array $headers): ColumnMapping
    {
        $normalized = array_map(fn (string $header): string => (string) preg_replace('/[^a-z0-9]/', '', Str::lower(Str::ascii($header))), $headers);
        $chosen = array_fill_keys(array_keys(self::EXACT), null);
        $taken = [];

        foreach (self::EXACT as $field => $names) {
            foreach ($normalized as $index => $header) {
                if (! isset($taken[$index]) && in_array($header, $names, true)) {
                    $chosen[$field] = $index;
                    $taken[$index] = true;
                    break;
                }
            }
        }

        foreach (self::CONTAINS as $field => $fragments) {
            if ($chosen[$field] !== null) {
                continue;
            }

            foreach ($normalized as $index => $header) {
                if (! isset($taken[$index]) && $this->containsAny($header, $fragments) && ! ($field === 'address' && $this->containsAny($header, self::NOT_POSTAL))) {
                    $chosen[$field] = $index;
                    $taken[$index] = true;
                    break;
                }
            }
        }

        return ColumnMapping::fromColumns($chosen);
    }

    /**
     * @param  list<string>  $fragments
     */
    private function containsAny(string $header, array $fragments): bool
    {
        foreach ($fragments as $fragment) {
            if (str_contains($header, $fragment)) {
                return true;
            }
        }

        return false;
    }
}
