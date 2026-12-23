<?php

declare(strict_types=1);

use App\Support\Tenancy\WeddingContext;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use Tests\Support\RuntimeRules;

/*
 * Tâche 70 : aucune classe de `app/` ne reçoit `WeddingContext` par son constructeur ni ne le garde en propriété. Le
 * contexte est `scoped` (recréé à chaque requête et job) ; un objet gardé d'une requête à l'autre (contrôleur gardé sur
 * sa route, middleware, provider) lirait sinon le contexte d'une requête passée. On le résout à l'appel :
 * `WeddingContext::current()`, ou une injection de méthode (`handle(WeddingContext $context)` d'une commande).
 *
 * Aucune exception aujourd'hui. En ajouter une exige une raison écrite ici (classe jamais gardée au-delà d'un appel).
 * Deux règles : la première lit les types déclarés (reflection) ; la seconde lit le source (AST) et attrape ce que les
 * types ne voient pas : propriété sans type, `object` ou `mixed` qui reçoit `WeddingContext::current()` ou
 * `app(WeddingContext::class)`, et closure gardée en propriété qui capture l'instance.
 * Le cycle réel de deux requêtes est rejoué par tests/Feature/Tenancy/ControllerReuseTest.php.
 */

/** @var array<class-string, string> classe => raison */
const WEDDING_CONTEXT_HOLDER_EXCEPTIONS = [];

/**
 * @param  ReflectionClass<object>  $class
 * @return list<string>
 */
function weddingContextHolders(ReflectionClass $class): array
{
    $holds = static function (?ReflectionType $type): bool {
        $types = match (true) {
            $type instanceof ReflectionNamedType => [$type],
            $type instanceof ReflectionUnionType, $type instanceof ReflectionIntersectionType => $type->getTypes(),
            default => [],
        };

        foreach ($types as $named) {
            if ($named instanceof ReflectionNamedType && ! $named->isBuiltin() && is_a($named->getName(), WeddingContext::class, true)) {
                return true;
            }
        }

        return false;
    };

    $violations = [];
    $name = $class->getName();
    $constructor = $class->getConstructor();

    if ($constructor !== null && $constructor->getDeclaringClass()->getName() === $name) {
        foreach ($constructor->getParameters() as $parameter) {
            if ($holds($parameter->getType())) {
                $violations[] = "{$name}::__construct(\${$parameter->getName()})";
            }
        }
    }

    foreach ($class->getProperties() as $property) {
        if ($property->getDeclaringClass()->getName() === $name && $holds($property->getType())) {
            $violations[] = "{$name}::\${$property->getName()}";
        }
    }

    return $violations;
}

/**
 * @return list<string> « ligne N » de chaque affectation en propriété d'un contexte résolu (ou d'une closure qui le capture)
 */
function weddingContextCaptures(string $code): array
{
    $statements = (new ParserFactory)->createForHostVersion()->parse($code) ?? [];
    $finder = new NodeFinder;

    $resolves = static fn (Node $node): bool => ($node instanceof Expr\StaticCall
            && $node->class instanceof Node\Name
            && is_a($node->class->toString(), WeddingContext::class, true)
            && $node->name instanceof Node\Identifier && $node->name->toString() === 'current')
        || ($node instanceof Expr\FuncCall
            && $node->name instanceof Node\Name && $node->name->toString() === 'app'
            && isset($node->args[0]) && $node->args[0] instanceof Node\Arg
            && $node->args[0]->value instanceof Expr\ClassConstFetch
            && $node->args[0]->value->class instanceof Node\Name
            && is_a($node->args[0]->value->class->toString(), WeddingContext::class, true));

    $lines = [];

    foreach ($finder->findInstanceOf($statements, Node\FunctionLike::class) as $function) {
        $assigns = $finder->findInstanceOf($function->getStmts() ?? [], Expr\Assign::class);

        /** @var array<string, true> $tainted variables that hold the context (or a closure capturing it) */
        $tainted = [];
        $carries = static function (Node $expr) use ($finder, $resolves, &$tainted): bool {
            if ($resolves($expr)) {
                return true;
            }
            if ($expr instanceof Expr\Variable && is_string($expr->name)) {
                return isset($tainted[$expr->name]);
            }
            if ($expr instanceof Expr\ArrowFunction) {
                return $finder->findFirst([$expr->expr], static fn (Node $n): bool => $n instanceof Expr\Variable && is_string($n->name) && isset($tainted[$n->name])) !== null;
            }
            if ($expr instanceof Expr\Closure) {
                foreach ($expr->uses as $use) {
                    if (is_string($use->var->name) && isset($tainted[$use->var->name])) {
                        return true;
                    }
                }
            }

            return false;
        };

        for ($pass = 0; $pass < 3; $pass++) {
            foreach ($assigns as $assign) {
                if ($assign->var instanceof Expr\Variable && is_string($assign->var->name) && $carries($assign->expr)) {
                    $tainted[$assign->var->name] = true;
                }
            }
        }

        foreach ($assigns as $assign) {
            $target = $assign->var;
            while ($target instanceof Expr\ArrayDimFetch) {
                $target = $target->var;
            }

            if (($target instanceof Expr\PropertyFetch || $target instanceof Expr\StaticPropertyFetch) && $carries($assign->expr)) {
                $lines[] = 'line '.$assign->getStartLine();
            }
        }
    }

    return array_values(array_unique($lines));
}

it('lets no class of app/ keep a resolved wedding context in a property, typed or not', function (): void {
    $violations = [];

    foreach (RuntimeRules::files(__DIR__.'/../..', 'app') as $path) {
        foreach (weddingContextCaptures((string) file_get_contents(__DIR__.'/../../'.$path)) as $where) {
            $violations[] = "{$path} {$where}";
        }
    }

    expect($violations)->toBe([]);
});

it('lets no class of app/ receive or keep the wedding context, it resolves it when called', function (): void {
    $violations = [];

    foreach (RuntimeRules::files(__DIR__.'/../..', 'app') as $path) {
        $class = 'App\\'.str_replace('/', '\\', substr($path, strlen('app/'), -strlen('.php')));

        if ((class_exists($class) || trait_exists($class)) && ! array_key_exists($class, WEDDING_CONTEXT_HOLDER_EXCEPTIONS)) {
            $violations = [...$violations, ...weddingContextHolders(new ReflectionClass($class))];
        }
    }

    expect($violations)->toBe([]);
});

describe('the rule itself', function (): void {
    it('rejects a context received by the constructor or kept in a property', function (object $holder): void {
        expect(weddingContextHolders(new ReflectionObject($holder)))->not->toBe([]);
    })->with([
        'promoted constructor parameter' => fn (): object => new class(new WeddingContext)
        {
            public function __construct(private readonly WeddingContext $context) {}
        },
        'nullable constructor parameter' => fn (): object => new class(null)
        {
            public function __construct(?WeddingContext $context) {}
        },
        'typed property' => fn (): object => new class
        {
            private ?WeddingContext $context = null;
        },
    ]);

    it('allows the context resolved when called or injected into a method', function (): void {
        $resolves = new class
        {
            public function handle(WeddingContext $context): bool
            {
                return $context->has() || WeddingContext::current()->has();
            }
        };

        expect(weddingContextHolders(new ReflectionObject($resolves)))->toBe([]);
    });
});

describe('the source rule itself', function (): void {
    it('detects a resolved context kept in a property', function (string $code): void {
        expect(weddingContextCaptures("<?php\nclass A { private \$c; function __construct() { {$code} } }"))->not->toBe([]);
    })->with([
        'untyped property' => '$this->c = \\App\\Support\\Tenancy\\WeddingContext::current();',
        'app() helper' => '$this->c = app(\\App\\Support\\Tenancy\\WeddingContext::class);',
        'through a local variable' => '$x = \\App\\Support\\Tenancy\\WeddingContext::current(); $this->c = $x;',
        'array property' => '$this->c[] = \\App\\Support\\Tenancy\\WeddingContext::current();',
        'closure with use' => '$x = \\App\\Support\\Tenancy\\WeddingContext::current(); $this->c = function () use ($x) { return $x->id(); };',
        'arrow function' => '$x = \\App\\Support\\Tenancy\\WeddingContext::current(); $this->c = fn () => $x->id();',
    ]);

    it('allows a context resolved inside the call', function (string $code): void {
        expect(weddingContextCaptures("<?php\nclass A { private \$c; function f() { {$code} } }"))->toBe([]);
    })->with([
        'local use only' => '$x = \\App\\Support\\Tenancy\\WeddingContext::current(); return $x->id();',
        'closure resolving when called' => '$this->c = fn () => \\App\\Support\\Tenancy\\WeddingContext::current()->id();',
    ]);
});
