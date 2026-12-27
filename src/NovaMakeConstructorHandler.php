<?php declare(strict_types=1);

namespace InteractionDesignFoundation\PsalmLaravelNova;

use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use Psalm\Internal\MethodIdentifier;
use Psalm\Plugin\EventHandler\AfterExpressionAnalysisInterface;
use Psalm\Plugin\EventHandler\Event\AfterExpressionAnalysisEvent;
use Psalm\Type\Atomic\TNamedObject;

/**
 * Records `Laravel\Nova\Makeable::make()`, which runs `new static(...$arguments)` inside vendor code,
 * as a call to the constructor of the class it creates.
 *
 * Not AfterMethodCallAnalysis: Psalm never dispatches it for a `make()` resolved through an `@method`
 * annotation, which is how `Element` and `Panel` descendants resolve it.
 * @internal
 */
final class NovaMakeConstructorHandler implements AfterExpressionAnalysisInterface
{
    private const MAKEABLE = 'laravel\nova\makeable';

    #[\Override]
    public static function afterExpressionAnalysis(AfterExpressionAnalysisEvent $event): ?bool
    {
        $expr = $event->getExpr();
        if (!$expr instanceof StaticCall
            || !$expr->name instanceof Identifier
            || $expr->name->toLowerString() !== 'make'
            || $event->getContext()->collect_initializations
        ) {
            return null;
        }

        $source = $event->getStatementsSource();
        // make() returns `static`, so the call's type names the created class also for `static::`,
        // `parent::` and `$class::` calls.
        $type = $source->getNodeTypeProvider()->getType($expr);
        if ($type === null) {
            return null;
        }

        $codebase = $event->getCodebase();
        foreach ($type->getAtomicTypes() as $atomic) {
            if (!$atomic instanceof TNamedObject || !$codebase->classlike_storage_provider->has($atomic->value)) {
                continue;
            }

            $make = $codebase->classlike_storage_provider->get($atomic->value)->declaring_method_ids['make'] ?? null;
            // A class with its own make() decides itself what it constructs.
            if ($make === null || mb_strtolower($make->fq_class_name) !== self::MAKEABLE) {
                continue;
            }

            // The same lookup `new Foo()` does: it records the use of the constructor.
            $codebase->methods->methodExists(
                $codebase,
                new MethodIdentifier($atomic->value, '__construct'),
                $event->getContext()->calling_method_id,
                null,
                $source,
                $source->getFilePath()
            );
        }

        return null;
    }
}
