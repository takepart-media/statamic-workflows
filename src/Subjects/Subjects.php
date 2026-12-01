<?php

namespace TakepartMedia\Workflows\Subjects;

use Illuminate\Database\Eloquent\Model;
use Statamic\Contracts\Entries\Entry as EntryContract;
use Statamic\Facades\Entry;
use TakepartMedia\Workflows\Contracts\SubjectProvider;
use StatamicRadPack\Runway\Exceptions\ResourceNotFound;
use StatamicRadPack\Runway\Runway;

/**
 * Resolves a workflow subject id to what it names: a Statamic entry (its UUID)
 * or an Eloquent model behind a Runway resource (`runway::<resource>::<key>`).
 *
 * Entries are returned as they are, not wrapped, so every entry-only path of
 * the addon keeps working unchanged.
 */
class Subjects
{
    public const PREFIX = 'runway::';

    /** Ids of models served by a project provider (config → subjects). */
    public const MODEL_PREFIX = 'model::';

    /** @var array<string, array<string, SubjectProvider>> */
    private static array $memo = [];

    /**
     * The project's subject providers (config/workflows.php → subjects).
     *
     * @return array<string, SubjectProvider> handle => provider
     */
    public static function providers(): array
    {
        $config = (array) config('workflows.subjects', []);

        return self::$memo[md5(serialize($config))] ??= collect($config)
            ->filter(fn ($class, $handle) => is_string($handle) && $handle !== '' && is_string($class)
                && class_exists($class) && is_subclass_of($class, SubjectProvider::class))
            ->map(function (string $class, string $handle) {
                $provider = app($class);
                if ($provider instanceof ModelProvider) {
                    $provider->handle = $handle;
                }

                return $provider;
            })
            ->all();
    }

    public static function flush(): void
    {
        self::$memo = [];
    }

    /**
     * The subject behind an id, or null when it does not exist (any more).
     */
    public static function find(?string $id): EntryContract|EloquentSubject|null
    {
        if ($id === null || $id === '') {
            return null;
        }

        if (! self::isModelId($id)) {
            return Entry::find($id);
        }

        // A project provider's model: `model::<handle>::<key>`.
        if (str_starts_with($id, self::MODEL_PREFIX)) {
            [$handle, $key] = explode('::', substr($id, strlen(self::MODEL_PREFIX)), 2) + [null, null];
            $provider = $handle !== null ? (self::providers()[$handle] ?? null) : null;
            $model = $provider && $key !== null && $key !== '' ? $provider->find($key) : null;

            return $model ? new EloquentSubject($model, $provider, $handle) : null;
        }

        [$handle, $key] = explode('::', substr($id, strlen(self::PREFIX)), 2) + [null, null];
        $resource = class_exists(Runway::class) && $handle && Runway::hasResource($handle) ? Runway::findResource($handle) : null;
        $model = $resource && $key !== null ? $resource->model()->newQuery()->find($key) : null;

        return $model ? new EloquentSubject($model, $resource) : null;
    }

    /**
     * Wrap a model of a Runway resource.
     */
    public static function forModel(Model $model): ?EloquentSubject
    {
        // A project provider for this model class wins over Runway.
        foreach (self::providers() as $handle => $provider) {
            if ($model instanceof ($provider->modelClass())) {
                return new EloquentSubject($model, $provider, $handle);
            }
        }

        if (! class_exists(Runway::class)) {
            return null;
        }

        try {
            return new EloquentSubject($model, Runway::findResourceByModel($model));
        } catch (ResourceNotFound) {
            return null;
        }
    }

    /**
     * Whether an id names a model rather than an entry.
     */
    public static function isModelId(string $id): bool
    {
        return str_starts_with($id, self::PREFIX) || str_starts_with($id, self::MODEL_PREFIX);
    }

    /**
     * Whether a subject is a model rather than an entry.
     */
    public static function isModel(mixed $subject): bool
    {
        return $subject instanceof EloquentSubject;
    }
}
