<?php

declare(strict_types=1);

namespace KaririCode\Router\Attribute;

use Attribute;

/**
 * Class-level defaults for the #[Route] methods of a controller: a path
 * prefix, middleware that runs before each route's own, a name prefix, and
 * the host and scheme a route inherits when it sets none.
 *
 * Preconditions: AttributeRouteLoader joins the prefix and each pattern as
 * written, dropping only a trailing "/" of the prefix. Host and scheme bind
 * the routes: they match only a request whose MatchContext meets them, and
 * RouteEntry checks both when the loader builds the route (ADR-005).
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * $definition = new \KaririCode\Router\Attribute\Controller('/api', middleware: ['auth'], namePrefix: 'api.');
 * assert($definition->prefix === '/api' && $definition->middleware === ['auth']);
 * ```
 *
 * References: SPEC-001 §2.4; ADR-005; PHP attributes.
 *
 * @see https://www.php.net/manual/en/language.attributes.php
 *
 * @api
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class Controller
{
    /**
     * @param list<string> $middleware definitions the dispatcher resolves, outermost first
     */
    public function __construct(
        public string $prefix = '',
        public array $middleware = [],
        public ?string $namePrefix = null,
        public ?string $host = null,
        public ?string $scheme = null,
    ) {}
}
