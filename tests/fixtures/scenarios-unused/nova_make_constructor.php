<?php declare(strict_types=1);

namespace Scenarios\Unused\Make;

use App\Models\Post;
use Laravel\Nova\Actions\Action;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Http\Requests\NovaRequest;
use Laravel\Nova\Resource;

final class WarningHeading extends Text
{
    public function __construct(string $label)
    {
        parent::__construct(self::markUp($label));
    }

    /** Only reachable from the constructor. */
    private static function markUp(string $label): string
    {
        return '<b>' . $label . '</b>';
    }
}

/** An action uses `Makeable` without extending `Element`. */
final class NotifyAuthor extends Action
{
    public function __construct(string $channel) {}
}

final class DraftBadge extends Text
{
    public function __construct(string $label)
    {
        parent::__construct($label);
    }

    public static function draft(): static
    {
        return static::make('Draft');
    }
}

final class TagField extends Text
{
    public function __construct(string $label)
    {
        parent::__construct($label);
    }
}

/** Its own `make()` decides what gets constructed, so the call says nothing about the constructor. */
final class PooledAction extends Action
{
    public function __construct() {}

    #[\Override]
    public static function make(mixed ...$arguments): static
    {
        throw new \BadMethodCallException();
    }
}

final class NeverCreatedField extends Text
{
    public function __construct(string $label)
    {
        parent::__construct($label);
    }
}

final class OrphanField extends Text
{
    public function __construct(string $label)
    {
        parent::__construct($label);
    }
}

/** @extends Resource<Post> */
final class ArticleResource extends Resource
{
    /** @return list<mixed> */
    public function fields(NovaRequest $request): array
    {
        $tagField = TagField::class;

        return [
            WarningHeading::make('text'),
            NotifyAuthor::make('email'),
            DraftBadge::draft(),
            $tagField::make('tags'),
            PooledAction::make(),
            NeverCreatedField::class,
        ];
    }
}
