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
    public function __construct(string $_channel) {}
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

/** A subclass `make()` that forwards to Nova's still constructs the subclass. */
final class ForwardingAction extends Action
{
    public function __construct() {}

    #[\Override]
    public static function make(mixed ...$arguments): static
    {
        return parent::make(...$arguments);
    }
}

final class TemplatedNotice extends Action
{
    public function __construct() {}
}

final class CachedNotice extends Action
{
    public function __construct() {}
}

/** Returns a Nova class from its own `make()`, which constructs nothing. */
final class NoticePool
{
    public static function make(CachedNotice $cached): CachedNotice
    {
        return $cached;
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
    public function fields(NovaRequest $_request): array
    {
        $tagField = TagField::class;

        return [
            WarningHeading::make('text'),
            NotifyAuthor::make('email'),
            DraftBadge::draft(),
            $tagField::make('tags'),
            PooledAction::make(),
            ForwardingAction::make(),
            self::build(TemplatedNotice::class),
            NeverCreatedField::class,
        ];
    }

    public function pooled(CachedNotice $notice): CachedNotice
    {
        return NoticePool::make($notice);
    }

    /**
     * @template T of TemplatedNotice
     * @param class-string<T> $class
     */
    private static function build(string $class): TemplatedNotice
    {
        return $class::make();
    }
}
