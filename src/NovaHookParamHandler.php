<?php declare(strict_types=1);

namespace InteractionDesignFoundation\PsalmLaravelNova;

use Psalm\Internal\Analyzer\ClassLikeAnalyzer;
use Psalm\Internal\Analyzer\MethodAnalyzer;
use Psalm\Plugin\EventHandler\AfterFunctionLikeAnalysisInterface;
use Psalm\Plugin\EventHandler\Event\AfterFunctionLikeAnalysisEvent;
use Psalm\Storage\MethodStorage;

/**
 * Counts the params Nova passes to a hook by position as used: the hook has to declare them even when
 * it ignores them.
 *
 * Recorded after each method's analysis, not in AfterCodebasePopulated: Psalm loads its cache after that
 * event and drops the param uses of every method it is about to analyse.
 *
 * Not `suppressed_issues[] = 'UnusedParam'`: that covers every param of the method, and the closures in it.
 * @internal
 */
final class NovaHookParamHandler implements AfterFunctionLikeAnalysisInterface
{
    /** Lowercase hook name => the Nova base class (lowercase) whose descendants Nova calls it on. */
    private const NOVA_BASE_BY_HOOK = [
        'handle' => 'laravel\nova\actions\action',
        'calculate' => 'laravel\nova\metrics\metric',
    ];

    /** `handle($fields, $models)` and `calculate($request, $model)`. */
    private const PASSED_PARAMS = 2;

    #[\Override]
    public static function afterStatementAnalysis(AfterFunctionLikeAnalysisEvent $event): ?bool
    {
        $analyzer = $event->getStatementsSource();
        $method = $event->getFunctionlikeStorage();
        $self = $event->getContext()->self;
        if (!$analyzer instanceof MethodAnalyzer || !$method instanceof MethodStorage || $self === null) {
            return null;
        }

        $codebase = $event->getCodebase();
        // For a trait method, $self is the class using the trait, while the method id stays the trait's.
        $classStorage = $codebase->classlike_storage_provider->get($self);
        foreach (self::NOVA_BASE_BY_HOOK as $hook => $novaBase) {
            if (!isset($classStorage->parent_classes[$novaBase])) {
                continue;
            }

            // Not the method's own name: a class can import a trait method as a hook (`use T { run as handle; }`).
            $methodId = mb_strtolower((string) $analyzer->getMethodId());
            if (mb_strtolower((string) ($classStorage->declaring_method_ids[$hook] ?? '')) !== $methodId) {
                continue;
            }

            // `use T { handle as protected; }` changes the visibility on the using class only.
            $visibility = isset($classStorage->methods[$hook])
                ? $method->visibility
                : $classStorage->trait_visibility_map[$hook] ?? $method->visibility;
            if ($visibility !== ClassLikeAnalyzer::VISIBILITY_PUBLIC) {
                continue;
            }

            foreach (array_keys(\array_slice($method->params, 0, self::PASSED_PARAMS)) as $offset) {
                $codebase->file_reference_provider->addMethodParamUse($methodId, $offset, $methodId, $analyzer->getFilePath());
            }
        }

        return null;
    }
}
