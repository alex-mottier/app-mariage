<?php

declare(strict_types=1);

namespace Tests\Support\Blocks;

/**
 * Données de test (ex-spike de la tâche 17) : faux foyers et faux événements, en attendant les tables des tâches 24 (foyers) et 27
 * (événements). Les données sont rangées PAR MARIAGE (slug) : un lookup n'en voit qu'un, celui du contexte. Le mariage
 * `autre` existe pour prouver qu'aucune donnée n'en sort vers `demo`. Remplacé par des requêtes scopées (BelongsToWedding)
 * et des DataProviders de domaine en tâches 24, 27 et 38.
 */
final class DemoFixtures
{
    public const GROUP_FAMILY = '0194f0aa-0000-7000-8000-000000000001';

    public const GROUP_FRIENDS = '0194f0aa-0000-7000-8000-000000000002';

    /**
     * @return array<string, array{households: array<string, array{groups: list<string>, events: list<string>}>, events: array<string, array{name: string, startsAt: string, endsAt: ?string, venueName: string, venueAddress: string}>}>
     */
    public static function all(): array
    {
        return [
            'demo' => [
                'households' => [
                    'foyer-a' => ['groups' => [self::GROUP_FAMILY], 'events' => ['ceremonie', 'vin-d-honneur', 'diner', 'brunch']],
                    'foyer-b' => ['groups' => [self::GROUP_FRIENDS], 'events' => ['vin-d-honneur', 'diner']],
                ],
                'events' => [
                    'ceremonie' => ['name' => 'Cérémonie civile', 'startsAt' => '2027-06-12T14:00:00+02:00', 'endsAt' => '2027-06-12T15:00:00+02:00', 'venueName' => 'Mairie de Lausanne', 'venueAddress' => 'Place de la Palud 2'],
                    'vin-d-honneur' => ['name' => 'Vin d’honneur', 'startsAt' => '2027-06-12T16:30:00+02:00', 'endsAt' => null, 'venueName' => 'Domaine des Vignes', 'venueAddress' => 'Chemin du Vignoble 8'],
                    'diner' => ['name' => 'Dîner', 'startsAt' => '2027-06-12T19:00:00+02:00', 'endsAt' => null, 'venueName' => 'Domaine des Vignes', 'venueAddress' => 'Chemin du Vignoble 8'],
                    'brunch' => ['name' => 'Brunch du lendemain', 'startsAt' => '2027-06-13T11:00:00+02:00', 'endsAt' => null, 'venueName' => 'Domaine des Vignes', 'venueAddress' => 'Chemin du Vignoble 8'],
                ],
            ],
            'autre' => [
                'households' => [
                    'foyer-x' => ['groups' => [self::GROUP_FAMILY], 'events' => ['secret']],
                ],
                'events' => [
                    'secret' => ['name' => 'Évènement secret des autres', 'startsAt' => '2027-09-04T10:00:00+02:00', 'endsAt' => null, 'venueName' => 'Lieu des autres', 'venueAddress' => 'Rue des autres 1'],
                ],
            ],
        ];
    }
}
