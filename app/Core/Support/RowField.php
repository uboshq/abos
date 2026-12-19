<?php

declare(strict_types=1);

namespace App\Core\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use LogicException;
use ReflectionMethod;
use ReflectionNamedType;

/**
 * Reads one field of a list row - data_get(), except where a model names a plain method like the field (CO, 20 Dec 2026).
 *
 * ⓘ Why: Eloquent's getAttribute() takes a method of the same name for a relation. Many models keep their shown name in a
 *   method and have no such column - Bundle::name(), ContentPage::title(), FreeDeliveryRule::code(), Storefront::name() and
 *   about thirty more. data_get($row, 'name') then threw "must return a relationship instance" and the whole list page was a
 *   500 (found on the audit's paper number first - demo commerce:demo, 19 Dec 2026, int 999d4ce5b).
 *
 * The rule, per step of the key: a real column, an accessor, a loaded relation or a method that returns a relation is read
 *   as before; a method declared to return a plain value (string, int, ...) and taking no argument is called - it is the
 *   model's own answer for that name. Anything else is data_get().
 */
final class RowField
{
    public static function get(mixed $row, string $key): mixed
    {
        $target = $row;

        foreach (explode('.', $key) as $i => $segment) {
            if (! $target instanceof Model) {
                return data_get($target, implode('.', array_slice(explode('.', $key), $i)));
            }

            $target = self::field($target, $segment);

            if ($target === null) {
                return null;
            }
        }

        return $target;
    }

    private static function field(Model $model, string $name): mixed
    {
        if (array_key_exists($name, $model->getAttributes()) || $model->hasGetMutator($name) || $model->hasAttributeMutator($name)
            || $model->relationLoaded($name) || ! method_exists($model, $name)) {
            return $model->getAttribute($name);
        }

        $method = new ReflectionMethod($model, $name);
        $type = $method->getReturnType();

        if (! $method->isPublic() || $method->isStatic() || $method->getNumberOfRequiredParameters() > 0
            || ! $type instanceof ReflectionNamedType || $method->getDeclaringClass()->getName() === Model::class) {
            // ⓘ a method that does not say what it returns: Eloquent tries it as a relation; when it is not one, nothing - not a 500
            try {
                return $model->getAttribute($name);
            } catch (LogicException) {
                return null;
            }
        }

        if (! $type->isBuiltin()) {
            // a relation (BelongsTo, HasMany ...) - Eloquent reads it as before
            return is_a($type->getName(), Relation::class, true) ? $model->getAttribute($name) : null;
        }

        return in_array($type->getName(), ['string', 'int', 'float', 'bool'], true) ? $model->{$name}() : null;
    }
}
