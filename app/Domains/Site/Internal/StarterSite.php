<?php

declare(strict_types=1);

namespace App\Domains\Site\Internal;

/**
 * Modèle n° 1 du site du mariage : le site de départ de chaque nouveau mariage, en données Puck `{ "fr": … }`. C'est une
 * donnée, jamais écrite directement : elle passe par `SaveSiteDraft` (validation, assainissement), comme une modification des mariés.
 */
final class StarterSite
{
    public const string PAGE = 'home';

    public static function json(): string
    {
        $common = ['enabled' => true, 'audience' => ['kind' => 'public', 'groups' => []], 'reveal' => 'none'];
        $section = fn (string $id, string $name, array $blocks): array => [
            'type' => 'section',
            'props' => [
                'id' => $id, ...$common, 'name' => $name, 'layout' => '1', 'gap' => 'md', 'spaceBefore' => 'md', 'spaceAfter' => 'md',
                'background' => 'none', 'width' => 'centered', 'mobileOrder' => 'normal',
                'column1' => $blocks, 'column2' => [], 'column3' => [], 'column4' => [],
            ],
        ];

        return (string) json_encode([
            'fr' => [
                'root' => ['props' => new \stdClass],
                'content' => [
                    $section('section-accueil', 'Accueil', [[
                        'type' => 'accueil',
                        'props' => ['id' => 'accueil-1', ...$common, 'title' => 'Notre mariage', 'subtitle' => 'Nous sommes heureux de vous y accueillir.'],
                    ]]),
                    $section('section-repondre', 'Répondre', [[
                        'type' => 'repondre',
                        'props' => ['id' => 'repondre-1', ...$common, 'title' => 'Répondre à l’invitation', 'intro' => '', 'buttonLabel' => 'Répondre'],
                    ]]),
                ],
                'zones' => new \stdClass,
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }
}
