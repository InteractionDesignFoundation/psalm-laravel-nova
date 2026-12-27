# Psalm plugin for Laravel Nova

[![Latest Version on Packagist](https://img.shields.io/packagist/v/interaction-design-foundation/psalm-laravel-nova.svg)](https://packagist.org/packages/interaction-design-foundation/psalm-laravel-nova)
[![Total Downloads](https://img.shields.io/packagist/dt/interaction-design-foundation/psalm-laravel-nova.svg)](https://packagist.org/packages/interaction-design-foundation/psalm-laravel-nova)
[![License](https://img.shields.io/packagist/l/interaction-design-foundation/psalm-laravel-nova.svg)](LICENSE)

A [Psalm](https://psalm.dev) plugin that resolves [Laravel Nova](https://nova.laravel.com)'s magic: the reflective dispatch and `@method` annotations that static analysis cannot follow on its own. Works with Laravel apps and Nova packages.

> This plugin covers Nova only. Install it **in addition to** [`psalm/plugin-laravel`](https://github.com/psalm/psalm-plugin-laravel), which covers the Laravel framework itself. It is not a replacement.

Nova dispatches resources, actions, filters, lenses, cards, tools, dashboards and metrics through reflection and naming conventions that live entirely inside `laravel/nova`. Psalm cannot see those call sites, and several Nova base classes carry `@method` annotations whose signatures do not describe what their subclasses actually accept. The result is a stream of false positives on an otherwise clean Nova codebase.

This plugin removes them. Its guiding principle is **silence over false positives**: when a type cannot be resolved with confidence, the plugin declines and lets Psalm fall back to its own inference rather than guessing.

## Installation

```bash
composer require --dev interaction-design-foundation/psalm-laravel-nova
```

Then enable it:

```bash
vendor/bin/psalm-plugin enable interaction-design-foundation/psalm-laravel-nova
```

Keep [`psalm/plugin-laravel`](https://github.com/psalm/psalm-plugin-laravel) installed and enabled alongside it: this plugin handles Nova-specific conventions and relies on the Laravel plugin for everything else (Eloquent models, facades, container bindings).

## What it does

### `make()` calls are checked against the right constructor

`Laravel\Nova\Element` declares `@method static static make(string|null $component = null)` and `Laravel\Nova\Panel` declares its own differently-shaped `@method make(...)`. Psalm stores `@method` annotations as pseudo methods and, during static-call resolution, gives an ancestor's pseudo method priority over the class's own real (variadic) `make()`. Because almost no concrete Nova field or panel declares its own `@method make(...)` override, every `Text::make('Label', 'column')` resolves against `Element`'s single-optional-parameter signature and reports `TooManyArguments`.

`NovaMakeSignatureHandler` gives each class a `make()` signature derived from its own constructor.

### Resource query methods are narrowed to the resource's model

Nova's `Resource::indexQuery()`, `relatableQuery()` and friends receive a `Builder` that Psalm sees as `Builder<Model>`. `NovaResourceQueryMethodHandler` narrows it to the resource's concrete model, resolved in two steps:

1. the `@extends \Laravel\Nova\Resource<ConcreteModel>` template binding, including when inherited transitively through intermediate base classes;
2. the `public static $model = SomeModel::class` convention property, read from the AST when no template binding resolves.

The property value is validated (it must exist and be a genuine `Model` subclass) before narrowing, so a typo never produces a confidently wrong type.

### `$this->when(...)` no longer poisons `fields()`

`Illuminate\Http\Resources\ConditionallyLoadsAttributes::when()` returns `mixed`, which degrades the inferred element type of every array literal built with it, including Nova's `fields()` and `actions()`. `NovaWhenReturnTypeHandler` introspects the argument and returns the closure's return type (or the value's type) unioned with `MissingValue`. A literal `true`/`false` condition drops the dead branch. When the type cannot be resolved, the provider declines rather than leaking a raw `Closure` into the union.

### Reflectively dispatched code is not reported as unused

Under `findUnusedCode="true"`, the classes and members Nova reaches by reflection have no visible call site. `NovaConventionsHandler` marks the ones that stubs cannot express as entry points, the same signal an `@api` docblock carries, so Psalm treats them as reachable *and* keeps alive whatever they call:

- a resource's open-ended `relatable{FieldName}()` query methods;
- the hooks Nova calls on an action although its base class does not declare them: `handle()`, `handleFor{Models}()` (such as `handleForUsers()`), `failed()`, `failedFor{Models}()` and `dispatchRequestUsing()`;
- a metric's `calculate()`, which `Metric` does not declare either;
- the Gate methods (`viewAny`, `view`, `create`, …) of the policy a resource names in `public static $policy`, which Nova reaches via `authorizedTo()` → `Gate::callPolicyMethod()`;
- the resource class itself, since `Nova::resourcesIn(app_path('Nova'))` discovers resources by scanning a directory and never names them.

A call to `make()` from Nova's `Makeable` trait also counts as a constructor call, so `NovaMakeConstructorHandler` records it and a class created only that way keeps its constructor used.

Marking rather than suppressing matters since `psalm/psalm-plugin-api` 0.2.0, where suppressing an unused-code issue silences the report for that one symbol only: a private helper called from nothing but a hook would still be reported `UnusedMethod`. A hook shared through a trait is marked on the trait, which is where Psalm reads the flag from. Hook methods that override a base declaration (`fields()`, `apply()`, …) already inherit the parent's "used" status and need nothing here.

A hook has to be visible enough for Nova to call it. `dispatchRequestUsing()` and `calculate()` may be `protected`, because Nova's base class calls them on `$this`. The other hooks must be `public`. A hook that is less visible than that is still reported.

`NovaHookParamHandler` covers the params Nova passes to the same hooks by position. An ignored param is not reported as `UnusedParam` or `PossiblyUnusedParam` when it is among the first two of `handle($fields, $models)`, `handleFor{Models}($fields, $models)` and `calculate($request, $model)`, or among the first three of `failed($fields, $models, $exception)`, `failedFor{Models}($fields, $models, $exception)` and `dispatchRequestUsing($request, $response, $fields)`. Any other param is still checked.

Marking the resource class is the one broad step, so it applies only when `findUnusedCode` is on. It also stops Psalm checking that resource's public surface (an unread public property or an uncalled public method goes unreported) and silences `ClassMustBeFinal` for it. The remaining suppressions are on `$policy`, which the stub declares but the real Nova `Resource` does not: `NonInvariantPropertyType`, only for declarations compatible with the stub's `string` (`public static int $policy` still raises), and `MissingOverrideAttribute`, only when no real ancestor declares `$policy` (PHP rejects `#[\Override]` on a property with no parent declaration).

### Nova stubs

The plugin ships stubs for `Action`, `ActionEvent`, `ActionResponse`, `Field`, `FieldElement`, `File`, `HasDownload`, `HasPreview`, `HasThumbnail`, `Element`, `PartitionResult`, `Panel`, `Resource`, `ResolvedFields`, `Filterable`, `Stack` and `SupportsDependentFields` that fix vendor signatures Psalm cannot resolve. `Resource` is templated, so a resource can declare its model with `@extends`:

```php
/** @extends \Laravel\Nova\Resource<\App\Models\User> */
final class User extends Resource
{
    public static $model = \App\Models\User::class;
}
```

The stubs are registered by the plugin itself; no `<stubs>` entry is needed in `psalm.xml`.

`FieldElement`'s visibility callbacks (`showOnIndex()`, `showOnDetail()`, `hideFromIndex()`, …) are narrowed through a bounded template rather than a fixed union, so a closure typed against the resource's own model (`fn(NovaRequest $request, Post $post): bool`) is accepted instead of being rejected as too narrow. This is a deliberate trade-off, and it is wider than just wrong-model confusion: any type consistent with the bound (`Model|Fluent|array<array-key, mixed>|object`) is accepted for the resource parameter, so a closure typed against the *wrong* model (`fn(NovaRequest $request, Comment $comment)` on a field that only ever appears on `Post`) still type-checks, and so does one typed `stdClass`, `DateTimeImmutable`, or an unrelated array shape. Wrong request classes, wrong return types and wrong arity are still reported. This also makes the plugin *stricter* than Nova's own docblocks for the setters Nova types with a bare `mixed` second parameter (Nova only narrows some of them itself, via `@phpstan-param`): the bound now catches a resource parameter typed as something unrelated (e.g. `int`) that Nova's own bare `mixed` wouldn't have flagged.

The field resolve/display callbacks are narrowed the same way. Nova documents the resolve callback (3rd argument of `Field::make()`, `DateTime::make()`, `Email::make()`, `ID::make()`, …, and `resolveUsing()`) as `callable(mixed, mixed, ?string)`, and `displayUsing()` as `callable(mixed, mixed, string)`, yet it always invokes them as `($value, $resource, $attribute)` with a non-null string attribute (`$attribute ?? $this->attribute`) and the field's model, pivot or repeater row as resource. A closure typed `fn(mixed $value, Post $resource, string $attribute)` is therefore sound, but was rejected on both counts. The plugin retypes these as `callable(mixed, TResource, string)` with the same bounded `TResource` template and the same trade-off as above (`resolveUsing()`/`displayUsing()` through a `Field` stub, `make()` through `NovaMakeSignatureHandler`, which swaps the constructor's `callable(mixed, mixed, ?string)` param on the synthesized `make()` signature of every field class that declares one). A non-string `$attribute`, a resource param outside the bound, or a callback requiring a 4th argument are still reported. The constructor itself (`new Text(...)`) keeps Nova's wide signature, and `BelongsTo`-style fields whose constructor has no resolve callback are unaffected.

The file field's callbacks are narrowed the same way (`File`, so `Image`, `Audio` and `Avatar`; `VaporFile` and its subclasses only for the three trait-backed callbacks). Their resource parameter is retyped with the same bounded `TResource` template, so a closure typed against the resource's own model is accepted: `store()` and `storeAs()` (`callable(Request, TResource, string, string, ?string, ?string)`, Nova hints `Model|Fluent`), `download()` (`callable(NovaRequest, TResource, ?string, ?string)`, Nova hints `Model|Fluent|stdClass`), and `preview()` and `thumbnail()` (3rd param, Nova hints bare `mixed`). The other params and the return types stay as Nova declares them: `download()` must still return one of `Response`, `RedirectResponse`, `BinaryFileResponse` or `StreamedResponse` (a nullable return is reported, since `toDownloadResponse()` has a non-nullable native return type), the storage callbacks' request must be an `Illuminate\Http\Request`, and a non-object resource param is reported. Same trade-off as above for the resource type. `download()` lives only in the `HasDownload` trait, which is why it is stubbed as a trait; `File` redeclares `preview()` and `thumbnail()` itself because it overrides the `HasPreview`/`HasThumbnail` ones that `VaporFile` uses, so those are stubbed in both places.

`canSee()` is narrowed to `NovaRequest` for every `Field`-, `Action`-, `Filter`- and `Lens`-derived class, but not through a stub: it's declared only on the `AuthorizedToSee` trait, which these classes merely inherit, and a stub cannot override a method the stubbed class only inherits from a used trait. The plugin rewrites it programmatically post-populate instead. Scope is deliberate: in Nova 5.11 every path that calls `authorizedToSee()` on a field, action, filter or lens hands it a `NovaRequest` (`ResolvesActions`/`ResolvesFilters`/`ResolvesLenses` and `ActionRequest`/`LensRequest` are all typed or built on `NovaRequest`, and the menu items built by `MenuItem::lens()`/`MenuSection::lens()` are only ever evaluated with `app(NovaRequest::class)`). `Tool`, `Dashboard` and `Menu\*` share the same trait but are resolved with a plain `Illuminate\Http\Request` by `BootTools`, so their `canSee()` stays wide. The narrowing describes what Nova itself passes: `authorizedToSee(Request $request)` is still a public method typed `Request`, so your own code (for instance a `Nova::mainMenu()` callback) can call it on an action, filter or lens with a plain request, and that call is not checked against the closure's parameter type. A class that overrides `canSee()` itself is never touched.

The action, action-event and dependent-field stubs fix the same kind of vendor mismatch: Nova hints a bare `Collection` or `FormData`, which Psalm reads as `<array-key, mixed>` and, both being invariant, will not match a typed one.

- `Action::using()` and `handleUsing()` infer the models' type from the callback, so `fn(ActionFields $fields, Collection $posts)` with `@param Collection<int, Post> $posts` is accepted. Nova hands the callback an `ActionModelCollection` filled from a database cursor, so the key is `int` (not necessarily a list: models the user may not run the action on are filtered out). A callback typed with a wider key (`Collection<array-key, Post>`, `Collection<array-key, mixed>`) or a bare `Collection` keeps working; one typed `Collection<string, Post>` is reported. The element type is not checked against `Model` (the template is unbound on purpose): a bound would give a callback with no generic annotation `Collection<array-key, Model>` instead of Nova's `Collection<array-key, mixed>`, and a stricter Collection stub would then reject forwarding it to a helper typed `Collection<array-key, mixed>`, so a callback typed with a non-model element type is no longer reported.
- `ActionEvent::forResourceDelete()`, `forResourceRestore()` and `forSoftDeleteAction()` accept any typed collection (or a bare `Collection`). The return type stays as Nova declares it, `Collection<array-key, mixed>`: narrowing it (to a collection of events) would break code that forwards the result to a parameter typed with a broad, invariant `Collection<array-key, mixed>`. For the same reason as above, the elements are not checked to be models.
- `ActionResponse` is an `ArrayAccess<array-key, mixed>`, so it can be passed to an API typed that way, such as PHPUnit's `assertArrayHasKey()`.
- `dependsOn()`, `dependsOnCreating()` and `dependsOnUpdating()` pass the callback a `FormData<string|TKey, mixed>`, and its first parameter is the concrete field, so `Email::make()->dependsOn('name', fn(Email $field, NovaRequest $request, FormData $formData) => …)` type-checks. Form data is keyed by field attribute, so a callback typed `FormData<string, mixed>` or `FormData<array-key, mixed>` works, and one typed `FormData<int, mixed>` is reported. A numeric attribute (`dependsOn('0', …)`) becomes an `int` key at runtime, which a `FormData<string, mixed>` callback does not catch. The trade-off: a callback that leaves `$formData` untyped and forwards it to a helper typed `FormData<string, mixed>` is reported, since the key is read as `array-key`; type the callback's parameter as `FormData<string, mixed>` (or the helper as `array-key`).

The `ActionEvent` and `ActionResponse` stubs declare only the members they change and are merged with Nova's classes, so everything else (`ActionEvent::forResourceUpdate()`, its relations and properties, `ActionResponse::message()`, `danger()`, …) stays as Nova declares it.

`Filterable::filterable()`'s query parameter accepts either a concrete `Illuminate\Database\Eloquent\Builder` or a `Relation`, since Nova passes a `Relation` for relationship-index requests. Typing a closure against only one of the two type-checks even for a field that's reachable through both request kinds — type against the shared `Illuminate\Contracts\Database\Eloquent\Builder` contract instead if a field needs to be safe against both.

## Requirements

- PHP 8.4+
- Psalm 7.0+

`laravel/nova` is not a dependency: the plugin relies on its own stubs and resolves everything else from the analysed codebase.

## Contributing

Pull requests are welcome. Run the checks before opening one:

```bash
composer cs:fix     # auto-fix both
composer psalm
```

## License

[MIT](LICENSE). Copyright © The Interaction Design Foundation.
