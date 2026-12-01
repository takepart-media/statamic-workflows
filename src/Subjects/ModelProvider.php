<?php

namespace TakepartMedia\Workflows\Subjects;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use TakepartMedia\Workflows\Contracts\SubjectProvider;

/**
 * The base of a project's subject provider (Contracts\SubjectProvider): only
 * modelClass() is required.
 *
 * Defaults: found by primary key; titled by a `title` or `name` attribute,
 * else "<Model> <key>"; no edit page; viewable and editable by super admins
 * and by users with the permissions `view <handle>` / `edit <handle>` —
 * override them for the project's own rules.
 */
abstract class ModelProvider implements SubjectProvider
{
    /** Set by Subjects when it registers the provider: the config handle. */
    public string $handle = '';

    abstract public function modelClass(): string;

    public function find(string $key): ?Model
    {
        $class = $this->modelClass();

        return $class::query()->find($key);
    }

    public function title(Model $model): string
    {
        foreach (['title', 'name'] as $attribute) {
            $value = $model->getAttribute($attribute);
            if (is_scalar($value) && (string) $value !== '') {
                return (string) $value;
            }
        }

        return Str::headline(class_basename($model)).' '.$model->getKey();
    }

    public function editUrl(Model $model): ?string
    {
        return null;
    }

    public function canView($user, Model $model): bool
    {
        return $user !== null && ($user->isSuper() || $user->hasPermission("view {$this->handle}") || $user->hasPermission("edit {$this->handle}"));
    }

    public function canEdit($user, Model $model): bool
    {
        return $user !== null && ($user->isSuper() || $user->hasPermission("edit {$this->handle}"));
    }
}
