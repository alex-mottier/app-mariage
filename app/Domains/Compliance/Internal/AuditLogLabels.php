<?php

declare(strict_types=1);

namespace App\Domains\Compliance\Internal;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * Résout les noms d'affichage du journal d'audit (S8, S12) : comptes (acteurs) et sujets (par alias de morph). Les sujets
 * sont cherchés par les modèles du mariage du contexte (scope, fail-closed) : un identifiant d'un autre mariage reste sans
 * nom. Seules les colonnes de nom sont lues (jamais la santé, ni l'e-mail, ni le téléphone).
 */
final class AuditLogLabels
{
    /**
     * @param  list<string>  $userIds
     * @return array<string, string> id du compte => nom
     */
    public function users(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        /** @var array<string, string> $names */
        $names = User::query()->whereIn('id', $userIds)->pluck('name', 'id')->all();

        return $names;
    }

    /**
     * @param  array<string, list<string>>  $idsByAlias  alias de morph => identifiants
     * @return array<string, array<string, string>> alias => (id => nom)
     */
    public function subjects(array $idsByAlias): array
    {
        $labels = [];

        foreach ($idsByAlias as $alias => $ids) {
            $class = Relation::getMorphedModel($alias);

            if ($class === null || $ids === []) {
                continue;
            }

            foreach ($this->lookup($alias, $class, $ids) as $id => $name) {
                if ($name !== '') {
                    $labels[$alias][$id] = $name;
                }
            }
        }

        return $labels;
    }

    /**
     * @param  class-string<Model>  $class
     * @param  list<string>  $ids
     * @return array<string, string>
     */
    private function lookup(string $alias, string $class, array $ids): array
    {
        $names = [];

        switch ($alias) {
            case 'person':
                foreach ($class::query()->whereKey($ids)->get(['id', 'first_name', 'last_name']) as $model) {
                    $names[$this->keyOf($model)] = trim($this->text($model, 'first_name').' '.$this->text($model, 'last_name'));
                }

                break;
            case 'household':
            case 'group':
                foreach ($class::query()->whereKey($ids)->get(['id', 'name']) as $model) {
                    $names[$this->keyOf($model)] = $this->text($model, 'name');
                }

                break;
            case 'membership':
                foreach ($class::query()->whereKey($ids)->with(['user:id,name', 'person:id,first_name,last_name'])->get() as $model) {
                    $user = $model->getRelation('user');
                    $person = $model->getRelation('person');
                    $names[$this->keyOf($model)] = $user instanceof Model && $this->text($user, 'name') !== ''
                        ? $this->text($user, 'name')
                        : ($person instanceof Model ? trim($this->text($person, 'first_name').' '.$this->text($person, 'last_name')) : '');
                }

                break;
            default:
                // Export, mariage, droit : le type seul suffit (aucun nom à montrer).
        }

        return $names;
    }

    private function keyOf(Model $model): string
    {
        $key = $model->getKey();

        return is_string($key) || is_int($key) ? (string) $key : '';
    }

    private function text(Model $model, string $attribute): string
    {
        $value = $model->getAttribute($attribute);

        return is_string($value) ? $value : '';
    }
}
