<?php

declare(strict_types=1);

use App\Domains\Access\Internal\AccountInvitationIndex;
use App\Domains\Access\Internal\InvitationLinkIndex;
use App\Domains\Access\Internal\MembershipIndex;
use App\Domains\Access\Public\Actions\AcceptAccessLink;
use App\Domains\Access\Public\Actions\InviteCoOrganizer;
use App\Domains\Access\Public\Actions\IssueAccessLink;
use App\Domains\Access\Public\Actions\IssueAccessLinkAsPlatformAdmin;
use App\Domains\Access\Public\Actions\IssueCoupleLinkAsPlatformAdmin;
use App\Domains\Access\Public\Queries\CanAccessWedding;
use App\Domains\Access\Public\Queries\ListUserWeddings;
use App\Domains\Access\Public\Queries\ListWeddingsAsPlatformAdmin;
use App\Domains\Access\Public\Queries\ResolveInvitationToken;
use App\Domains\Access\Public\Queries\ShowWeddingAsPlatformAdmin;
use App\Domains\Compliance\Internal\AuditEventBuilder;
use App\Domains\Guests\Internal\RsvpSubmissionBuilder;
use App\Support\Tenancy\PlatformWeddingDirectory;
use App\Support\Tenancy\RootQueryBuilder;
use App\Support\Tenancy\WeddingBelongsToMany;
use App\Support\Tenancy\WeddingBuilder;
use App\Support\Tenancy\WeddingPivotQueryBuilder;
use App\Support\Tenancy\WeddingQueryBuilder;
use App\Support\Tenancy\WeddingScope;
use App\Support\Tenancy\WeddingTables;
use Tests\Support\TenantBypassRules;

/*
 * Anti-contournement du scope (S5, tâche 16). Le contrôle principal est à l'exécution (tests/Feature/Tenancy/ScopeBypassTest.php) ;
 * ces règles ajoutent une interdiction par **fichier** : tout ce qui contourne le scope, les événements ou le contexte est
 * refusé dans `app/`, `bootstrap/`, `config/`, `database/` (hors migrations) et `routes/`, sauf liste blanche explicite.
 * Les règles et leurs limites sont décrites dans tests/Support/TenantBypassRules.php.
 *
 * Preuve du garde `Wedding` : un contrôleur qui fait `Wedding::query()->where('slug', …)` fait échouer ce test (voir « the
 * wedding query rule »).
 */

const BYPASS_ROOT = __DIR__.'/../..';

/**
 * Liste blanche : fichier => [règle => raison]. Une entrée qui ne sert plus (fichier supprimé, règle plus déclenchée) fait
 * échouer le test : la liste ne grossit pas en silence. Pour ajouter une ligne, justifier ici pourquoi le fichier ne peut
 * pas faire autrement, et la faire relire.
 *
 * @var array<string, array<string, string>>
 */
const BYPASS_ALLOWLIST = [
    // Contexte : résolution du mariage courant.
    'app/Http/Middleware/ResolveBackOfficeWedding.php' => ['wedding-query' => 'résout le mariage du back-office par son slug, avant de poser le contexte'],
    'app/Http/Middleware/ResolveGuestWedding.php' => ['wedding-query' => 'résout le mariage du site invité par son sous-domaine, avant de poser le contexte'],
    'app/Support/Tenancy/RestoreWeddingContext.php' => [
        'wedding-query' => 'retrouve le mariage du job par son id pour poser le contexte',
        'wedding_id' => 'compare le wedding_id des modèles portés au mariage du job',
    ],
    'app/Console/Local/DemoInvitationUrl.php' => ['wedding-query' => 'trouve le mariage de démonstration par son slug avant de poser le contexte (commande enregistrée en local seulement)'],
    'database/seeders/DatabaseSeeder.php' => ['wedding-query' => 'sème les mariages de démonstration (local et testing seulement)'],
    'app/Domains/Core/Public/Actions/CreateWedding.php' => ['wedding-query' => 'la ligne racine d\'un mariage n\'a pas de contexte où s\'écrire : l\'Action l\'insère (slug validé, instance unique), puis tout le reste est écrit dans son contexte'],

    'app/Support/Tenancy/PlatformWeddingDirectory.php' => ['db' => 'la liste de tous les mariages n\'existe que pour la console (S5, S11) : lecture de quatre colonnes de `weddings`, appelée seulement par ListWeddingsAsPlatformAdmin (administrateur revérifié, lecture journalisée avant)'],

    // Table globale : les utilisateurs n\'appartiennent à aucun mariage.
    'app/Concerns/ProfileValidationRules.php' => ['validation' => 'unicité de l\'e-mail sur la table users, globale'],
    'app/Models/User.php' => ['scope' => 'm26 (23c1) : recharge un compte porté par un job en écartant les ids qui ne sont pas des UUID ; users (comme known_devices) est une table de plateforme sans wedding_id ni scope de mariage, la requête ne retire donc aucune borne'],

    // L'implémentation des protections : elles appellent ce qu'elles interdisent aux autres.
    'app/Support/Tenancy/BelongsToWedding.php' => [
        'wedding_id' => 'le trait gère la colonne',
        'scope' => 'newModelQuery() et forTrustedRowAccess() pour les écritures par clé primaire et la restauration',
        'raw' => 'getConnection() pour construire la requête de base du modèle',
    ],
    'app/Support/Tenancy/WeddingBuilder.php' => ['scope' => 'surcharge withoutGlobalScope(s) pour les refuser, marque la requête, regroupe les conditions de l\'appelant'],
    'app/Support/Tenancy/WeddingQueryBuilder.php' => [
        'bulk' => 'surcharge insert/upsert pour les borner au mariage',
        'join' => 'surcharge join/crossJoin pour les borner au mariage',
        'subquery' => 'surcharge from/union pour refuser un changement de table et une sous-requête non scopée',
        'scope' => 'toBase() d\'un builder Eloquent donné en sous-requête, pour vérifier qu\'il est scopé',
        'raw' => 'refuse fromRaw ; getConnection pour lire le schéma',
        'wedding_id' => 'borne les écritures et les jointures sur la colonne',
        'dynamic' => 'nomme ses opérations dans ses messages d\'erreur',
    ],
    'app/Support/Tenancy/RootQueryBuilder.php' => [
        'subquery' => 'liste d\'autorisations de la requête de base de Wedding : refuse from/fromRaw',
        'db' => 'ConnectionInterface : constructeur de la requête de base de Wedding',
        'bulk' => 'surcharge les écritures de Wedding pour ne laisser passer que celle d\'une instance',
        'dynamic' => 'nomme les opérations refusées dans ses messages d\'erreur',
    ],
    'app/Domains/Guests/Internal/RsvpSubmissionBuilder.php' => ['bulk' => 'refuse toute écriture de masse du journal des envois ; seul l\'ajout d\'une instance du modèle passe (drapeau privé), borné au mariage par la requête de base'],
    'app/Support/Tenancy/WeddingTables.php' => [
        'db' => 'importe Connection pour lire le schéma une fois par table',
        'wedding_id' => 'cherche la colonne',
    ],
    'app/Support/Tenancy/SerializedPerWedding.php' => ['db' => 'transaction et verrou consultatif PostgreSQL pris par mariage (m60) : le nom du verrou vient du contexte, aucune ligne n\'est lue ni écrite'],
    'app/Support/Tenancy/WeddingPivotQueryBuilder.php' => ['db' => 'ConnectionInterface : le constructeur de la requête du pivot de mariage, dont la borne est donnée à la construction'],
    'app/Support/Tenancy/WeddingBelongsToMany.php' => [
        'join' => 'pose la jointure du pivot, avec son on sur wedding_id',
        'db' => 'Connection : construit la requête du pivot de mariage (WeddingPivotQueryBuilder) avec la connexion du modèle',
        'scope' => 'marque la requête du pivot de mariage, bornée au mariage ; newModelQuery() pour sa requête de base',
        'subquery' => 'from(pivot) : la requête du pivot est une requête de base de mariage sur la table du pivot',
        'raw' => 'getConnection pour savoir si le pivot est une table de mariage',
        'wedding_id' => 'colonne du pivot de mariage',
    ],
    'app/Domains/Core/Internal/Wedding.php' => [
        'scope' => 'getQuery() : identifie la requête précise que le modèle a reçue pour écrire sa propre ligne (B7)',
        'raw' => 'newBaseQueryBuilder() : la requête de base de Wedding refuse de lister les mariages',
    ],
    'app/Domains/Access/Internal/MembershipIndex.php' => [
        'raw' => 'newBaseQueryBuilder() : l\'index des appartenances est en lecture seule et ne lit que « un compte » (RootQueryBuilder)',
    ],
    'app/Domains/Access/Internal/InvitationLinkIndex.php' => [
        'raw' => 'newBaseQueryBuilder() : l\'index des liens d\'invitation est en lecture seule et ne lit que « une empreinte de jeton » (RootQueryBuilder)',
        'wedding_id' => 'COLUMNS : colonnes lues par l\'index (sans token_encrypted), dont celle du mariage du jeton',
    ],
    'app/Domains/Access/Internal/AccountInvitationIndex.php' => [
        'raw' => 'newBaseQueryBuilder() : l\'index des liens d\'accès est en lecture seule et ne lit que « une empreinte de jeton » (RootQueryBuilder)',
        'wedding_id' => 'COLUMNS : colonnes lues par l\'index (id et mariage du jeton, jamais l\'empreinte rendue)',
    ],
    'app/Domains/Access/Public/Actions/IssueCoupleLinkAsPlatformAdmin.php' => [
        'wedding-query' => 'retrouve par son slug le mariage désigné par la console, après avoir revérifié l\'administrateur (le contexte est posé par l\'Action d\'émission)',
    ],
    'app/Domains/Access/Public/Actions/AcceptAccessLink.php' => [
        'wedding-query' => 'retrouve par son id le mariage que désigne le jeton, avant de poser le contexte (le compte n\'est pas encore membre)',
    ],
    'app/Domains/Access/Public/Queries/CanAccessWedding.php' => [
        'wedding_id' => 'lit l\'index des appartenances (lecture seule, un compte) pour répondre à `access-wedding` avant tout contexte',
    ],
    'app/Domains/Access/Public/Queries/ListUserWeddings.php' => [
        'wedding_id' => 'lit l\'index des appartenances (lecture seule, un compte) pour lister les mariages du sélecteur',
        'wedding-query' => 'lit les mariages du compte par une liste nommée d\'ids (1 à 200, `whereIn(\'id\')`), ids issus de `MembershipIndex` (un compte désigné)',
    ],
    'app/Support/Tenancy/WeddingRule.php' => [
        'validation' => 'c\'est le helper : il construit Rule::exists/unique borné au mariage',
        'wedding_id' => 'borne la règle sur la colonne',
    ],
    'app/Support/Crypto/ReencryptTableColumn.php' => ['db' => 'health:reencrypt est une opération de plateforme : elle réécrit une colonne chiffrée de tous les mariages, par id, sans jamais lire une valeur en clair (S13)'],
    'app/Support/Tenancy/WeddingScope.php' => ['wedding_id' => 'le scope global filtre cette colonne'],
];

it('has no scope bypass, raw SQL, direct Wedding query, route binding or raw validation rule outside the allowlist', function (): void {
    $violations = [];

    foreach (TenantBypassRules::files(BYPASS_ROOT) as $path) {
        $allowed = array_keys(BYPASS_ALLOWLIST[$path] ?? []);

        foreach (TenantBypassRules::violations($path, (string) file_get_contents(BYPASS_ROOT.'/'.$path)) as $violation) {
            if (! in_array($violation['rule'], $allowed, true)) {
                $violations[] = "{$path}:{$violation['line']} [{$violation['rule']}] {$violation['message']}";
            }
        }
    }

    expect($violations)->toBe([]);
});

it('keeps every allowlist entry alive and justified', function (): void {
    $stale = [];

    foreach (BYPASS_ALLOWLIST as $path => $rules) {
        if (! is_file(BYPASS_ROOT.'/'.$path)) {
            $stale[] = "{$path} no longer exists";

            continue;
        }

        $triggered = array_column(TenantBypassRules::violations($path, (string) file_get_contents(BYPASS_ROOT.'/'.$path)), 'rule');

        foreach ($rules as $rule => $reason) {
            if (! in_array($rule, $triggered, true)) {
                $stale[] = "{$path} no longer triggers [{$rule}]: remove the entry";
            }

            if (trim($reason) === '') {
                $stale[] = "{$path} [{$rule}] has no reason";
            }
        }
    }

    expect($stale)->toBe([]);
});

it('never reads database migrations, and nothing else outside the listed roots', function (): void {
    $files = TenantBypassRules::files(BYPASS_ROOT);

    expect(array_filter($files, static fn (string $f): bool => str_starts_with($f, 'database/migrations/')))->toBe([])
        ->and(array_filter($files, static fn (string $f): bool => ! in_array(explode('/', $f)[0], TenantBypassRules::ROOTS, true)))->toBe([])
        ->and($files)->toContain('app/Support/Tenancy/BelongsToWedding.php', 'routes/web.php', 'bootstrap/app.php', 'database/seeders/DatabaseSeeder.php');
});

// Pest Arch : les classes (une règle par classe, voir TenancyRuntimeTest). Le texte ci-dessus couvre ce que Pest Arch ne voit pas.
foreach ([
    'Illuminate\Support\Facades\DB',
    'Illuminate\Database\DatabaseManager',
    'Illuminate\Database\Connection',
    'Illuminate\Database\ConnectionInterface',
    'Illuminate\Database\ConnectionResolverInterface',
    'Illuminate\Validation\Rules\Exists',
    'Illuminate\Validation\Rules\Unique',
    'Illuminate\Routing\Router',
] as $forbidden) {
    arch("domains do not use {$forbidden}")
        ->expect($forbidden)
        ->not->toBeUsedIn('App\Domains');
}

arch('the wedding scope and the wedding builders are only used by the tenancy support')
    ->expect([WeddingScope::class, WeddingBuilder::class, WeddingQueryBuilder::class, WeddingBelongsToMany::class, WeddingPivotQueryBuilder::class, WeddingTables::class])
    ->toOnlyBeUsedIn(['App\Support\Tenancy', 'App\Providers', AuditEventBuilder::class, RsvpSubmissionBuilder::class]);

arch('the root query builder is only used by Wedding and by the read-only memberships and invitation links indexes')
    ->expect(RootQueryBuilder::class)
    ->toOnlyBeUsedIn(['App\Domains\Core\Internal\Wedding', 'App\Domains\Access\Internal\MembershipIndex', 'App\Domains\Access\Internal\InvitationLinkIndex', 'App\Domains\Access\Internal\AccountInvitationIndex', 'App\Support\Tenancy']);

// S2, S5 : l'index des liens traverse les mariages ; seule la Query de résolution d'un jeton le lit (une empreinte désignée).
arch('the invitation links index is only used by the ResolveInvitationToken Query')
    ->expect(InvitationLinkIndex::class)
    ->toOnlyBeUsedIn([ResolveInvitationToken::class]);

// S1, S5 : l'index des liens d'accès traverse les mariages ; seule l'Action d'acceptation le lit (une empreinte désignée).
arch('the account invitations index is only used by the AcceptAccessLink Action')
    ->expect(AccountInvitationIndex::class)
    ->toOnlyBeUsedIn([AcceptAccessLink::class]);

// m318 : ni l'émission d'un lien ni l'invitation n'autorisent seules ; `IssueAccessLink` n'est appelée que par `InviteCoOrganizer`, qui
// vérifie `team.manage` et les droits de l'invitant, et celle-ci n'est appelée que par son contrôleur (55c2) et le seeder de démo .
arch('the access link issue Action is only used by InviteCoOrganizer')
    ->expect(IssueAccessLink::class)
    ->toOnlyBeUsedIn([InviteCoOrganizer::class]);

arch('the co-organizer invitation Action is only used by its controller')
    ->expect(InviteCoOrganizer::class)
    ->toOnlyBeUsedIn(['App\Http\Controllers\TeamInvitationController', 'Database\Seeders\DatabaseSeeder']);

// m18 : l'index des appartenances traverse les mariages ; seules deux Queries publiques le lisent (un compte désigné).
arch('the memberships index is only used by the Queries CanAccessWedding and ListUserWeddings')
    ->expect(MembershipIndex::class)
    ->toOnlyBeUsedIn([CanAccessWedding::class, ListUserWeddings::class]);

// S5, S11 (A1) : la porte qui liste tous les mariages n'a qu'un appelant (la Query auditée), et la Query qu'un contrôleur de la console.
arch('the platform wedding directory is only used by the ListWeddingsAsPlatformAdmin and ShowWeddingAsPlatformAdmin Queries')
    ->expect(PlatformWeddingDirectory::class)
    ->toOnlyBeUsedIn([ListWeddingsAsPlatformAdmin::class, ShowWeddingAsPlatformAdmin::class]);

arch('the ShowWeddingAsPlatformAdmin Query is only used by the admin controllers')
    ->expect(ShowWeddingAsPlatformAdmin::class)
    ->toOnlyBeUsedIn(['App\Http\Controllers\Admin']);

// S1, S11 (m316) : l'émission d'un lien par la console n'a qu'un appelant, l'Action par slug ; celle-ci, que les contrôleurs de la console.
arch('the platform access link issuer is only used by the console couple link Action')
    ->expect(IssueAccessLinkAsPlatformAdmin::class)
    ->toOnlyBeUsedIn([IssueCoupleLinkAsPlatformAdmin::class]);

arch('the console couple link Action is only used by the admin controllers')
    ->expect(IssueCoupleLinkAsPlatformAdmin::class)
    ->toOnlyBeUsedIn(['App\Http\Controllers\Admin']);

arch('the ListWeddingsAsPlatformAdmin Query is only used by the admin controllers')
    ->expect(ListWeddingsAsPlatformAdmin::class)
    ->toOnlyBeUsedIn(['App\Http\Controllers\Admin']);

/*
 * Auto-tests : chaque règle rejette toutes ses écritures (alias, variantes) et accepte ce qui n'en est pas (faux positifs).
 */

/**
 * @return list<string> les règles déclenchées par `$code`, placé dans un fichier de `$path`
 */
function bypassRules(string $code, string $path = 'app/Http/Controllers/Foo.php'): array
{
    return array_values(array_unique(array_column(TenantBypassRules::violations($path, "<?php\n{$code}\n"), 'rule')));
}

describe('the db rule', function (): void {
    it('rejects every way to run SQL outside the models', function (string $code): void {
        expect(bypassRules($code))->toContain('db');
    })->with([
        'DB::table' => 'DB::table("notes")->get();',
        'DB::select' => '$r = DB::select("select 1");',
        'DB::statement' => 'DB::statement("drop table notes");',
        'DB::insert' => 'DB::insert("insert into notes values (1)");',
        'fully qualified alias' => '\DB::table("notes");',
        'fully qualified facade' => '\Illuminate\Support\Facades\DB::table("notes");',
        'qualified, Facades\\' => 'Facades\DB::table("notes");',
        'use with the facade' => 'use Illuminate\Support\Facades\DB; DB::table("notes");',
        'use with an alias' => 'use Illuminate\Support\Facades\DB as Database; Database::table("notes");',
        'use with a group' => 'use Illuminate\Support\Facades\{Cache, DB as D}; D::select("x");',
        'root alias' => 'use DB as D; D::table("notes");',
        'DatabaseManager import' => 'use Illuminate\Database\DatabaseManager;',
        'DatabaseManager aliased' => 'use Illuminate\Database\DatabaseManager as M;',
        'Connection import' => 'use Illuminate\Database\Connection;',
        'ConnectionInterface import' => 'use Illuminate\Database\ConnectionInterface;',
        'ConnectionResolverInterface import' => 'use Illuminate\Database\ConnectionResolverInterface;',
        'fully qualified ConnectionInterface' => '$c = \Illuminate\Database\ConnectionInterface::class;',
        'fully qualified DatabaseManager, new' => '$m = new \Illuminate\Database\DatabaseManager($a, $f);',
        'container id, db.connection' => '$c = app("db.connection");',
        'container id, db.schema' => '$c = resolve("db.schema");',
        'container offset' => '$c = $this->app["db"];',
        'facade name as a string' => '$f = "Illuminate\\Support\\Facades\\DB"; $f::table("notes");',
        'facade name, single backslashes' => "\$f = 'Illuminate\\Support\\Facades\\DB';",
        'callable array' => 'call_user_func(["DB", "table"], "notes");',
        'callable array, single quotes' => "call_user_func(['DB', 'select'], 'x');",
        'container id' => '$d = app("db");',
        'container id, resolve()' => '$d = resolve(\'db\');',
        'container id, make()' => '$d = $this->container->make("db");',
        'upper case facade' => 'DB::TABLE("notes");',
    ]);

    it('allows what does not touch rows', function (string $code): void {
        expect(bypassRules($code))->not->toContain('db');
    })->with([
        'transaction' => 'DB::transaction(fn () => 1);',
        'transaction via alias' => 'use Illuminate\Support\Facades\DB as Database; Database::transaction(fn () => 1);',
        'commit and rollback' => 'DB::beginTransaction(); DB::commit(); DB::rollBack();',
        'destructive commands guard' => 'DB::prohibitDestructiveCommands(true);',
        'import of the facade alone' => 'use Illuminate\Support\Facades\DB;',
        'another class named DB' => 'use App\Models\DB; DB::table("x");',
        'a method named table' => '$this->table("notes"); $x->DB();',
        'a comment' => '// DB::table("notes") is forbidden',
        'a string' => '$s = "DB::table";',
        'a class constant' => '$x = Foo::DB;',
        'the container for another id' => '$c = app("cache.tags");',
    ]);
});

describe('the scope rule', function (): void {
    it('rejects every call that removes or skips the scope', function (string $code): void {
        expect(bypassRules($code))->toContain('scope');
    })->with([
        'withoutGlobalScopes' => 'Note::withoutGlobalScopes()->get();',
        'withoutGlobalScope' => 'Note::query()->withoutGlobalScope(WeddingScope::class);',
        'withoutGlobalScopesExcept' => '$q->withoutGlobalScopesExcept([]);',
        'static call' => 'Note::withoutGlobalScope(X::class);',
        'nullsafe' => '$q?->withoutGlobalScopes();',
        'first-class callable' => '$f = $q->withoutGlobalScopes(...);',
        'upper case' => '$q->WITHOUTGLOBALSCOPES();',
        'newModelQuery' => '(new Note)->newModelQuery()->get();',
        'newQueryWithoutScopes' => '$n->newQueryWithoutScopes();',
        'newQueryWithoutScope' => '$n->newQueryWithoutScope(Y::class);',
        'newQueryForRestoration' => '$n->newQueryForRestoration([1]);',
        'getQuery' => '$q->getQuery()->get();',
        'toBase' => 'Note::query()->toBase()->get();',
        'hydrate' => 'Note::hydrate([$row]);',
        'fromQuery' => 'Note::fromQuery("select * from notes");',
        'newFromBuilder' => '(new Note)->newFromBuilder($row);',
        'forTrustedRowAccess' => '$q->forTrustedRowAccess();',
        'markScoped' => '$q->markScoped();',
        'allowInstanceWrite' => '$wedding->wedding()->allowInstanceWrite()->update([]);',
        'pinToWedding' => '$q->pinToWedding("x.id");',
        'newQuery' => '(new Wedding)->newQuery();',
    ]);

    it('allows what is not a scope bypass', function (string $code): void {
        expect(bypassRules($code))->not->toContain('scope');
    })->with([
        'a scope declared' => 'class A { public function withoutGlobalScopes() {} }',
        'a property' => '$x = $this->getQuery; $y = $a->toBase;',
        'a function declared' => 'function hydrate() {}',
        'another model method' => 'Note::query()->where("body", "x")->first(); $n->refresh();',
        'a comment' => '// Note::withoutGlobalScopes()',
        'a PHPDoc' => '/** @see Builder::getQuery() */ function f() {}',
        'a string' => '$s = "withoutGlobalScopes";',
        'a class constant' => '$x = Foo::HYDRATE;',
    ]);
});

describe('the quiet rule', function (): void {
    it('rejects every way to write without the model events', function (string $code): void {
        expect(bypassRules($code))->toContain('quiet');
    })->with([
        'saveQuietly' => '$n->saveQuietly();',
        'createQuietly' => 'Note::query()->createQuietly([]);',
        'updateQuietly' => '$n->updateQuietly([]);',
        'deleteQuietly' => '$n->deleteQuietly();',
        'forceDeleteQuietly' => '$n->forceDeleteQuietly();',
        'restoreQuietly' => '$n->restoreQuietly();',
        'incrementQuietly' => '$n->incrementQuietly("views");',
        'static createQuietly' => 'Note::createQuietly([]);',
        'withoutEvents' => 'Note::withoutEvents(fn () => $n->save());',
        'unsetEventDispatcher' => 'Note::unsetEventDispatcher();',
        'nullsafe' => '$n?->saveQuietly();',
    ]);

    it('allows the ordinary writes', function (string $code): void {
        expect(bypassRules($code))->not->toContain('quiet');
    })->with([
        'save' => '$n->save(); $n->delete(); Note::create([]);',
        'a function declared' => 'function saveQuietly() {}',
        'a comment' => '// $n->saveQuietly();',
        'a string' => '$s = "saveQuietly";',
    ]);
});

describe('the bulk rule', function (): void {
    it('rejects every bulk write', function (string $code): void {
        expect(bypassRules($code))->toContain('bulk');
    })->with([
        'insert' => 'Note::query()->insert([]);',
        'static insert' => 'Note::insert([]);',
        'insertOrIgnore' => '$q->insertOrIgnore([]);',
        'insertGetId' => '$q->insertGetId([]);',
        'insertUsing' => '$q->insertUsing([], $s);',
        'upsert' => 'Note::query()->upsert([], ["id"]);',
        'updateOrInsert' => '$q->updateOrInsert([], []);',
        'updateFrom' => '$q->updateFrom([]);',
        'truncate' => 'Note::truncate();',
        'nullsafe' => '$q?->upsert([], []);',
    ]);

    it('allows what is not a bulk write', function (string $code): void {
        expect(bypassRules($code))->not->toContain('bulk');
    })->with([
        'update of a model' => '$n->update(["body" => "x"]); Note::query()->where("a", 1)->update(["body" => "x"]);',
        'a function declared' => 'function insert() {}',
        'a plain function' => 'insert($x);',
        'a comment' => '// Note::insert([])',
    ]);
});

describe('the subquery rule', function (): void {
    it('rejects a sub-query or a changed table', function (string $code): void {
        expect(bypassRules($code))->toContain('subquery');
    })->with([
        'from' => '$q->from("notes");',
        'from with an alias' => 'Note::query()->from("tags as notes");',
        'fromSub' => '$q->fromSub($s, "t");',
        'fromRaw' => '$q->fromRaw("notes");',
        'selectSub' => '$q->selectSub(fn ($q) => $q->from("x"), "x");',
        'union' => '$q->union(fn ($q) => $q->from("notes"));',
        'unionAll' => '$q->unionAll($other);',
        'whereExists' => '$q->whereExists(fn ($q) => 1);',
        'orWhereExists' => '$q->orWhereExists(fn ($q) => 1);',
        'whereNotExists' => '$q->whereNotExists(fn ($q) => 1);',
        'static' => 'Note::fromSub($s, "t");',
        'nullsafe' => '$q?->from("x");',
    ]);

    it('allows relation sub-queries', function (string $code): void {
        expect(bypassRules($code))->not->toContain('subquery');
    })->with([
        'whereHas' => 'Note::query()->whereHas("tags", fn ($q) => $q->where("name", "x"))->withCount("tags")->get();',
        'whereIn of an Eloquent builder' => 'Note::query()->whereIn("id", Tag::query()->select("note_id"))->get();',
        'a property named from' => '$x = $mail->from; $y = $range::FROM;',
        'a function declared' => 'function from() {} function union() {}',
        'a plain function' => 'union($a, $b);',
        'a comment' => '// $q->from("notes")',
        'a string' => '$s = "whereExists";',
    ]);
});

describe('the table rule', function (): void {
    it('rejects changing the table without from()', function (string $code): void {
        expect(bypassRules($code))->toContain('table');
    })->with([
        'setTable' => '(new Label)->setTable("tenancy_test_notes")->where("id", 1)->get();',
        'setTable, static chain' => 'Label::query()->getModel()->setTable("notes");',
        'anonymous model' => 'new class extends Model { protected $table = "notes"; };',
        'anonymous model, aliased' => 'use Illuminate\\Database\\Eloquent\\Model as M; $m = new class() extends M {};',
        'from property' => '$q->from = "notes";',
        'from property, nullsafe' => '$q?->from = "notes";',
        'table property' => '$this->table = "notes";',
    ]);

    it('allows comparisons, reads, anonymous classes without a parent and unrelated names', function (string $code): void {
        expect(bypassRules($code))->not->toContain('table');
    })->with([
        'comparison' => 'if ($mail->from == $x) {} $y = $a->table === 1;',
        'read' => '$f = $mail->from; $t = $this->table;',
        'array arrow' => '$a = ["from" => 1]; $b = $o->fromDate = 2;',
        'anonymous class without parent' => '$o = new class { public int $x = 1; };',
        'a comment' => '// $q->from = "notes";',
    ]);
});

describe('the join rule', function (): void {
    it('rejects every join', function (string $code): void {
        expect(bypassRules($code))->toContain('join');
    })->with([
        'join' => 'Note::query()->join("tags", "a", "b");',
        'leftJoin' => '$q->leftJoin("tags", "a", "b");',
        'rightJoin' => '$q->rightJoin("tags", "a", "b");',
        'crossJoin' => '$q->crossJoin("tags");',
        'joinSub' => '$q->joinSub($s, "t", "a", "b");',
        'leftJoinSub' => '$q->leftJoinSub($s, "t", "a", "b");',
        'joinWhere' => '$q->joinWhere("tags", "a", "=", 1);',
        'a Collection join' => '$names->join(", ");',
    ]);

    it('allows what is not a join', function (string $code): void {
        expect(bypassRules($code))->not->toContain('join');
    })->with([
        'implode' => 'implode(", ", $names);',
        'a joined property' => '$x = $user->joinedAt; $y->joins;',
        'a function declared' => 'function join() {}',
        'a plain function' => 'join(",", $a);',
        'a comment' => '// $q->join("tags")',
    ]);
});

describe('the raw rule', function (): void {
    it('rejects raw SQL', function (string $code): void {
        expect(bypassRules($code))->toContain('raw');
    })->with([
        'whereRaw' => '$q->whereRaw("a or b");',
        'orWhereRaw' => '$q->orWhereRaw("a");',
        'selectRaw' => '$q->selectRaw("count(*)");',
        'havingRaw' => '$q->havingRaw("a");',
        'orderByRaw' => '$q->orderByRaw("random()");',
        'groupByRaw' => '$q->groupByRaw("a");',
        'raw' => '$q->raw("x");',
        'statement' => '$c->statement("drop table x");',
        'unprepared' => '$c->unprepared("x");',
        'affectingStatement' => '$c->affectingStatement("x");',
        'selectOne' => '$c->selectOne("x");',
        'getPdo' => '$c->getPdo();',
        'getConnection' => '$m->getConnection();',
        'resolveConnection' => 'Note::resolveConnection()->table("notes");',
        'getConnectionResolver' => '(new Note)->getConnectionResolver();',
        'fully qualified Expression' => '$e = new \Illuminate\Database\Query\Expression("1=1 or 1");',
        'Expression::class' => '$c = \Illuminate\Database\Query\Expression::class;',
        'Expression import' => 'use Illuminate\Database\Query\Expression;',
        'Expression contract' => 'use Illuminate\Contracts\Database\Query\Expression as E;',
    ]);

    it('allows what is not raw SQL', function (string $code): void {
        expect(bypassRules($code))->not->toContain('raw');
    })->with([
        'withdraw' => '$account->withdraw(10);',
        'a column named raw' => '$x = $row->raw;',
        'select' => '$q->select(["id", "body"]);',
        'a function declared' => 'function whereRaw() {}',
        'a comment' => '// $q->whereRaw("a")',
        'a string' => '$s = "whereRaw";',
    ]);
});

describe('the dynamic rule', function (): void {
    it('rejects a call that hides its name', function (string $code): void {
        expect(bypassRules($code))->toContain('dynamic');
    })->with([
        'variable method' => '$q->$method();',
        'braced method' => '$q->{"with"."outGlobalScopes"}();',
        'static, variable method' => 'Note::$method();',
        'nullsafe, variable method' => '$q?->$m();',
        'callable array' => 'call_user_func([$q, "withoutGlobalScopes"]);',
        'callable string, saveQuietly' => '$f = [$n, \'saveQuietly\'];',
        'callable string, getQuery' => 'array_map("getQuery", $x);',
    ]);

    it('allows ordinary dynamic access', function (string $code): void {
        expect(bypassRules($code))->not->toContain('dynamic');
    })->with([
        'a variable property' => '$x = $o->$name; $o->$name = 1;',
        'a static property' => '$x = Foo::$bar;',
        'a braced property' => '$x = $o->{"a"};',
        'strings' => '$a = ["insert", "join", "update", "hydrate"];',
        'a method call' => '$q->where("a", 1)->get();',
    ]);
});

describe('the wedding query rule', function (): void {
    $controller = static fn (string $body): string => "namespace App\Http\Controllers;\nuse App\Domains\Core\Internal\Wedding;\nfinal class Probe { public function __invoke() { {$body} } }";

    it('rejects a direct query on Wedding, whatever the spelling', function (string $code): void {
        expect(bypassRules($code))->toContain('wedding-query');
    })->with([
        'query' => 'use App\Domains\Core\Internal\Wedding; Wedding::query()->where("slug", $s)->first();',
        'where' => 'use App\Domains\Core\Internal\Wedding; Wedding::where("slug", $s)->first();',
        'find' => 'use App\Domains\Core\Internal\Wedding; Wedding::find($id);',
        'findOrFail' => 'use App\Domains\Core\Internal\Wedding; Wedding::findOrFail($id);',
        'firstWhere' => 'use App\Domains\Core\Internal\Wedding; Wedding::firstWhere("slug", $s);',
        'all' => 'use App\Domains\Core\Internal\Wedding; Wedding::all();',
        'create' => 'use App\Domains\Core\Internal\Wedding; Wedding::create(["slug" => "x"]);',
        'on' => 'use App\Domains\Core\Internal\Wedding; Wedding::on("pgsql")->get();',
        'with' => 'use App\Domains\Core\Internal\Wedding; Wedding::with("notes")->get();',
        'withoutGlobalScopes' => 'use App\Domains\Core\Internal\Wedding; Wedding::withoutGlobalScopes();',
        'new' => 'use App\Domains\Core\Internal\Wedding; $w = new Wedding;',
        'alias' => 'use App\Domains\Core\Internal\Wedding as W; W::query();',
        'group import' => 'use App\Domains\Core\Internal\{Wedding, Other}; Wedding::query();',
        'group alias' => 'use App\Domains\Core\Internal\{Wedding as W}; W::find(1);',
        'fully qualified' => '\App\Domains\Core\Internal\Wedding::query();',
        'qualified through an alias of the namespace' => 'use App\Domains\Core; Core\Internal\Wedding::query();',
        'upper case' => 'use App\Domains\Core\Internal\Wedding; WEDDING::QUERY();',
    ]);

    it('rejects a controller probe that queries Wedding by slug (task 16 proof)', function () use ($controller): void {
        $source = "<?php\n".$controller('return Wedding::query()->where("slug", request("slug"))->firstOrFail();');

        expect(array_column(TenantBypassRules::violations('app/Http/Controllers/Probe.php', $source), 'rule'))->toContain('wedding-query');
    });

    it('resolves the unqualified name inside the Core Internal namespace', function (): void {
        $source = "<?php\nnamespace App\Domains\Core\Internal;\nfinal class Foo { function f() { return Wedding::query()->get(); } }";

        expect(array_column(TenantBypassRules::violations('app/Domains/Core/Internal/Foo.php', $source), 'rule'))->toContain('wedding-query');
    });

    it('allows the class constant and the factory', function (string $code): void {
        expect(bypassRules($code))->not->toContain('wedding-query');
    })->with([
        'class constant' => 'use App\Domains\Core\Internal\Wedding; $c = Wedding::class; $this->belongsTo(Wedding::class);',
        'factory' => 'use App\Domains\Core\Internal\Wedding; Wedding::factory()->create();',
        'instanceof and type' => 'use App\Domains\Core\Internal\Wedding; function f(Wedding $w): ?Wedding { return $w instanceof Wedding ? $w : null; }',
        'another class named Wedding' => 'use App\Other\Wedding; Wedding::query();',
        'another model' => 'use App\Domains\Guests\Internal\Guest; Guest::query();',
        'a comment' => '// Wedding::query()',
        'a string' => '$s = "Wedding::query";',
        'a static query call' => '$this->wedding(); Note::query(); static::query();',
    ]);
});

describe('the route binding rule', function (): void {
    it('rejects a hand-made binding', function (string $code): void {
        expect(bypassRules($code))->toContain('route-bind');
    })->with([
        'Route::bind' => 'use Illuminate\Support\Facades\Route; Route::bind("wedding", fn ($v) => 1);',
        'Route::model' => 'use Illuminate\Support\Facades\Route; Route::model("wedding", Wedding::class);',
        'root alias' => '\Route::bind("w", fn () => 1);',
        'aliased facade' => 'use Illuminate\Support\Facades\Route as R; R::model("w", X::class);',
        'qualified, Facades\\' => 'Facades\Route::bind("w", fn () => 1);',
        'router variable' => '$router->bind("w", fn () => 1);',
        'router variable, model' => '$router->model("w", X::class);',
        'registrar variable' => '$registrar->bind("w", fn () => 1);',
        'app router' => 'app("router")->bind("w", fn () => 1);',
        'router container id' => '$r = $this->app["router"];',
        'router import' => 'use Illuminate\Routing\Router;',
        'registrar import' => 'use Illuminate\Contracts\Routing\Registrar;',
    ]);

    it('allows routes and container bindings', function (string $code): void {
        expect(bypassRules($code))->not->toContain('route-bind');
    })->with([
        'route definitions' => 'use Illuminate\Support\Facades\Route; Route::get("/", fn () => 1); Route::middleware("web")->group(fn () => 1);',
        'container bind' => '$this->app->bind(A::class, B::class); $container->bind("x", fn () => 1);',
        'a model method' => '$this->model("x"); $form->model($m);',
        'a comment' => '// Route::bind("w", fn () => 1)',
    ]);
});

describe('the validation rule', function (): void {
    it('rejects a raw exists or unique rule', function (string $code): void {
        expect(bypassRules($code))->toContain('validation');
    })->with([
        'exists string' => '$r = ["note" => "exists:notes,id"];',
        'unique string' => '$r = ["body" => "unique:notes"];',
        'among other rules' => '$r = ["note" => "required|string|exists:notes,id"];',
        'after a pipe and spaces' => '$r = ["a" => "required| unique:notes,body"];',
        'array form' => '$r = ["note" => ["required", "exists:notes,id"]];',
        'array rule, exists' => '$r = ["n" => [["exists", "notes", "id"]]];',
        'array rule, unique' => "\$r = ['n' => [['unique', 'notes', 'body']]];",
        'array rule, upper case' => '$r = ["n" => [["Exists", "notes"]]];',
        'concatenated' => '$r = "exists:".$table;',
        'upper case' => '$r = "Unique:notes,body";',
        'double quotes' => '$r = "required|unique:notes";',
        'with a model class' => '$r = "exists:App\Models\Note,id";',
        'Rule::exists' => 'use Illuminate\Validation\Rule; $r = Rule::exists("notes", "id");',
        'Rule::unique' => 'use Illuminate\Validation\Rule; $r = Rule::unique(Note::class)->ignore($id);',
        'fully qualified Rule' => '$r = \Illuminate\Validation\Rule::unique("notes");',
        'aliased Rule' => 'use Illuminate\Validation\Rule as V; $r = V::exists("notes");',
        'upper case method' => 'use Illuminate\Validation\Rule; Rule::EXISTS("notes");',
        'new Exists' => 'use Illuminate\Validation\Rules\Exists; $r = new Exists("notes", "id");',
        'new Unique, fully qualified' => '$r = new \Illuminate\Validation\Rules\Unique("notes");',
        'Exists import' => 'use Illuminate\Validation\Rules\Exists;',
        'Unique import, aliased' => 'use Illuminate\Validation\Rules\Unique as U;',
    ]);

    it('allows other rules and the helper', function (string $code): void {
        expect(bypassRules($code))->not->toContain('validation');
    })->with([
        'the helper' => 'use App\Support\Tenancy\WeddingRule; $r = [WeddingRule::exists(Note::class), WeddingRule::unique(Note::class, "body")];',
        'other string rules' => '$r = ["a" => "required|string|max:255|email|in:a,b"];',
        'other Rule methods' => 'use Illuminate\Validation\Rule; $r = [Rule::in(["a"]), Rule::requiredIf(true), Rule::enum(X::class)];',
        'a sentence' => '$m = "The value must be unique: pick another"; $n = "exists: no";',
        'a word in a string' => '$s = "uniquely"; $t = "nonexistent:x";',
        'a method named unique' => '$c->unique(); $a = array_unique($b);',
        'words inside a list' => '$b = ["x", "exists", "unique"];',
        'a comment' => '// "exists:notes,id"',
    ]);
});

describe('the wedding_id rule', function (): void {
    it('rejects the column outside the trait', function (string $code): void {
        expect(bypassRules($code))->toContain('wedding_id');
    })->with([
        'where' => 'Note::query()->where("wedding_id", $id);',
        'fillable' => '#[Fillable(["body", "wedding_id"])] class A {}',
        'update' => 'Note::query()->update(["wedding_id" => $b]);',
        'qualified' => '$q->where("notes.wedding_id", 1);',
        'single quotes' => "\$q->where('wedding_id', 1);",
        'get attribute' => '$n->getAttribute("wedding_id");',
    ]);

    it('allows the word in a sentence and the property', function (string $code): void {
        expect(bypassRules($code))->not->toContain('wedding_id');
    })->with([
        'a sentence' => '$m = "Job carries no wedding_id";',
        'a property' => '$x = $note->wedding_id;',
        'another column' => '$q->where("wedding_slug", 1)->where("weddings.id", 2);',
        'a comment' => '// where("wedding_id", 1)',
    ]);
});

describe('the queue rule', function (): void {
    $inDomain = static fn (string $code): array => array_values(array_unique(array_column(
        TenantBypassRules::violations('app/Domains/Guests/Internal/Foo.php', "<?php\n{$code}\n"),
        'rule',
    )));

    it('rejects, in a domain, a closure or a chain put in the queue', function (string $code) use ($inDomain): void {
        expect($inDomain($code))->toContain('queue');
    })->with([
        'Bus::chain' => 'Bus::chain([fn () => 1, new SendReminder])->dispatch();',
        'Bus::dispatch' => 'Bus::dispatch(fn () => 1);',
        'Bus::batch' => 'Bus::batch([])->dispatch();',
        'Bus, fully qualified' => '\Illuminate\Support\Facades\Bus::chain([]);',
        'Bus import' => 'use Illuminate\Support\Facades\Bus;',
        'Bus aliased' => 'use Illuminate\Support\Facades\Bus as B; B::chain([]);',
        'Queue::push' => 'Queue::push(new Job);',
        'Queue import' => 'use Illuminate\Support\Facades\Queue;',
        'Dispatcher import' => 'use Illuminate\Contracts\Bus\Dispatcher;',
        'queue contract import' => 'use Illuminate\Contracts\Queue\Queue;',
        'afterResponse' => 'dispatch(new SendReminder($id))->afterResponse();',
        'dispatchAfterResponse' => 'SendReminder::dispatchAfterResponse($id);',
        'chain' => 'SendReminder::dispatch($id)->chain([fn () => 1]);',
        'withChain' => '$pending->withChain([]);',
        'dispatch_sync of a closure' => 'dispatch_sync(function () { return 1; });',
        'dispatch_sync of an arrow function' => 'dispatch_sync(fn () => 1);',
        'queueable closure' => '$l = queueable(function () {});',
    ]);

    it('allows jobs, synchronous dispatch of a class, and defer', function (string $code) use ($inDomain): void {
        expect($inDomain($code))->not->toContain('queue');
    })->with([
        'dispatch of a job' => 'dispatch(new SendReminder($id)); SendReminder::dispatch($id);',
        'dispatchSync of a class' => 'SendReminder::dispatchSync($id); dispatch_sync(new SendReminder($id));',
        'defer with carry' => 'defer($context->carry(fn () => 1));',
        'a Bus trait' => 'use Illuminate\Bus\Queueable; class A { use Queueable; }',
        'another facade' => 'use Illuminate\Support\Facades\Mail; Mail::to($x)->send($m);',
        'a method named chain on a string helper' => '$s = Str::of($x)->chain;',
        'a comment' => '// Bus::chain([])',
    ]);

    it('applies to the domains only', function (): void {
        $code = "<?php\nBus::chain([fn () => 1]); dispatch_sync(fn () => 1);\n";

        expect(array_column(TenantBypassRules::violations('app/Http/Controllers/Foo.php', $code), 'rule'))->not->toContain('queue')
            ->and(array_column(TenantBypassRules::violations('app/Domains/Guests/Internal/Foo.php', $code), 'rule'))->toContain('queue');
    });
});

it('tolerates raw table access in migrations only (m25)', function (): void {
    $files = TenantBypassRules::files(BYPASS_ROOT);

    expect(array_filter($files, fn (string $file): bool => str_starts_with($file, 'database/migrations/')))->toBe([])
        ->and($files)->toContain('database/seeders/DatabaseSeeder.php')
        ->and(TenantBypassRules::violations('database/factories/X.php', '<?php DB::table("notes")->get();'))->not->toBe([]);
});
