<?php declare(strict_types=1);

namespace Scenarios\Unused\HookParams;

use App\Models\Post;
use Illuminate\Support\Collection;
use Laravel\Nova\Actions\Action;
use Laravel\Nova\Actions\ActionResponse;
use Laravel\Nova\Fields\ActionFields;
use Laravel\Nova\Http\Requests\NovaRequest;
use Laravel\Nova\Metrics\Metric;
use Laravel\Nova\Resource;

/**
 * Keeps the classes below referenced.
 *
 * @extends Resource<Post>
 */
final class HookParamsResource extends Resource
{
    /** @return list<Action> */
    #[\Override]
    public function actions(NovaRequest $request): array
    {
        return [
            new FinalAction(),
            new OpenActionChild(),
            new TraitAction(),
            new AliasedTraitAction(),
            new NestedAliasAction(),
            new PromotedTraitAction(),
            new DemotedTraitAction(),
            new ExtraParamAction(),
            new AllHooksAction(),
        ];
    }

    /** @return list<Metric> */
    public function cards(): array
    {
        (new NotAnAction())->handle('unused');

        return [new FinalMetric(), new OpenMetricChild()];
    }
}

final class FinalAction extends Action
{
    /** @param Collection<int, Post> $models */
    public function handle(ActionFields $fields, Collection $models): void
    {
        $this->helper('unused');
        array_map(static function (int $closureParam): void {}, [1]);
    }

    public function helper(string $helperParam): void {}
}

class OpenAction extends Action
{
    /** @param Collection<int, Post> $models */
    public function handle(ActionFields $fields, Collection $models): void {}
}

final class OpenActionChild extends OpenAction {}

trait HandlesNothing
{
    /** @param Collection<int, Post> $models */
    public function handle(ActionFields $fields, Collection $models): void {}
}

final class TraitAction extends Action
{
    use HandlesNothing;
}

trait RunsNothing
{
    public function run(ActionFields $fields): void {}
}

final class AliasedTraitAction extends Action
{
    use RunsNothing {
        run as handle;
    }
}

trait RunsNested
{
    public function run(ActionFields $nestedFields): void {}
}

trait AliasesNested
{
    use RunsNested {
        run as handle;
    }
}

/** The alias belongs to the outer trait, not to the action. */
final class NestedAliasAction extends Action
{
    use AliasesNested;
}

trait HandlesProtected
{
    protected function handle(ActionFields $promotedFields): void {}
}

final class PromotedTraitAction extends Action
{
    use HandlesProtected {
        handle as public;
    }
}

trait HandlesPublic
{
    public function handle(ActionFields $demotedFields): void {}
}

/** Nova cannot call a protected hook. */
final class DemotedTraitAction extends Action
{
    use HandlesPublic {
        handle as protected;
    }
}

/** Each hook declares every param Nova passes to it and reads none. */
final class AllHooksAction extends Action
{
    /** @param Collection<int, Post> $models */
    public function handleForUsers(ActionFields $fields, Collection $models): void {}

    /** @param Collection<int, Post> $models */
    public function failed(ActionFields $fields, Collection $models, \Throwable $exception): void {}

    /** @param Collection<int, Post> $models */
    public function failedForUsers(ActionFields $fields, Collection $models, \Throwable $exception): void {}

    protected function dispatchRequestUsing(NovaRequest $request, ActionResponse $response, ActionFields $fields): void {}
}

/** Nothing justifies a param beyond the ones Nova passes. */
final class ExtraParamAction extends Action
{
    /** @param Collection<int, Post> $models */
    public function handle(ActionFields $fields, Collection $models, string $thirdParam = ''): void {}

    /** @param Collection<int, Post> $models */
    public function failed(ActionFields $fields, Collection $models, \Throwable $exception, string $fourthParam = ''): void {}
}

final class NotAnAction
{
    public function handle(string $plainClassParam): void {}
}

final class FinalMetric extends Metric
{
    public function calculate(NovaRequest $request, Post $model): int
    {
        return 1;
    }
}

class OpenMetric extends Metric
{
    public function calculate(NovaRequest $request): int
    {
        return 1;
    }
}

final class OpenMetricChild extends OpenMetric {}
