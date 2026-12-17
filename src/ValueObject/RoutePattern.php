<?php

declare(strict_types=1);

namespace KaririCode\Router\ValueObject;

use KaririCode\Router\Enum\RouteParameterType;
use KaririCode\Router\Exception\RouteCompilationException;

/**
 * A route path pattern, parsed and compiled once when the route is
 * defined, so matching never parses again. Literal text matches itself;
 * each placeholder matches one parameter:
 *
 *     /users/{id}                   id, type string: [^/]+
 *     /users/{id:int}               id, type int: [0-9]+
 *     /posts/{slug:slug}            slug, lowercase words joined by "-"
 *     /items/{uuid:uuid}            uuid, 8-4-4-4-12 hexadecimal
 *     /files/{path:any}             path, the rest of the URI, "/" included
 *     /events/{day:regex(\d{4}-\d{2}-\d{2})}   day, your own expression
 *     /articles/{id:int}[/{slug}]   slug optional: /articles/42 matches too
 *     /archive[/{year:int}[/{month:int}]]      optional parts nest
 *
 * The pattern compiles twice: $regex is anchored with named groups, for
 * matching this pattern alone; $fragment has positional groups and no
 * anchors, so RegexMatcher can join many fragments into one expression
 * without two routes clashing over a parameter name. An optional part
 * compiles to `(?:...)?`; a parameter it leaves out is absent from the
 * match, so the route's default applies.
 *
 * Preconditions: a placeholder reads {name}, {name:type} or
 * {name:regex(expression)}; the name starts with a letter or "_" and
 * appears once; the type is one of RouteParameterType. An expression
 * compiles under PCRE with the u flag, has no capturing group and no
 * backtracking verb, and keeps its braces balanced or escaped. Optional
 * parts sit at the end of the pattern, hold something, and nest rather
 * than follow each other. Anything else is rejected at construction, so a
 * typo fails when the route is defined instead of never matching. Patterns
 * are matched against the raw path, without percent-decoding.
 *
 * Thread-safety: immutable once constructed; compiling an expression
 * installs a temporary error handler for that one check.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $pattern = new RoutePattern('/posts/{year:int}[/{slug:slug}]');
 *     $pattern->parameterNames;                         // ['year', 'slug']
 *     $pattern->matchAgainst('/posts/2026/hello-world'); // ['year' => '2026', 'slug' => 'hello-world']
 *     $pattern->matchAgainst('/posts/2026');            // ['year' => '2026']
 *     $pattern->matchAgainst('/posts/26a');             // null
 *
 * References: SPEC-001 §3; ADR-004 (optional parameters and expressions);
 * RFC 3986 §3.3 (path); PCRE2 named and positional groups; ADR-001
 * (two-tier matching).
 *
 * @see https://www.php.net/manual/en/regexp.reference.subpatterns.php
 *
 * @api
 */
final readonly class RoutePattern
{
    private const string TOKENS = '/(?<placeholder>\{(?:[^{}\\\\]++|\\\\.|(?&placeholder))*+\})|(?<open>\[)|(?<close>\])|(?<literal>[^{}\[\]]++)|(?<stray>[{}])/s';

    private const string PLACEHOLDER = '/\A\{([A-Za-z_][A-Za-z0-9_]*)(?::(.*))?\}\z/s';

    private const string EXPRESSION = '/\Aregex\((.*)\)\z/s';

    private const string SUFFIX_RULE = 'optional parts sit at the end and nest, as in /archive[/{year}[/{month}]]';

    /**
     * Anchored at both ends (\A, \z: a trailing newline is not accepted), one named group per parameter: `#\A/users/(?P<id>[0-9]+)\z#u`.
     *
     * @var non-empty-string
     */
    public string $regex;

    /** Unanchored, with positional groups: `/users/([0-9]+)`. */
    public string $fragment;

    /** @var array<string, RouteParameterType> name to built-in type, in pattern order; parameters with an expression are not listed */
    public array $parameterTypes;

    /** @var array<string, string> name to the PCRE fragment it matches, for every parameter, in pattern order */
    public array $parameterPatterns;

    /** @var list<string> parameter names, in pattern order */
    public array $parameterNames;

    /** @var list<string> names of the parameters inside an optional part */
    public array $optionalParameters;

    /**
     * The pattern by level: level 0 is required, each further level is the optional part nested in the previous one.
     *
     * @var list<list<array{0: 'literal'|'parameter', 1: string}>>
     */
    public array $levels;

    /** True when the pattern has no placeholder and no optional part: StaticMatcher serves it. */
    public bool $isStatic;

    /** @var array<string, array{int, int}> name to the offset and length of its placeholder in $raw */
    private array $spans;

    public function __construct(
        public string $raw,
    ) {
        [$levels, $spans, $patterns, $types] = self::parse($raw);

        $this->levels = $levels;
        $this->spans = $spans;
        $this->parameterPatterns = $patterns;
        $this->parameterTypes = $types;
        $this->parameterNames = array_keys($patterns);
        $this->optionalParameters = self::optionalNames($levels);
        $this->regex = '#\\A' . self::compile(levels: $levels, patterns: $patterns, named: true) . '\\z#u';
        $this->fragment = self::compile(levels: $levels, patterns: $patterns, named: false);
        $this->isStatic = $patterns === [] && count($levels) === 1;
    }

    /**
     * The parameters of a URI this pattern matches, or null when it does
     * not match.
     *
     * @return array<string, string>|null
     */
    public function matchAgainst(string $uri): ?array
    {
        if ($this->isStatic) {
            return $uri === $this->raw ? [] : null;
        }

        if (preg_match($this->regex, $uri, $matches) !== 1) {
            return null;
        }

        return $this->bind(array_map(
            static fn(string $name): string => $matches[$name] ?? '',
            $this->parameterNames,
        ));
    }

    /**
     * Pairs positional captures, in pattern order, with the parameter names;
     * an optional parameter with no capture is left out.
     *
     * @param list<string> $captures
     *
     * @return array<string, string>
     */
    public function bind(array $captures): array
    {
        $parameters = [];

        foreach ($this->parameterNames as $position => $name) {
            $value = $captures[$position] ?? '';
            if ($value !== '' || !in_array($name, $this->optionalParameters, true)) {
                $parameters[$name] = $value;
            }
        }

        return $parameters;
    }

    /** The raw pattern with the placeholder of $name constrained by $expression: {name:regex(expression)}. */
    public function withConstraint(string $name, string $expression): string
    {
        [$offset, $length] = $this->spans[$name] ?? throw RouteCompilationException::unknownParameter($this->raw, $name);

        return substr_replace($this->raw, '{' . $name . ':regex(' . $expression . ')}', $offset, $length);
    }

    /**
     * @return array{list<list<array{0: 'literal'|'parameter', 1: string}>>, array<string, array{int, int}>, array<string, string>, array<string, RouteParameterType>}
     */
    private static function parse(string $raw): array
    {
        $levels = [];
        $current = [];
        $spans = [];
        $patterns = [];
        $types = [];
        $closed = 0;

        foreach (self::tokens($raw) as [$kind, $text, $offset]) {
            if ($closed > 0 && $kind !== 'close') {
                throw RouteCompilationException::invalidPattern($raw, self::SUFFIX_RULE);
            }

            if ($kind === 'placeholder') {
                [$name, $pattern, $type] = self::placeholder(raw: $raw, placeholder: $text, seen: $spans);
                $current[] = ['parameter', $name];
                $spans[$name] = [$offset, strlen($text)];
                $patterns[$name] = $pattern;
                $types += $type === null ? [] : [$name => $type];
            } elseif ($kind === 'open') {
                $levels[] = $current;
                $current = [];
            } elseif ($kind === 'close') {
                $closed = $closed < count($levels) ? $closed + 1 : throw RouteCompilationException::invalidPattern($raw, 'a "]" has no "[" to close');
            } else {
                $current[] = ['literal', self::literal(raw: $raw, kind: $kind, text: $text)];
            }
        }

        return [self::closedLevels(raw: $raw, levels: [...$levels, $current], closed: $closed), $spans, $patterns, $types];
    }

    /**
     * @param list<list<array{0: 'literal'|'parameter', 1: string}>> $levels
     *
     * @return list<list<array{0: 'literal'|'parameter', 1: string}>>
     */
    private static function closedLevels(string $raw, array $levels, int $closed): array
    {
        if ($closed !== count($levels) - 1 || in_array([], array_slice($levels, 1), true)) {
            throw RouteCompilationException::invalidPattern($raw, 'every "[" closes with a "]" and an optional part holds text or a placeholder');
        }

        return $levels;
    }

    /**
     * The pattern split into placeholders, brackets and literal runs, each with its offset.
     *
     * @return list<array{string, string, int}>
     */
    private static function tokens(string $raw): array
    {
        preg_match_all(self::TOKENS, $raw, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL);

        $tokens = [];
        foreach ($matches as $match) {
            foreach (['placeholder', 'open', 'close', 'literal', 'stray'] as $kind) {
                if (isset($match[$kind][0])) {
                    $tokens[] = [$kind, $match[$kind][0], $match[$kind][1]];
                }
            }
        }

        return $tokens;
    }

    private static function literal(string $raw, string $kind, string $text): string
    {
        return $kind === 'literal'
            ? $text
            : throw RouteCompilationException::invalidPattern($raw, 'a brace is not part of a {name}, {name:type} or {name:regex(...)} placeholder');
    }

    /**
     * @param array<string, array{int, int}> $seen
     *
     * @return array{string, string, ?RouteParameterType}
     */
    private static function placeholder(string $raw, string $placeholder, array $seen): array
    {
        if (preg_match(self::PLACEHOLDER, $placeholder, $match) !== 1) {
            throw RouteCompilationException::invalidPattern($raw, 'a placeholder must read {name}, {name:type} or {name:regex(...)}, and a name starts with a letter or "_"');
        }

        $name = $match[1];
        if (isset($seen[$name])) {
            throw RouteCompilationException::duplicateParameter($raw, $name);
        }

        $constraint = $match[2] ?? 'string';
        if (preg_match(self::EXPRESSION, $constraint, $expression) === 1) {
            return [$name, self::expression(raw: $raw, name: $name, expression: $expression[1]), null];
        }

        $type = RouteParameterType::tryFromString($constraint)
            ?? throw RouteCompilationException::unknownParameterType($raw, $constraint);

        return [$name, $type->pattern(), $type];
    }

    /** A custom expression, checked so it cannot break the patterns it joins. */
    private static function expression(string $raw, string $name, string $expression): string
    {
        $problem = match (true) {
            $expression === '' => 'the expression is empty',
            str_contains($expression, '(*') => 'backtracking verbs such as (*MARK) are reserved for the matcher',
            !self::compiles('#\\A(?:' . $expression . ')\\z#u') => 'PCRE cannot compile it (write a "#" as \\#)',
            self::capturingGroups($expression) > 0 => 'it has a capturing group; group with (?:...)',
            default => null,
        };

        return $problem === null ? $expression : throw RouteCompilationException::invalidConstraint(pattern: $raw, subject: $name, problem: $problem);
    }

    /**
     * @param non-empty-string $regex
     */
    private static function compiles(string $regex): bool
    {
        set_error_handler(static fn(): bool => true);

        try {
            return preg_match($regex, '') !== false;
        } finally {
            restore_error_handler();
        }
    }

    private static function capturingGroups(string $expression): int
    {
        preg_match('#' . $expression . '|#u', '', $matches, PREG_UNMATCHED_AS_NULL);

        return count($matches) - 1;
    }

    /**
     * @param list<list<array{0: 'literal'|'parameter', 1: string}>> $levels
     * @param array<string, string>                                     $patterns
     */
    private static function compile(array $levels, array $patterns, bool $named): string
    {
        $regex = '';

        for ($depth = count($levels) - 1; $depth >= 0; --$depth) {
            $part = '';
            foreach ($levels[$depth] as [$kind, $text]) {
                $part .= match (true) {
                    $kind === 'literal' => preg_quote($text, '#'),
                    $named => '(?P<' . $text . '>' . $patterns[$text] . ')',
                    default => '(' . $patterns[$text] . ')',
                };
            }

            $regex = $depth === 0 ? $part . $regex : '(?:' . $part . $regex . ')?';
        }

        return $regex;
    }

    /**
     * @param list<list<array{0: 'literal'|'parameter', 1: string}>> $levels
     *
     * @return list<string>
     */
    private static function optionalNames(array $levels): array
    {
        $names = [];

        foreach (array_slice($levels, 1) as $tokens) {
            foreach ($tokens as [$kind, $text]) {
                $names = $kind === 'parameter' ? [...$names, $text] : $names;
            }
        }

        return $names;
    }
}
