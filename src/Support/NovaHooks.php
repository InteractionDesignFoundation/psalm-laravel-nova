<?php declare(strict_types=1);

namespace InteractionDesignFoundation\PsalmLaravelNova\Support;

use Psalm\Internal\Analyzer\ClassLikeAnalyzer;
use Psalm\Storage\ClassLikeStorage;
use Psalm\Storage\MethodStorage;

/**
 * The hooks Nova calls on actions and metrics that its base classes do not declare, so Psalm neither
 * sees a caller nor inherits a "used" status for them.
 * @internal
 */
final class NovaHooks
{
    private const ACTION = 'laravel\nova\actions\action';

    private const METRIC = 'laravel\nova\metrics\metric';

    /**
     * Base class => lowercase hook name => [params Nova passes, lowest visibility Nova can call].
     * A trailing `*` stands for a non-empty model suffix (`handleForUsers()`).
     * Protected is enough where the base class itself makes the call on `$this`.
     */
    private const HOOKS = [
        self::ACTION => [
            'handle' => [2, ClassLikeAnalyzer::VISIBILITY_PUBLIC],
            'handlefor*' => [2, ClassLikeAnalyzer::VISIBILITY_PUBLIC],
            'failed' => [3, ClassLikeAnalyzer::VISIBILITY_PUBLIC],
            'failedfor*' => [3, ClassLikeAnalyzer::VISIBILITY_PUBLIC],
            'dispatchrequestusing' => [3, ClassLikeAnalyzer::VISIBILITY_PROTECTED],
        ],
        self::METRIC => [
            'calculate' => [2, ClassLikeAnalyzer::VISIBILITY_PROTECTED],
        ],
    ];

    /** @psalm-mutation-free */
    public static function appliesTo(ClassLikeStorage $classStorage): bool
    {
        return isset($classStorage->parent_classes[self::ACTION])
            || isset($classStorage->parent_classes[self::METRIC]);
    }

    /**
     * How many params Nova passes to the method this class exposes as `$name`, or null when Nova does
     * not call it: not a hook of this class, or not visible enough.
     * @param lowercase-string $name
     * @param \Psalm\Storage\MethodStorage $method the declaring storage, which differs from `$name` for a trait alias
     * @psalm-mutation-free
     */
    public static function passedParams(ClassLikeStorage $classStorage, string $name, MethodStorage $method): ?int
    {
        $key = (string) preg_replace('/^(handlefor|failedfor).+/', '$1*', $name);

        foreach (self::HOOKS as $novaBase => $hooks) {
            if (!isset($hooks[$key], $classStorage->parent_classes[$novaBase])) {
                continue;
            }

            [$passedParams, $lowestVisibility] = $hooks[$key];

            // `use T { handle as protected; }` changes the visibility on the using class only. Psalm
            // 7.0 keeps that entry even when the class declares the method itself.
            $visibility = isset($classStorage->methods[$name])
                ? $method->visibility
                : $classStorage->trait_visibility_map[$name] ?? $method->visibility;

            // Psalm's visibility constants grow as access narrows.
            return $visibility <= $lowestVisibility ? $passedParams : null;
        }

        return null;
    }
}
