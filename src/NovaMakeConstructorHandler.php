<?php declare(strict_types=1);

namespace InteractionDesignFoundation\PsalmLaravelNova;

use PhpParser\Node\Expr;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use Psalm\Internal\Analyzer\ClassLikeAnalyzer;
use Psalm\Internal\MethodIdentifier;
use Psalm\Plugin\EventHandler\AfterExpressionAnalysisInterface;
use Psalm\Plugin\EventHandler\Event\AfterExpressionAnalysisEvent;
use Psalm\StatementsSource;
use Psalm\Type\Atomic\TClassString;
use Psalm\Type\Atomic\TLiteralClassString;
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
        $codebase = $event->getCodebase();
        $context = $event->getContext();
        $isParent = $expr->class instanceof Name && $expr->class->toLowerString() === 'parent';

        foreach (self::receivers($expr->class, $source, $context->self) as $receiver) {
            if ($receiver === null || !$codebase->classlike_storage_provider->has($receiver)) {
                continue;
            }

            $make = $codebase->classlike_storage_provider->get($receiver)->declaring_method_ids['make'] ?? null;
            // `parent::make()` forwards the static class, so `new static` creates the calling one.
            $created = $isParent ? $context->self : $receiver;
            // A class with its own make() decides itself what it constructs.
            if ($created === null || $make === null || mb_strtolower($make->fq_class_name) !== self::MAKEABLE) {
                continue;
            }

            // The same lookup `new Foo()` does: it records the use of the constructor.
            $codebase->methods->methodExists(
                $codebase,
                new MethodIdentifier($created, '__construct'),
                $context->calling_method_id,
                null,
                $source,
                $source->getFilePath()
            );
        }

        return null;
    }

    /**
     * The classes the call names, whose make() runs. The call's result type would not do: any method
     * may return a makeable class without constructing it.
     * @return list<?string>
     */
    private static function receivers(Name | Expr $class, StatementsSource $source, ?string $self): array
    {
        if ($class instanceof Name) {
            return [match ($class->toLowerString()) {
                'self', 'static' => $self,
                'parent' => $source->getParentFQCLN(),
                default => ClassLikeAnalyzer::getFQCLNFromNameObject($class, $source->getAliases()),
            }];
        }

        $receivers = [];
        foreach ($source->getNodeTypeProvider()->getType($class)?->getAtomicTypes() ?? [] as $atomic) {
            $receivers[] = match (true) {
                $atomic instanceof TLiteralClassString, $atomic instanceof TNamedObject => $atomic->value,
                // Includes `class-string<T>`: the class bounding the template.
                $atomic instanceof TClassString => $atomic->as_type?->value,
                default => null,
            };
        }

        return $receivers;
    }
}
