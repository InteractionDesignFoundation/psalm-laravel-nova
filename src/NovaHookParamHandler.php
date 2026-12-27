<?php declare(strict_types=1);

namespace InteractionDesignFoundation\PsalmLaravelNova;

use InteractionDesignFoundation\PsalmLaravelNova\Support\NovaHooks;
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
        if (!NovaHooks::appliesTo($classStorage)) {
            return null;
        }

        $methodId = $analyzer->getMethodId();
        $lowercaseMethodId = mb_strtolower((string) $methodId);
        // Not only the method's own name: a class can import a trait method as a hook (`use T { run as handle; }`).
        $ownName = mb_strtolower($methodId->method_name);
        foreach ([$ownName, ...array_keys($classStorage->trait_alias_map, $ownName, true)] as $name) {
            if (mb_strtolower((string) ($classStorage->declaring_method_ids[$name] ?? '')) !== $lowercaseMethodId) {
                continue;
            }

            $passedParams = NovaHooks::passedParams($classStorage, $name, $method);
            if ($passedParams === null) {
                continue;
            }

            foreach (array_keys(\array_slice($method->params, 0, $passedParams)) as $offset) {
                $codebase->file_reference_provider->addMethodParamUse($lowercaseMethodId, $offset, $lowercaseMethodId, $analyzer->getFilePath());
            }
        }

        return null;
    }
}
