<?php

declare(strict_types=1);

namespace KaririCode\Router\Exception;

use KaririCode\Exception\ConfigurationException;

/**
 * A route definition, in an array or a route file, without the shape
 * ArrayRouteLoader documents.
 *
 * Each named constructor states one rule; the entry is `$entry`, counted
 * from 1 inside the root or the group `$group`, and the key a rule concerns
 * is `$key`. The values of the entry stay out of the message.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-010): family Configuration, code 5052
 * (RouterCode::InvalidRouteDefinition). Its private constructor fixes the
 * code; each named constructor states one rule and builds the failure
 * itself, so getFile() and getLine() name the line that called it.
 *
 * Preconditions: built only by its named constructors; a message names
 * identifiers the application chose and never a value a client sent
 * (E-047).
 *
 * Thread-safety: an exception belongs to the call that threw it.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * $failure = \KaririCode\Router\Exception\InvalidRouteDefinitionException::entryNotAnArray(1, null);
 * assert($failure->errorCode === \KaririCode\Router\Exception\RouterCode::InvalidRouteDefinition);
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4, E-047, E-073, E-074;
 * ADR-007, ADR-010.
 *
 * @see https://www.php.net/manual/en/language.types.array.php
 *
 * @api
 */
final class InvalidRouteDefinitionException extends ConfigurationException implements RouterException, RouteFileException
{
    /** The entry, counted from 1 inside its root or group. */
    public private(set) int $entry = 0;

    /** The prefix of the group that holds the entry, or null at the root. */
    public private(set) ?string $group = null;

    /** The key of the entry the rule concerns. */
    public private(set) ?string $key = null;

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct(errorCode: RouterCode::InvalidRouteDefinition, message: $message, previous: $previous);
    }

    public static function entryNotAnArray(int $entry, ?string $group): self
    {
        $failure = new self(sprintf('Route definition %d of %s is invalid: an entry is an array.', $entry, $group === null ? 'the root' : 'group ' . self::quote($group)));
        $failure->entry = $entry;
        $failure->group = $group;

        return $failure;
    }

    public static function malformedGroup(int $entry, ?string $group): self
    {
        $failure = new self(sprintf('Route definition %d of %s is invalid: a group has a string "group", a "routes" array and an optional string "name_prefix".', $entry, $group === null ? 'the root' : 'group ' . self::quote($group)));
        $failure->entry = $entry;
        $failure->group = $group;

        return $failure;
    }

    public static function malformedRoute(int $entry, ?string $group): self
    {
        $failure = new self(sprintf('Route definition %d of %s is invalid: a route is [methods, pattern, handler, name?] with a string pattern, a string, [class, method] or Closure handler and an optional string name.', $entry, $group === null ? 'the root' : 'group ' . self::quote($group)));
        $failure->entry = $entry;
        $failure->group = $group;

        return $failure;
    }

    public static function keyNotAString(int $entry, ?string $group, string $key): self
    {
        $failure = new self(sprintf('Route definition %d of %s is invalid: %s is a string.', $entry, $group === null ? 'the root' : 'group ' . self::quote($group), self::quote($key)));
        $failure->entry = $entry;
        $failure->group = $group;
        $failure->key = $key;

        return $failure;
    }

    public static function keyNotAListOfStrings(int $entry, ?string $group, string $key): self
    {
        $failure = new self(sprintf('Route definition %d of %s is invalid: %s is a list of strings.', $entry, $group === null ? 'the root' : 'group ' . self::quote($group), self::quote($key)));
        $failure->entry = $entry;
        $failure->group = $group;
        $failure->key = $key;

        return $failure;
    }

    public static function defaultsNotStrings(int $entry, ?string $group): self
    {
        $failure = new self(sprintf('Route definition %d of %s is invalid: "defaults" maps parameter names to strings.', $entry, $group === null ? 'the root' : 'group ' . self::quote($group)));
        $failure->entry = $entry;
        $failure->group = $group;
        $failure->key = 'defaults';

        return $failure;
    }
}
