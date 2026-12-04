<?php

declare(strict_types=1);

namespace App\Domains\Access\Internal;

use App\Domains\Access\Public\GrantSource;
use App\Domains\Access\Public\Permission;
use App\Domains\Core\Internal\Person;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Le mariage vient du contexte (`WeddingContext::run`) : `wedding_id` n'est jamais posé par la factory. Le sujet est
 * toujours donné par `forPerson()` ou `forGroup()`.
 *
 * @extends Factory<Grant>
 */
class GrantFactory extends Factory
{
    protected $model = Grant::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'permission' => Permission::GuestsView,
            'source' => GrantSource::Manual,
            'locked' => false,
        ];
    }

    public function forPerson(Person $person): static
    {
        return $this->state(['person_id' => $person->getKey()]);
    }

    public function forGroup(Group $group): static
    {
        return $this->state(['group_id' => $group->getKey()]);
    }

    public function permission(Permission $permission): static
    {
        return $this->state(['permission' => $permission]);
    }
}
