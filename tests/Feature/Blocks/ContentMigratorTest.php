<?php

declare(strict_types=1);

use App\Support\Blocks\BlockSchema;
use App\Support\Blocks\ContentMigration;
use App\Support\Blocks\ContentMigrator;
use App\Support\Blocks\UnsupportedSchemaVersion;

/*
 * Tâche 36 : squelette de migration de contenu. Un document stocké garde la version du schéma qui l'a validé
 * (`schema_version`) ; à la lecture, des migrations successives (N -> N+1) le montent à la version courante.
 * Aucune migration n'existe encore (le schéma est en version 1) : seul le mécanisme est posé et éprouvé ici.
 */

/** Une étape de test : ajoute une trace dans `trail`. */
function step(int $from): ContentMigration
{
    return new class($from) implements ContentMigration
    {
        public function __construct(private int $from) {}

        public function fromVersion(): int
        {
            return $this->from;
        }

        public function migrate(stdClass $document): stdClass
        {
            $document->trail = [...($document->trail ?? []), $this->from.'->'.($this->from + 1)];

            return $document;
        }
    };
}

it('leaves a document of the current version untouched', function (): void {
    $document = (object) ['fr' => new stdClass];

    expect((new ContentMigrator(3, [step(1), step(2)]))->upgrade($document, 3))->toEqual((object) ['fr' => new stdClass]);
});

it('applies the steps in order, from the stored version to the current one', function (): void {
    $upgraded = (new ContentMigrator(4, [step(3), step(1), step(2)]))->upgrade(new stdClass, 2);

    expect($upgraded->trail)->toBe(['2->3', '3->4']);
});

it('refuses a document written by a newer schema than this code knows', function (): void {
    expect(fn () => (new ContentMigrator(2, [step(1)]))->upgrade(new stdClass, 3))->toThrow(UnsupportedSchemaVersion::class);
});

it('refuses a missing step instead of skipping it', function (): void {
    expect(fn () => (new ContentMigrator(4, [step(1), step(3)]))->upgrade(new stdClass, 1))->toThrow(UnsupportedSchemaVersion::class, 'No content migration from version 2');
});

it('refuses an invalid stored version', function (int $version): void {
    expect(fn () => (new ContentMigrator(2, [step(1)]))->upgrade(new stdClass, $version))->toThrow(UnsupportedSchemaVersion::class);
})->with([0, -1]);

it('refuses two migrations for the same version', function (): void {
    expect(fn () => new ContentMigrator(3, [step(1), step(1)]))->toThrow(LogicException::class);
});

it('is bound to the version of the generated schema, with no migration yet', function (): void {
    $migrator = app(ContentMigrator::class);
    $document = (object) ['fr' => new stdClass];

    expect($migrator->current)->toBe(app(BlockSchema::class)->version())
        ->and($migrator->upgrade($document, $migrator->current))->toBe($document);
});
