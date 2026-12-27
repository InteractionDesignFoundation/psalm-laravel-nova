<?php declare(strict_types=1);

namespace InteractionDesignFoundation\PsalmLaravelNova\Tests;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Runs Psalm over tests/fixtures with this plugin enabled and asserts on the issues it reports.
 *
 * The fixture project stands in for a Nova application: `scenarios/` is the analysed code and
 * `fake-nova/` holds minimal Laravel/Nova declarations that reproduce the vendor docblocks the
 * plugin's stubs override. Both scenario files are analysed in a single Psalm run.
 *
 * `scenarios-unused/` needs `findUnusedCode="true"`, which is whole-project, so it gets its own
 * config and its own run.
 *
 * @see tests/fixtures/psalm.xml for why the fakes are reached through the composer classmap.
 */
#[CoversNothing]
final class AcceptanceTest extends TestCase
{
    /** @var array<string, list<array{file_name: string, line_from: int, selected_text: string, type: string, message: string}>> */
    private static array $issuesByConfig = [];

    #[Test]
    public function idiomatic_nova_callbacks_are_accepted(): void
    {
        $issues = $this->issuesIn('scenarios/clean.php');

        self::assertSame([], $issues, "Expected no Psalm issues in clean.php, got:\n".self::describe($issues));
    }

    #[Test]
    public function genuinely_wrong_callbacks_are_still_reported(): void
    {
        $issues = $this->issuesIn('scenarios/still_errors.php');

        self::assertSame(
            [
                // Wrong request class.
                ['text' => 'static fn(\stdClass $request, Post $post): bool => true', 'type' => 'InvalidArgument'],
                // Wrong return type.
                ['text' => "static fn(NovaRequest \$request, Post \$post): string => 'nope'", 'type' => 'InvalidArgument'],
                // Wrong resource param type on a setter with no upstream @phpstan-param (stricter
                // than pre-plugin Nova, which left this bare `mixed`).
                ['text' => 'static fn(NovaRequest $request, int $post): bool => true', 'type' => 'InvalidArgument'],
                // Wrong param type on the authorisation callback.
                ['text' => 'static fn(int $request): bool => true', 'type' => 'InvalidArgument'],
                // Wrong builder type on the filter callback.
                [
                    'text' => 'static function (NovaRequest $request, \stdClass $wrongBuilder, mixed $value, string $attribute): void {}',
                    'type' => 'InvalidArgument',
                ],
                // Stack line is not a valid class-string<Field>|callable|Field.
                ['text' => '[42]', 'type' => 'InvalidArgument'],
                // make() resolve callback: Nova always passes a string attribute.
                ['text' => "static fn(mixed \$value, Post \$resource, int \$attribute): string => 'nope'", 'type' => 'InvalidScalarArgument'],
                // make() resolve callback: the resource param must satisfy the Model|Fluent|array|object bound.
                ['text' => "static fn(mixed \$value, int \$resource, string \$attribute): string => 'nope'", 'type' => 'InvalidArgument'],
                // make() resolve callback: a fourth required param can never be satisfied (Psalm reports
                // a callable demanding more params than the signature passes as InvalidScalarArgument).
                ['text' => "static fn(mixed \$value, Post \$resource, string \$attribute, mixed \$extra): string => 'nope'", 'type' => 'InvalidScalarArgument'],
                // resolveUsing(): same attribute check as make().
                ['text' => "static fn(mixed \$value, Post \$resource, int \$attribute): string => 'nope'", 'type' => 'InvalidScalarArgument'],
                // displayUsing(): same arity check as make().
                ['text' => "static fn(mixed \$value, Post \$resource, string \$attribute, mixed \$extra): string => 'nope'", 'type' => 'InvalidScalarArgument'],
                // File callbacks: a nullable download response is a real TypeError, the storage callback's
                // request must be an Illuminate Request, and the resource must satisfy the bound.
                ['text' => 'static fn(NovaRequest $request, Post $post, ?string $disk, ?string $value): ?StreamedResponse => null', 'type' => 'InvalidArgument'],
                ['text' => "static fn(\stdClass \$request, Post \$post, string \$attribute, string \$requestAttribute, ?string \$disk, ?string \$path): string => 'nope'", 'type' => 'InvalidArgument'],
                ['text' => 'static fn(mixed $value, ?string $disk, int $resource): ?string => null', 'type' => 'InvalidArgument'],
                // Stack line via $lines is not a valid class-string<Field>|callable|Field either.
                ['text' => '[new \stdClass()]', 'type' => 'InvalidArgument'],
                // Tool::canSee() narrowed to NovaRequest would be unsound: Tool can receive a plain Request.
                ['text' => 'static fn(NovaRequest $request): bool => true', 'type' => 'ArgumentTypeCoercion'],
                // Action/Filter/Lens::canSee() is narrowed to NovaRequest, not widened to anything.
                ['text' => 'static fn(int $request): bool => true', 'type' => 'InvalidArgument'],
                ['text' => 'static fn(\stdClass $request): bool => true', 'type' => 'InvalidArgument'],
                ['text' => 'static fn(string $request): bool => true', 'type' => 'InvalidArgument'],
                // Action::using()/handleUsing() infer the models from the callback, but Nova passes an
                // int-keyed collection of models: a string key is wrong...
                ['text' => 'static fn(ActionFields $fields, Collection $posts): int => 1', 'type' => 'InvalidArgument'],
                // ...as is a non-ActionFields first param...
                ['text' => 'static fn(int $fields, Collection $posts): int => 1', 'type' => 'InvalidArgument'],
                // ...a model where the collection goes...
                ['text' => 'static fn(ActionFields $fields, Post $post): int => 1', 'type' => 'InvalidArgument'],
                // ...and a third required param (a callable demanding more params than the signature
                // passes is reported as InvalidScalarArgument).
                ['text' => 'static fn(ActionFields $fields, Collection $posts, int $extra): int => 1', 'type' => 'InvalidScalarArgument'],
                // ActionEvent's factories take a collection, whatever it holds.
                ['text' => 'new \stdClass()', 'type' => 'InvalidArgument'],
                // dependsOn*() callbacks: the third param is a FormData keyed by string, `static` is the
                // concrete field, and arity and request type are still checked.
                ['text' => 'static function (Text $field, NovaRequest $request, \stdClass $formData): void {}', 'type' => 'InvalidArgument'],
                ['text' => 'static function (Text $field, NovaRequest $request, FormData $formData): void {}', 'type' => 'InvalidArgument'],
                ['text' => 'static function (Email $field, NovaRequest $request, FormData $formData): void {}', 'type' => 'ArgumentTypeCoercion'],
                ['text' => 'static function (Text $field, NovaRequest $request, FormData $formData, int $extra): void {}', 'type' => 'InvalidScalarArgument'],
                ['text' => 'static function (Text $field, \stdClass $request, FormData $formData): void {}', 'type' => 'InvalidArgument'],
                // Marking a resource an entry point silences ClassMustBeFinal, so the plugin only
                // does it when unused-code analysis is on — which this config's is not.
                ['text' => 'NonFinalResource', 'type' => 'ClassMustBeFinal'],
                // A real ancestor declares `$policy`, so the override attribute is required there.
                ['text' => '$policy', 'type' => 'MissingOverrideAttribute'],
            ],
            array_map(
                static fn(array $issue): array => ['text' => $issue['selected_text'], 'type' => $issue['type']],
                $issues,
            ),
            "Unexpected Psalm issues in still_errors.php:\n".self::describe($issues),
        );
    }

    /**
     * A Nova hook is an entry point, not a silenced report: everything reachable only from one stays
     * alive, and everything else is still reported.
     *
     * The absences matter as much as the issues asserted: `WidgetResource`'s unread property and
     * uncalled public method are the price of marking a resource an entry point class-wide,
     * `BaseAuthoredResource::relatableEditors()` is kept alive by per-method marking alone, and the
     * hooks `FindsTags` / `ArchivesPosts` contribute are marked on the trait's own storage.
     */
    #[Test]
    public function nova_entry_points_keep_their_callees_alive(): void
    {
        $issues = $this->issuesIn('scenarios-unused/nova_entry_points.php', 'tests/fixtures/psalm-unused.xml');

        self::assertSame(
            [
                // An abstract resource gets no class-level marking, so its own members stay checked.
                ['text' => 'unmarkedHook', 'type' => 'PossiblyUnusedMethod'],
                ['text' => 'neverCalled', 'type' => 'UnusedMethod'],
                // A non-public handle() is unreachable for Nova, so marking skips it.
                ['text' => 'handle', 'type' => 'UnusedMethod'],
                ['text' => 'OrphanHelper', 'type' => 'UnusedClass'],
            ],
            array_map(
                static fn(array $issue): array => ['text' => $issue['selected_text'], 'type' => $issue['type']],
                $issues,
            ),
            "Unexpected Psalm issues in nova_entry_points.php:\n".self::describe($issues),
        );
    }

    #[Test]
    public function nova_make_counts_as_a_constructor_call(): void
    {
        $issues = $this->issuesIn('scenarios-unused/nova_make_constructor.php', 'tests/fixtures/psalm-unused.xml');

        self::assertSame(
            [
                // PooledAction has its own make(), the other two are referenced but never created.
                'PossiblyUnusedMethod PooledAction::__construct',
                'PossiblyUnusedMethod CachedNotice::__construct',
                'PossiblyUnusedMethod NeverCreatedField::__construct',
                'UnusedClass OrphanField',
            ],
            // The fixture's own names, so that editing the fixture does not move the assertion.
            array_map(
                static fn(array $issue): string => $issue['type'].' '.preg_replace('/^.*\\\\Make\\\\([\w:]+).*$/', '$1', $issue['message']),
                $issues,
            ),
            "Unexpected Psalm issues in nova_make_constructor.php:\n".self::describe($issues),
        );
    }

    /** Nova's base classes declare none of these hooks, so each is kept alive by the plugin alone. */
    #[Test]
    public function nova_hooks_are_not_reported_as_unused(): void
    {
        $issues = $this->issuesIn('scenarios-unused/nova_hooks.php', 'tests/fixtures/psalm-unused.xml');
        // By symbol name, so that editing the fixture does not move the assertion.
        $reported = array_map(
            static fn(array $issue): string => $issue['type'].' '.preg_replace('/^.*\\\\Hooks\\\\([\w:]+).*$/', '$1', $issue['message']),
            $issues,
        );
        sort($reported);

        self::assertSame(
            [
                'PossiblyUnusedMethod CancelOrders::failedFor',
                'PossiblyUnusedMethod CancelOrders::handleFor',
                'PossiblyUnusedMethod NotNova::calculate',
                'PossiblyUnusedMethod NotNova::failed',
                'PossiblyUnusedMethod OrdersPerDay::neverCalled',
                'PossiblyUnusedMethod ProtectedHooks::failed',
                'PossiblyUnusedMethod ProtectedHooks::handle',
                'UnusedClass UnreferencedAction',
                'UnusedClass UnreferencedMetric',
                'UnusedMethod PrivateDispatch::dispatchRequestUsing',
                'UnusedMethod PrivateMetric::calculate',
            ],
            $reported,
            "Unexpected Psalm issues in nova_hooks.php:\n".self::describe($issues),
        );
    }

    /** Nova passes these params by position, so a hook has to declare them even when it ignores them. */
    #[Test]
    public function params_nova_passes_to_hooks_are_not_reported_as_unused(): void
    {
        $issues = $this->issuesIn('scenarios-unused/nova_hook_params.php', 'tests/fixtures/psalm-unused.xml');

        self::assertSame(
            [
                ['text' => '$closureParam', 'type' => 'UnusedClosureParam'],
                ['text' => '$helperParam', 'type' => 'UnusedParam'],
                // Nova cannot call the hook a trait adaptation demoted.
                ['text' => 'handle', 'type' => 'PossiblyUnusedMethod'],
                ['text' => '$demotedFields', 'type' => 'PossiblyUnusedParam'],
                ['text' => '$thirdParam', 'type' => 'UnusedParam'],
                ['text' => '$fourthParam', 'type' => 'UnusedParam'],
                ['text' => '$plainClassParam', 'type' => 'UnusedParam'],
            ],
            array_map(
                static fn(array $issue): array => ['text' => $issue['selected_text'], 'type' => $issue['type']],
                $issues,
            ),
            "Unexpected Psalm issues in nova_hook_params.php:\n".self::describe($issues),
        );
    }

    /** @return list<array{file_name: string, line_from: int, selected_text: string, type: string, message: string}> */
    private function issuesIn(string $fixtureRelativePath, string $configPath = 'tests/fixtures/psalm.xml'): array
    {
        return array_values(array_filter(
            self::psalmIssues($configPath),
            static fn(array $issue): bool => $issue['file_name'] === $fixtureRelativePath,
        ));
    }

    /** @return list<array{file_name: string, line_from: int, selected_text: string, type: string, message: string}> */
    private static function psalmIssues(string $configPath): array
    {
        if (isset(self::$issuesByConfig[$configPath])) {
            return self::$issuesByConfig[$configPath];
        }

        $projectRoot = \dirname(__DIR__);

        // stderr goes to a temp file, not a second pipe: draining stdout and stderr from two live
        // pipes sequentially can deadlock if Psalm fills the undrained one while blocked writing to
        // the other. A file has no such buffer limit.
        $stderrFile = tempnam(sys_get_temp_dir(), 'psalm-plugin-nova-stderr-');
        self::assertIsString($stderrFile, 'Could not create a temp file for stderr.');

        try {
            $process = proc_open(
                [
                    \PHP_BINARY,
                    $projectRoot.'/vendor/bin/psalm',
                    '--no-cache',
                    '--no-progress',
                    '--output-format=json',
                    '-c',
                    $configPath,
                ],
                [1 => ['pipe', 'w'], 2 => ['file', $stderrFile, 'w']],
                $pipes,
                $projectRoot,
            );
            self::assertIsResource($process, 'Could not start Psalm.');

            $stdout = (string) stream_get_contents($pipes[1]);
            fclose($pipes[1]);
            $exitCode = proc_close($process);
            $stderr = (string) file_get_contents($stderrFile);
        } finally {
            unlink($stderrFile);
        }

        // 0 = no issues, 2 = issues were found (expected — still_errors.php is meant to raise some;
        // see IssueBuffer::finish()). Anything else is Psalm itself failing to run, not an issue.
        self::assertContains(
            $exitCode,
            [0, 2],
            "Psalm exited with code {$exitCode}.\nstdout: {$stdout}\nstderr: {$stderr}",
        );

        /** @var list<array{file_name: string, line_from: int, selected_text: string, type: string, message: string}>|null $issues */
        $issues = json_decode($stdout, associative: true);
        self::assertIsArray($issues, "Psalm did not return JSON.\nstdout: {$stdout}\nstderr: {$stderr}");

        return self::$issuesByConfig[$configPath] = $issues;
    }

    /** @param list<array{file_name: string, line_from: int, selected_text: string, type: string, message: string}> $issues */
    private static function describe(array $issues): string
    {
        return implode("\n", array_map(
            static fn(array $issue): string => "  {$issue['file_name']}:{$issue['line_from']} {$issue['type']}: {$issue['message']}",
            $issues,
        ));
    }
}
