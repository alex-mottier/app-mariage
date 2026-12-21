<?php

declare(strict_types=1);

use App\Support\Tenancy\WeddingContext;
use Tests\Support\RuntimeRules;

/*
 * Tâche 70 : aucune classe de `app/` ne reçoit `WeddingContext` par son constructeur ni ne le garde en propriété. Le
 * contexte est `scoped` (recréé à chaque requête et job) ; un objet gardé d'une requête à l'autre (contrôleur gardé sur
 * sa route, middleware, provider) lirait sinon le contexte d'une requête passée. On le résout à l'appel :
 * `WeddingContext::current()`, ou une injection de méthode (`handle(WeddingContext $context)` d'une commande).
 *
 * Aucune exception aujourd'hui. En ajouter une exige une raison écrite ici (classe jamais gardée au-delà d'un appel).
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
