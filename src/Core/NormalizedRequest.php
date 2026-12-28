<?php

declare(strict_types=1);

namespace KaririCode\Router\Core;

use KaririCode\Router\ValueObject\MatchContext;

/**
 * The two strings the router matches on, taken from a protocol's native
 * request by a RequestNormalizer, plus that request, kept so a handler can
 * still reach headers, body or stream state the router never needed, and
 * the host and scheme it arrived on, for routes bound to them (ADR-005).
 *
 * Preconditions: $method is the uppercase method or operation (GET, UNARY,
 * SUBSCRIBE, RUN); $uri is the path only, starting with "/", without query
 * string or fragment.
 *
 * Thread-safety: immutable, though $original may itself be mutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * $original = new stdClass();
 * $request = new \KaririCode\Router\Core\NormalizedRequest('RUN', '/example', $original);
 * assert($request->method === 'RUN' && $request->uri === '/example' && $request->original === $original);
 * ```
 *
 * References: ADR-002 (protocol-agnostic design); ADR-005 (host and
 * scheme); RFC 3986 §3 (URI components).
 *
 * @see https://www.rfc-editor.org/rfc/rfc3986#section-3
 *
 * @api
 */
final readonly class NormalizedRequest
{
    public function __construct(
        public string $method,
        public string $uri,
        public ?object $original = null,
        public MatchContext $context = new MatchContext(),
    ) {}
}
