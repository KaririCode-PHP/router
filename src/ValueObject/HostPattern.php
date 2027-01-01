<?php

declare(strict_types=1);

namespace KaririCode\Router\ValueObject;

use KaririCode\Router\Exception\DuplicateRouteParameterException;
use KaririCode\Router\Exception\InvalidRouteConstraintException;
use KaririCode\Router\Exception\RouteCompilationException;

/**
 * The host a route is bound to, parsed and compiled once when the route is
 * defined (ADR-005). A host pattern is labels joined by "."; a label is
 * letters, digits and "-", may hold {name} placeholders, or is a lone "*":
 *
 *     api.example.com        that host only
 *     {tenant}.app.com       one label, captured as the parameter tenant
 *     api-{version}.ex.com   a placeholder inside a label
 *     *.example.com          any one label, not captured
 *
 * A placeholder or "*" matches one whole label or part of one, never a
 * ".", so {tenant}.app.com does not match a.b.app.com. Matching ignores
 * case (RFC 4343); MatchContext already lowercases the host, so captured
 * values are lowercase.
 *
 * Preconditions: every label holds something; a name starts with a letter
 * or "_" and appears once. Anything else, a port or a scheme included, is
 * rejected at construction with RouteCompilationException (RO 5007, or RO
 * 5001 for a repeated name).
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * $pattern = new \KaririCode\Router\ValueObject\HostPattern('{tenant}.app.com');
 * assert($pattern->matchAgainst('acme.app.com') === ['tenant' => 'acme']);
 * ```
 *
 * References: ADR-005; RFC 1035 §2.3.1 (labels); RFC 4343 (case
 * insensitivity); RFC 9110 §7.2 (Host).
 *
 * @see https://www.rfc-editor.org/rfc/rfc4343
 *
 * @api
 */
final readonly class HostPattern
{
    private const string LABEL = '(?:(?:[A-Za-z0-9-]|\{[A-Za-z_][A-Za-z0-9_]*\})+|\*)';

    private const string SHAPE = '/\A' . self::LABEL . '(?:\.' . self::LABEL . ')*\z/';

    /** What a placeholder and "*" stand for: no ".", no "/" and no control character, which no host has. */
    private const string VALUE = '[^.\/\x00-\x1F\x7F]+';

    private const string PARTS = '/\{([A-Za-z_][A-Za-z0-9_]*)\}|\*|[^{*]+/';

    /**
     * Anchored, case-insensitive, one named group per placeholder, such as `(?P<tenant>…)\.app\.com`.
     *
     * @var non-empty-string
     */
    public string $regex;

    /** @var list<string> placeholder names, in pattern order */
    public array $parameterNames;

    public function __construct(
        public string $raw,
    ) {
        if (preg_match(self::SHAPE, $raw) !== 1) {
            throw InvalidRouteConstraintException::hostMalformed($raw);
        }

        preg_match_all(self::PARTS, $raw, $parts);
        $this->parameterNames = self::namesOf($raw, array_values(array_filter($parts[1], static fn(string $name): bool => $name !== '')));
        $this->regex = '#\\A' . implode('', array_map(self::compile(...), $parts[0])) . '\\z#i';
    }

    /**
     * The placeholder values of a host this pattern matches, or null.
     *
     * @return array<string, string>|null
     */
    public function matchAgainst(string $host): ?array
    {
        if (preg_match($this->regex, $host, $matches) !== 1) {
            return null;
        }

        return array_combine($this->parameterNames, array_map(static fn(string $name): string => $matches[$name], $this->parameterNames));
    }

    /**
     * @param list<string> $names
     *
     * @return list<string>
     */
    private static function namesOf(string $raw, array $names): array
    {
        $repeated = array_keys(array_filter(array_count_values($names), static fn(int $count): bool => $count > 1));

        return $repeated === [] ? $names : throw DuplicateRouteParameterException::named($raw, $repeated[0]);
    }

    private static function compile(string $part): string
    {
        return match (true) {
            $part === '*' => self::VALUE,
            $part[0] === '{' => '(?P<' . substr($part, 1, -1) . '>' . self::VALUE . ')',
            default => preg_quote($part, '#'),
        };
    }
}
