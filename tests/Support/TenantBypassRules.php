<?php

declare(strict_types=1);

namespace Tests\Support;

use FilesystemIterator;
use PhpToken;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Règles d'architecture « anti-contournement » (S5, tâche 16), complément de `tests/Arch/TenantBypassTest.php`. Le
 * contrôle principal est **à l'exécution** (`WeddingBuilder`, `WeddingQueryBuilder`, trait `BelongsToWedding`) ; ces règles
 * y ajoutent une interdiction par fichier. Lecture des **jetons** PHP : les commentaires, PHPDoc et chaînes ne comptent
 * pas, sauf pour les règles `validation`, `wedding_id` et `dynamic`, qui lisent des chaînes.
 *
 * Alias résolus : `use X as Y`, `use X\{A, B as C}`, noms qualifiés, `\DB`, nom relatif à l'espace de noms du fichier.
 *
 * Règles (identifiant : ce qui est interdit) :
 *
 * - `db` : la façade `DB` (sauf transactions et `prohibitDestructiveCommands`), `DatabaseManager`, `Connection`,
 *   `ConnectionInterface`, `ConnectionResolverInterface`, et le conteneur `app('db')` ;
 * - `scope` : `withoutGlobalScope(s)`, `withoutGlobalScopesExcept`, `newQueryWithoutScope(s)`, `newModelQuery`,
 *   `newQuery`, `newQueryForRestoration`, `getQuery`, `toBase`, `hydrate`, `fromQuery`, `newFromBuilder`,
 *   `forTrustedRowAccess`, `markScoped` ;
 * - `quiet` : `saveQuietly`, `createQuietly`, `updateQuietly`, `deleteQuietly`, `forceDeleteQuietly`, `restoreQuietly`,
 *   `incrementQuietly`, `decrementQuietly`, `touchQuietly`, `withoutEvents`, `unsetEventDispatcher` ;
 * - `bulk` : `insert`, `insertOrIgnore`, `insertGetId`, `insertUsing`, `insertOrIgnoreUsing`, `insertOrIgnoreReturning`,
 *   `upsert`, `updateOrInsert`, `updateFrom`, `truncate` ;
 * - `join` : `join`, `joinWhere`, `joinSub`, `leftJoin*`, `rightJoin*`, `crossJoin*`, `joinLateral`. `Collection::join()`
 *   est interdit aussi : utiliser `implode()` ;
 * - `raw` : `*Raw()` (`whereRaw`, `selectRaw`…), `raw`, `statement`, `unprepared`, `affectingStatement`, `selectOne`,
 *   `getPdo`, `getReadPdo`, `getConnection`, et les classes `Expression` ;
 * - `dynamic` : un appel de méthode dynamique (`$o->$m()`, `$o->{'x'}()`) ou une chaîne égale à l'un des noms
 *   `scope`/`quiet`/`bulk` distinctifs (`call_user_func([$q, 'withoutGlobalScopes'])`) : il cacherait un des appels ci-dessus ;
 * - `wedding-query` : toute requête directe sur `Wedding` (`Wedding::query()`, `where`, `find*`, `create`, `on`…,
 *   `new Wedding`), sauf `Wedding::class` et `Wedding::factory()`, et tout `->query()` appelé sur une instance ;
 *   à l'exécution, `WeddingRootQueryBuilder` refuse de toute façon de lister les mariages ;
 * - `table` : `setTable()`, l'affectation `->from =` ou `->table =`, `new class extends …` : changer de table sans `from()`
 *   (un modèle sans trait sur une table de mariage, que `WeddingModelCoverageTest` ne voit pas) ;
 * - `subquery` : `from`, `fromSub`, `fromRaw`, `selectSub`, `union(All)`, `where(Not)Exists` : une sous-requête ou un changement de
 *   table n'est pas borné au mariage (à l'exécution, `WeddingQueryBuilder` n'accepte que le builder Eloquent scopé) ;
 * - `route-bind` : `Route::bind`, `Route::model`, `$router->bind()`, `$router->model()`, les classes `Router` et
 *   `Registrar`, `app('router')` : un `Route::bind` maison rendrait un `Wedding` sans passer par le contexte ;
 * - `validation` : les chaînes `exists:` et `unique:`, `Rule::exists`, `Rule::unique`, `new Exists`, `new Unique` :
 *   utiliser `WeddingRule::exists()` et `unique()` ;
 * - `wedding_id` : la chaîne `wedding_id` ou `table.wedding_id` seule (le trait la gère : `where`, `#[Fillable]`, `update`, `insert`…) ;
 * - `queue` (dossier `app/Domains` seulement) : `Bus`, `Queue`, `afterResponse`, `dispatchAfterResponse`, `chain`,
 *   `withChain`, `dispatch_sync(closure)`, `queueable` : ils mettent en file une closure sans contexte de mariage.
 *
 * Limites assumées : une chaîne construite (`'with'.'outGlobalScopes'`) ou un nom de méthode lu d'une variable échappent
 * à la lecture ; une variable typée `Wedding` (`$wedding->newQuery()`) n'est pas suivie ; les migrations (dossier
 * `database/migrations`) ne sont pas lues : du DDL, hors requête, sans contexte. Le contrôle d'exécution reste la protection.
 */
final class TenantBypassRules
{
    public const array ROOTS = ['app', 'bootstrap', 'config', 'database', 'routes'];

    private const string WEDDING_CLASS = 'app\\domains\\core\\internal\\wedding';

    /** Membres de la façade `DB` qui ne lisent ni n'écrivent de ligne. */
    private const array SAFE_DB_MEMBERS = ['transaction', 'begintransaction', 'commit', 'rollback', 'transactionlevel', 'prohibitdestructivecommands', 'listen', 'whenqueryingforlongerthan'];

    private const array DB_CLASSES = [
        'illuminate\\support\\facades\\db',
        'illuminate\\database\\databasemanager',
        'illuminate\\database\\connection',
        'illuminate\\database\\connectioninterface',
        'illuminate\\database\\connectionresolverinterface',
    ];

    private const array EXPRESSION_CLASSES = ['illuminate\\database\\query\\expression', 'illuminate\\contracts\\database\\query\\expression'];

    private const array SCOPE_CALLS = [
        'withoutglobalscope', 'withoutglobalscopes', 'withoutglobalscopesexcept', 'newquerywithoutscope', 'newquerywithoutscopes',
        'newmodelquery', 'newquery', 'newqueryforrestoration', 'getquery', 'tobase', 'hydrate', 'fromquery', 'newfrombuilder',
        'fortrustedrowaccess', 'markscoped', 'allowinstancewrite', 'pintowedding',
    ];

    private const array QUIET_CALLS = [
        'savequietly', 'createquietly', 'updatequietly', 'deletequietly', 'forcedeletequietly', 'restorequietly', 'incrementquietly',
        'decrementquietly', 'touchquietly', 'withoutevents', 'unseteventdispatcher',
    ];

    private const array BULK_CALLS = [
        'insert', 'insertorignore', 'insertgetid', 'insertusing', 'insertorignoreusing', 'insertorignorereturning', 'upsert',
        'updateorinsert', 'updatefrom', 'truncate',
    ];

    private const array JOIN_CALLS = [
        'join', 'joinwhere', 'joinsub', 'leftjoin', 'leftjoinwhere', 'leftjoinsub', 'rightjoin', 'rightjoinwhere', 'rightjoinsub',
        'crossjoin', 'crossjoinsub', 'joinlateral', 'leftjoinlateral',
    ];

    private const array RAW_CALLS = ['raw', 'statement', 'unprepared', 'affectingstatement', 'selectone', 'getpdo', 'getreadpdo', 'getconnection', 'resolveconnection', 'getconnectionresolver'];

    /** Sous-requêtes et changements de table : `from` (y compris `Mailable::from`, à inscrire en liste blanche), `fromSub`, `fromRaw`, `selectSub`, `union`, `*Exists`. */
    private const array SUBQUERY_CALLS = [
        'from', 'fromsub', 'fromraw', 'selectsub', 'union', 'unionall', 'whereexists', 'orwhereexists', 'wherenotexists', 'orwherenotexists', 'joinlateral', 'leftjoinlateral',
    ];

    private const array QUEUE_CALLS = ['afterresponse', 'dispatchafterresponse', 'chain', 'withchain'];

    private const array ROUTE_CLASSES = ['illuminate\\routing\\router', 'illuminate\\contracts\\routing\\registrar'];

    /** @var list<string> Noms de variables qui désignent le routeur. */
    private const array ROUTER_VARIABLES = ['$router', '$registrar', '$routes'];

    /**
     * @return list<string> chemins relatifs à `$root` des fichiers PHP lus (hors migrations)
     */
    public static function files(string $root): array
    {
        $found = [];

        foreach (self::ROOTS as $directory) {
            $base = $root.'/'.$directory;

            if (! is_dir($base)) {
                continue;
            }

            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS)) as $file) {
                $relative = $directory.'/'.substr($file->getPathname(), strlen($base) + 1);

                if ($file->isFile() && $file->getExtension() === 'php' && ! str_starts_with($relative, 'database/migrations/')) {
                    $found[] = $relative;
                }
            }
        }

        sort($found);

        return $found;
    }

    /**
     * @return list<array{rule: string, line: int, message: string}>
     */
    public static function violations(string $path, string $source): array
    {
        $tokens = self::code($source);
        $context = self::context($tokens);
        $domain = str_starts_with($path, 'app/Domains/');
        $found = [];

        $add = static function (string $rule, int $line, string $message) use (&$found): void {
            $found[] = ['rule' => $rule, 'line' => $line, 'message' => $message];
        };

        foreach ($context['imports'] as $import) {
            self::checkImport($import['class'], $import['line'], $domain, $add);
        }

        foreach ($tokens as $i => $token) {
            if ($token->is(T_NEW) && ($tokens[$i + 1] ?? null)?->is(T_CLASS)) {
                self::checkAnonymousClass($tokens, $i, $add);
            }

            if ($token->is(T_CONSTANT_ENCAPSED_STRING) || $token->is(T_ENCAPSED_AND_WHITESPACE)) {
                self::checkString($tokens, $i, $add);

                continue;
            }

            if ($token->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON])) {
                $next = $tokens[$i + 1] ?? null;

                if ($token->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR]) && $next?->is(T_STRING) && in_array(strtolower($next->text), ['from', 'table'], true) && ($tokens[$i + 2] ?? null)?->text === '=') {
                    $add('table', $token->line, "assigns ->{$next->text}: it changes the table of a query or a model without from()");
                }

                if (($next?->text === '{' && self::callFollowsBraces($tokens, $i + 1)) || ($next?->is(T_VARIABLE) && ($tokens[$i + 2] ?? null)?->text === '(')) {
                    $add('dynamic', $token->line, 'calls a method whose name is not written out: it could hide a forbidden call');
                }

                continue;
            }

            if ($token->is([T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED])) {
                if (isset($context['use'][$i])) {
                    continue;
                }

                self::checkName($tokens, $i, $context, $domain, $add);
            }
        }

        usort($found, static fn (array $a, array $b): int => $a['line'] <=> $b['line']);

        return $found;
    }

    /**
     * @param  callable(string, int, string): void  $add
     */
    private static function checkImport(string $class, int $line, bool $domain, callable $add): void
    {
        $class = strtolower($class);

        if (in_array($class, ['illuminate\\support\\facades\\db'], true)) {
            return; // l'usage est contrôlé, pas l'import
        }

        if (in_array($class, self::DB_CLASSES, true)) {
            $add('db', $line, "imports {$class}: a connection runs SQL outside the wedding scope");
        } elseif (in_array($class, self::EXPRESSION_CLASSES, true)) {
            $add('raw', $line, "imports {$class}: raw SQL can bypass the wedding scope");
        } elseif (in_array($class, self::ROUTE_CLASSES, true)) {
            $add('route-bind', $line, "imports {$class}: a hand-made route binding would skip the wedding context");
        } elseif (in_array($class, ['illuminate\\validation\\rules\\exists', 'illuminate\\validation\\rules\\unique'], true)) {
            $add('validation', $line, "imports {$class}: use WeddingRule::exists() / unique()");
        } elseif ($domain && in_array($class, ['illuminate\\support\\facades\\bus', 'illuminate\\support\\facades\\queue', 'illuminate\\contracts\\bus\\dispatcher', 'illuminate\\bus\\dispatcher', 'illuminate\\contracts\\queue\\queue', 'illuminate\\queue\\queue'], true)) {
            $add('queue', $line, "imports {$class}: queue a WeddingJob class, never a closure or a chain of closures");
        }
    }

    /**
     * @param  list<PhpToken>  $tokens
     * @param  array{namespace: string, aliases: array<string, string>, imports: list<array{class: string, line: int}>, use: array<int, true>}  $context
     * @param  callable(string, int, string): void  $add
     */
    private static function checkName(array $tokens, int $i, array $context, bool $domain, callable $add): void
    {
        $token = $tokens[$i];
        $before = $tokens[$i - 1] ?? null;
        $after = $tokens[$i + 1] ?? null;
        $isMember = $before?->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON]) ?? false;
        $short = strtolower($token->text);

        if ($isMember) {
            if ($after?->text === '(') {
                self::checkMemberCall($tokens, $i, $short, $domain, $add);
            }

            return;
        }

        if ($before?->is([T_FUNCTION, T_CONST, T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM, T_NAMESPACE]) || $before?->is(T_ATTRIBUTE)) {
            return;
        }

        // Fonctions (appel sans objet) : `dispatch_sync(fn …)`, `queueable()`.
        if ($after?->text === '(' && ! $before?->is(T_NEW)) {
            if ($domain && $short === 'dispatch_sync' && ($tokens[$i + 2] ?? null)?->is([T_FUNCTION, T_FN, T_STATIC])) {
                $add('queue', $token->line, 'dispatches a closure synchronously: use a WeddingJob class');
            } elseif ($domain && $short === 'queueable') {
                $add('queue', $token->line, 'queueable() queues a closure: use a WeddingJob class');
            }

            return;
        }

        $candidates = self::resolve($token->text, $context);

        // Un nom de classe interdit, quelle que soit sa forme (nom complet, alias, `::class`, `new`, type).
        if (self::matches($candidates, [...self::DB_CLASSES, ...self::EXPRESSION_CLASSES, ...self::ROUTE_CLASSES]) && ! self::matches($candidates, ['illuminate\\support\\facades\\db'])) {
            $rule = self::matches($candidates, self::EXPRESSION_CLASSES) ? 'raw' : (self::matches($candidates, self::ROUTE_CLASSES) ? 'route-bind' : 'db');
            $add($rule, $token->line, "uses {$token->text}: raw SQL or a connection is not bound to the wedding");
        }

        if ($after?->is(T_DOUBLE_COLON)) {
            $member = strtolower($tokens[$i + 2]->text ?? '');
            $isCall = ($tokens[$i + 3] ?? null)?->text === '(';

            if (self::matches($candidates, ['illuminate\\support\\facades\\db']) && ! in_array($member, self::SAFE_DB_MEMBERS, true)) {
                $add('db', $token->line, "{$token->text}::{$tokens[$i + 2]->text}() runs SQL outside the wedding scope: use the models");
            }

            if (self::matches($candidates, [self::WEDDING_CLASS]) && ! in_array($member, ['class', 'factory'], true)) {
                $add('wedding-query', $token->line, "{$token->text}::{$tokens[$i + 2]->text} queries every wedding: Wedding is resolved by the context only");
            }

            if (self::matches($candidates, ['illuminate\\support\\facades\\route']) && in_array($member, ['bind', 'model'], true)) {
                $add('route-bind', $token->line, "{$token->text}::{$tokens[$i + 2]->text}() is a hand-made binding: Wedding::resolveRouteBinding() is the only one");
            }

            if (self::matches($candidates, ['illuminate\\validation\\rule']) && in_array($member, ['exists', 'unique'], true) && $isCall) {
                $add('validation', $token->line, "{$token->text}::{$tokens[$i + 2]->text}() reads every wedding: use WeddingRule::{$member}()");
            }

            if ($domain && self::matches($candidates, ['illuminate\\support\\facades\\bus', 'illuminate\\support\\facades\\queue'])) {
                $add('queue', $token->line, "{$token->text}:: queues outside the WeddingJob path: use a WeddingJob class");
            }

            return;
        }

        if ($before?->is(T_NEW)) {
            if (self::matches($candidates, [self::WEDDING_CLASS])) {
                $add('wedding-query', $token->line, 'new Wedding builds a model that can query every wedding');
            }

            if (self::matches($candidates, ['illuminate\\validation\\rules\\exists', 'illuminate\\validation\\rules\\unique'])) {
                $add('validation', $token->line, "new {$token->text} reads every wedding: use WeddingRule");
            }
        }
    }

    /**
     * @param  list<PhpToken>  $tokens
     * @param  callable(string, int, string): void  $add
     */
    private static function checkMemberCall(array $tokens, int $i, string $name, bool $domain, callable $add): void
    {
        $token = $tokens[$i];
        $line = $token->line;
        $display = $token->text;

        if ($name === 'query' && ($tokens[$i - 1] ?? null)?->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR])) {
            $add('wedding-query', $line, 'calls ->query() on an instance: it starts a query from a model object (a Wedding would list every wedding): use Model::query()');
        } elseif (in_array($name, self::SCOPE_CALLS, true)) {
            $add('scope', $line, "calls {$display}(): it removes or skips the wedding scope");
        } elseif (in_array($name, self::QUIET_CALLS, true)) {
            $add('quiet', $line, "calls {$display}(): it silences the model events that check the wedding");
        } elseif (in_array($name, self::BULK_CALLS, true)) {
            $add('bulk', $line, "calls {$display}(): a bulk write accepts any wedding_id");
        } elseif ($name === 'settable') {
            $add('table', $line, 'calls setTable(): it points a model at another table, so a wedding table could be read without BelongsToWedding');
        } elseif (in_array($name, self::SUBQUERY_CALLS, true)) {
            $add('subquery', $line, "calls {$display}(): a sub-query or a changed table is not bound to the wedding (use whereHas(), withCount(), or whereIn('id', Model::query()->select('id')))");
        } elseif (in_array($name, self::JOIN_CALLS, true)) {
            $add('join', $line, "calls {$display}(): a join reaches rows of other weddings (Collection::join: use implode())");
        } elseif (in_array($name, self::RAW_CALLS, true) || preg_match('/^(or)?(where|select|having|groupby|orderby|orderbydesc|from)raw$/', $name) === 1) {
            $add('raw', $line, "calls {$display}(): raw SQL is not bound to the wedding");
        } elseif ($domain && in_array($name, self::QUEUE_CALLS, true)) {
            $add('queue', $line, "calls {$display}(): it queues work without a wedding job");
        } elseif (in_array($name, ['bind', 'model'], true)) {
            $owner = $tokens[$i - 2] ?? null;

            if ($owner?->is(T_VARIABLE) && in_array(strtolower($owner->text), self::ROUTER_VARIABLES, true)) {
                $add('route-bind', $line, "calls {$owner->text}->{$display}(): a hand-made route binding");
            } elseif ($owner?->text === ')' && self::routerCallChain($tokens, $i - 2)) {
                $add('route-bind', $line, "calls app('router')->{$display}(): a hand-made route binding");
            }
        }
    }

    /**
     * `new class extends Model { protected $table = '…'; }` : un modèle sans trait sur une table de mariage, que le test de
     * couverture ne peut pas lister (classe anonyme). Toute classe anonyme qui étend quelque chose est refusée.
     *
     * @param  list<PhpToken>  $tokens
     * @param  callable(string, int, string): void  $add
     */
    private static function checkAnonymousClass(array $tokens, int $i, callable $add): void
    {
        for ($j = $i + 2; isset($tokens[$j]) && $tokens[$j]->text !== '{'; $j++) {
            if ($tokens[$j]->is(T_EXTENDS)) {
                $add('table', $tokens[$i]->line, 'declares an anonymous class that extends another: a model declared this way escapes the BelongsToWedding coverage test');

                return;
            }
        }
    }

    /**
     * @param  list<PhpToken>  $tokens
     * @param  callable(string, int, string): void  $add
     */
    private static function checkString(array $tokens, int $i, callable $add): void
    {
        $token = $tokens[$i];
        $text = $token->is(T_CONSTANT_ENCAPSED_STRING) ? substr($token->text, 1, -1) : $token->text;
        $lower = strtolower($text);

        if (preg_match('/^\s*([a-z_]+\.)?wedding_id\s*$/', $lower) === 1) {
            $add('wedding_id', $token->line, "names the column wedding_id ({$token->text}): the BelongsToWedding trait owns it");
        }

        if (preg_match('/(^|\|)\s*(exists|unique):(\z|[a-z_\\\\])/i', $text) === 1) {
            $add('validation', $token->line, "string rule {$token->text} reads every wedding: use WeddingRule::exists() / unique()");
        }

        if ($token->is(T_CONSTANT_ENCAPSED_STRING)) {
            $before = $tokens[$i - 1] ?? null;
            $owner = $tokens[$i - 2] ?? null;

            if (in_array($lower, self::distinctiveNames(), true)) {
                $add('dynamic', $token->line, "the string {$token->text} names a forbidden method: it hides a dynamic call");
            }

            $after = $tokens[$i + 1] ?? null;
            $normalized = str_replace('\\\\', '\\', $lower);

            if (preg_match('/\A(db)(\.[a-z.]+)?\z/', $lower) === 1 && (($before?->text === '(' && in_array(strtolower($owner?->text ?? ''), ['app', 'resolve', 'make', 'makewith', 'get', 'has', 'bound'], true)) || $before?->text === '[' && $after?->text === ']')) {
                $add('db', $token->line, "resolves the container service {$token->text}: a connection runs SQL outside the wedding scope");
            }

            if (str_ends_with($normalized, 'facades\\db') || ($lower === 'db' && $before?->text === '[' && $after?->text === ',')) {
                $add('db', $token->line, "names the DB facade as a string ({$token->text}): it would call SQL outside the wedding scope");
            }

            if (in_array($lower, ['exists', 'unique'], true) && $before?->text === '[' && $after?->text === ',') {
                $add('validation', $token->line, "array rule [{$token->text}, …] reads every wedding: use WeddingRule::{$lower}()");
            }

            if ($lower === 'router' && ($before?->text === '(' || $before?->text === '[')) {
                $add('route-bind', $token->line, "resolves the container service {$token->text}: a hand-made route binding");
            }
        }
    }

    /**
     * Noms assez distinctifs pour que la chaîne seule soit suspecte (pas `insert`, `join`, `raw`, `truncate`…).
     *
     * @return list<string>
     */
    private static function distinctiveNames(): array
    {
        return array_values(array_diff(
            [...self::SCOPE_CALLS, ...self::QUIET_CALLS, 'upsert', 'insertorignore', 'updateorinsert', 'fromsub', 'fromraw', 'selectsub'],
            ['newquery', 'hydrate', 'tobase'],
        ));
    }

    /**
     * Vrai si l'accolade ouvrante à `$open` est suivie, une fois fermée, d'une `(` : `$o->{'x'}()`.
     *
     * @param  list<PhpToken>  $tokens
     */
    private static function callFollowsBraces(array $tokens, int $open): bool
    {
        for ($depth = 0, $j = $open, $count = count($tokens); $j < $count; $j++) {
            $depth += $tokens[$j]->text === '{' ? 1 : ($tokens[$j]->text === '}' ? -1 : 0);

            if ($depth === 0) {
                return ($tokens[$j + 1] ?? null)?->text === '(';
            }
        }

        return false;
    }

    /**
     * Vrai si la parenthèse fermante à `$close` termine `app('router')`, `resolve('router')`, `Route::getFacadeRoot()`…
     *
     * @param  list<PhpToken>  $tokens
     */
    private static function routerCallChain(array $tokens, int $close): bool
    {
        $string = $tokens[$close - 1] ?? null;

        return $string?->is(T_CONSTANT_ENCAPSED_STRING) === true && strtolower(trim($string->text, '\'"')) === 'router';
    }

    /**
     * `true` si l'un des noms résolus est dans `$classes` (déjà en minuscules).
     *
     * @param  list<string>  $candidates
     * @param  list<string>  $classes
     */
    private static function matches(array $candidates, array $classes): bool
    {
        return array_intersect($candidates, $classes) !== [];
    }

    /**
     * Noms complets possibles (minuscules, sans `\` initial) de `$name` dans ce fichier : alias d'un `use`, nom complet,
     * ou relatif à l'espace de noms (le nom seul, pour un alias global comme `\DB`).
     *
     * @param  array{namespace: string, aliases: array<string, string>, imports: list<array{class: string, line: int}>, use: array<int, true>}  $context
     * @return list<string>
     */
    private static function resolve(string $name, array $context): array
    {
        $lower = strtolower(ltrim($name, '\\'));
        $segments = explode('\\', $lower);

        if (! str_starts_with($name, '\\') && isset($context['aliases'][$segments[0]])) {
            $candidates = [strtolower($context['aliases'][$segments[0]]).(count($segments) > 1 ? '\\'.implode('\\', array_slice($segments, 1)) : '')];
        } else {
            $candidates = str_starts_with($name, '\\') || $context['namespace'] === '' ? [$lower] : [$context['namespace'].'\\'.$lower, $lower];
        }

        // Alias global des façades (`\DB`, `DB`) et nom relatif `Facades\DB`.
        foreach ($candidates as $candidate) {
            if (! str_contains($candidate, '\\')) {
                $candidates[] = 'illuminate\\support\\facades\\'.$candidate;
            } elseif (str_starts_with($candidate, 'facades\\')) {
                $candidates[] = 'illuminate\\support\\'.$candidate;
            }
        }

        return array_values(array_unique($candidates));
    }

    /**
     * Espace de noms, alias des `use` (alias en minuscules → classe) et imports (classe complète, ligne).
     *
     * @param  list<PhpToken>  $tokens
     * @return array{namespace: string, aliases: array<string, string>, imports: list<array{class: string, line: int}>, use: array<int, true>}
     */
    private static function context(array $tokens): array
    {
        $namespace = '';
        $aliases = [];
        $imports = [];
        $useTokens = [];
        $depth = 0;

        for ($i = 0, $count = count($tokens); $i < $count; $i++) {
            $token = $tokens[$i];

            if ($token->text === '{' || $token->is(T_CURLY_OPEN) || $token->is(T_DOLLAR_OPEN_CURLY_BRACES)) {
                $depth++;
            } elseif ($token->text === '}') {
                $depth--;
            }

            if ($token->is(T_NAMESPACE) && ($tokens[$i + 1] ?? null)?->is([T_STRING, T_NAME_QUALIFIED])) {
                $namespace = strtolower($tokens[$i + 1]->text);

                continue;
            }

            if (! $token->is(T_USE) || $depth > 0 || ! ($tokens[$i + 1] ?? null)?->is([T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NS_SEPARATOR])) {
                continue;
            }

            $base = ltrim($tokens[$i + 1]->text, '\\');
            $j = $i + 2;
            $start = $i;

            if (($tokens[$j] ?? null)?->is(T_NS_SEPARATOR) && ($tokens[$j + 1] ?? null)?->text === '{') {
                // use A\B\{C, D as E, F\G};
                for ($j += 2; $j < $count && $tokens[$j]->text !== '}'; $j++) {
                    if (! $tokens[$j]->is([T_STRING, T_NAME_QUALIFIED])) {
                        continue;
                    }

                    $class = $base.'\\'.$tokens[$j]->text;
                    $alias = self::lastSegment($tokens[$j]->text);

                    if (($tokens[$j + 1] ?? null)?->is(T_AS) && ($tokens[$j + 2] ?? null)?->is(T_STRING)) {
                        $alias = $tokens[$j + 2]->text;
                        $j += 2;
                    }

                    $aliases[strtolower($alias)] = $class;
                    $imports[] = ['class' => $class, 'line' => $tokens[$j]->line];
                }
            } else {
                $alias = self::lastSegment($base);

                if (($tokens[$j] ?? null)?->is(T_AS) && ($tokens[$j + 1] ?? null)?->is(T_STRING)) {
                    $alias = $tokens[$j + 1]->text;
                }

                $aliases[strtolower($alias)] = $base;
                $imports[] = ['class' => $base, 'line' => $token->line];
            }

            while ($j < $count && $tokens[$j]->text !== ';') {
                $j++;
            }

            for ($k = $start; $k <= $j; $k++) {
                $useTokens[$k] = true;
            }

            $i = $j;
        }

        return ['namespace' => $namespace, 'aliases' => $aliases, 'imports' => $imports, 'use' => $useTokens];
    }

    /**
     * @return list<PhpToken>
     */
    private static function code(string $source): array
    {
        return array_values(array_filter(
            PhpToken::tokenize($source),
            static fn (PhpToken $token): bool => ! $token->is([T_WHITESPACE, T_COMMENT, T_DOC_COMMENT]),
        ));
    }

    private static function lastSegment(string $name): string
    {
        $position = strrpos($name, '\\');

        return $position === false ? $name : substr($name, $position + 1);
    }
}
