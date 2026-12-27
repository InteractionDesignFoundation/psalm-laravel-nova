<?php declare(strict_types=1);

namespace Scenarios\Unused\Hooks;

use App\Models\Post;
use Illuminate\Support\Collection;
use Laravel\Nova\Actions\Action;
use Laravel\Nova\Actions\ActionResponse;
use Laravel\Nova\Fields\ActionFields;
use Laravel\Nova\Http\Requests\NovaRequest;
use Laravel\Nova\Metrics\Metric;

/** Only reachable from a hook, so it stays alive only if the hook is an entry point. */
final class ExportName
{
    public static function format(string $filename): string
    {
        return $filename;
    }
}

final class OrdersPerDay extends Metric
{
    public function calculate(NovaRequest $request): int
    {
        return self::buildResult();
    }

    private static function buildResult(): int
    {
        return 1;
    }

    public function neverCalled(): void {}
}

/** Nova calls `calculate()` on `$this`. */
final class ProtectedMetric extends Metric
{
    protected function calculate(NovaRequest $request): int
    {
        return 1;
    }
}

final class PrivateMetric extends Metric
{
    private function calculate(): int
    {
        return 1;
    }
}

/** Nova calls `dispatchRequestUsing()` on `$this`. */
final class ExportOrders extends Action
{
    public function __construct(private readonly string $filename) {}

    protected function dispatchRequestUsing(NovaRequest $request, ActionResponse $response, ActionFields $fields): ActionResponse
    {
        ExportName::format($this->filename);

        return $response;
    }
}

final class PrivateDispatch extends Action
{
    private function dispatchRequestUsing(): void {}
}

/** Not queued: `failed()` is a hook of every action. */
final class CancelOrders extends Action
{
    public function handle(): void {}

    public function failed(): void {}

    public function handleForUsers(): void {}

    public function failedForUsers(): void {}

    /** Nothing follows the prefix, so it is not a hook. */
    public function handleFor(): void {}

    public function failedFor(): void {}
}

/** Nova cannot call these from outside the class. */
final class ProtectedHooks extends Action
{
    protected function handle(): void {}

    protected function failed(): void {}
}

trait HandlesQuietly
{
    public function handle(): void {}
}

/** The class's own method wins over the adaptation of the trait's. */
final class OwnMethodAction extends Action
{
    use HandlesQuietly {
        handle as protected;
    }

    public function handle(): void {}
}

final class UnreferencedAction extends Action
{
    public function handle(): void {}
}

final class UnreferencedMetric extends Metric
{
    public function calculate(NovaRequest $request): int
    {
        return 1;
    }
}

final class NotNova
{
    public function calculate(): void {}

    public function failed(): void {}
}

new OrdersPerDay();
new ProtectedMetric();
new PrivateMetric();
new ExportOrders('orders');
new PrivateDispatch();
new CancelOrders();
new ProtectedHooks();
new OwnMethodAction();
new NotNova();
