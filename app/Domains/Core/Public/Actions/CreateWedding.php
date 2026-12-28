<?php

declare(strict_types=1);

namespace App\Domains\Core\Public\Actions;

use App\Domains\Core\Internal\Wedding;
use App\Domains\Core\Public\Data\NewWeddingInput;
use App\Domains\Core\Public\Events\WeddingCreated;
use App\Domains\Core\Public\Exceptions\InvalidWeddingInput;
use App\Domains\Core\Public\Exceptions\WeddingSlugTaken;
use App\Support\Database\Atomically;
use App\Support\Tenancy\WeddingContext;
use DateTimeImmutable;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Action : crée un mariage (la ligne racine) et ses événements de base. Seule la ligne `weddings` est écrite hors contexte,
 * faute de mariage où la poser ; tout le reste (événements) est écrit dans `WeddingContext::run` du mariage créé, par les
 * Actions de 27a (`CreateEvents`, plafond compris), jamais avec un `wedding_id` donné. Tout est créé ou rien.
 *
 * Elle n'écrit aucun journal d'audit (Core ne dépend d'aucun autre domaine) : un appelant qui contourne le scope pour un
 * compte de la plateforme passe par `CreateWeddingAsPlatformAdmin`. Les prénoms sont des prénoms (m44) : une ligne, 60 caractères
 * au plus, sans caractère de contrôle. Le slug passe par `Slug` (modèle `Wedding`). Renvoie le mariage créé.
 *
 * @throws InvalidWeddingInput
 * @throws WeddingSlugTaken
 */
final readonly class CreateWedding
{
    /** @var list<string> */
    public const array BASE_EVENTS = ['Cérémonie', 'Repas'];

    public const int NAME_MAX = 60;

    public function __construct(private Atomically $atomically, private CreateEvents $events) {}

    public function __invoke(NewWeddingInput $input): Wedding
    {
        $partnerOne = $this->firstName($input->partnerOne, 'partner_one');
        $partnerTwo = $this->firstName($input->partnerTwo, 'partner_two');
        $date = $this->date($input->weddingDate);

        return ($this->atomically)(function () use ($input, $partnerOne, $partnerTwo, $date): Wedding {
            $wedding = new Wedding;
            $wedding->fill(['slug' => $input->slug, 'partner_one' => $partnerOne, 'partner_two' => $partnerTwo, 'wedding_date' => $date]);

            try {
                $wedding->save();
            } catch (UniqueConstraintViolationException) {
                throw WeddingSlugTaken::for($input->slug);
            }

            $names = $input->eventNames ?? self::BASE_EVENTS;

            if ($names !== []) {
                WeddingContext::current()->run($wedding, fn (): array => ($this->events)($names));
            }

            event(new WeddingCreated($wedding));

            return $wedding;
        });
    }

    private function firstName(string $value, string $field): string
    {
        // Espaces Unicode (dont U+00A0) retirées aux deux bouts, puis au moins une lettre (m294) : un prénom d'espaces seules est refusé.
        $name = preg_replace('/^[\s\p{Z}]+|[\s\p{Z}]+$/u', '', $value) ?? '';

        if ($name === '' || mb_strlen($name) > self::NAME_MAX || preg_match('/[\p{C}\p{Zl}\p{Zp}]/u', $name) === 1 || preg_match('/\p{L}/u', $name) !== 1) {
            throw InvalidWeddingInput::for($field);
        }

        return $name;
    }

    private function date(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw InvalidWeddingInput::for('wedding_date');
        }

        return $value;
    }
}
