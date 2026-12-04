<?php

declare(strict_types=1);

namespace App\Domains\Site\Internal;

use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Le mariage vient du contexte (`WeddingContext::run`) : `wedding_id` n'est jamais posé par la factory.
 *
 * @extends Factory<SitePage>
 */
class SitePageFactory extends Factory
{
    protected $model = SitePage::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'slug' => 'home',
            'draft' => '{"fr":{"root":{"props":{}},"content":[],"zones":{}}}',
            'schema_version' => 1,
        ];
    }
}
