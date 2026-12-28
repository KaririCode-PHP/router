<?php

declare(strict_types=1);

namespace KaririCode\Router\Enum;

/**
 * How RouteRegistry treats a trailing "/" (ADR-006). RFC 3986 makes
 * /users and /users/ two paths, and Strict keeps them apart; many
 * applications mean one resource by both, and get a silent 404 for the
 * other spelling.
 *
 *     Strict     /users/ matches only a pattern written /users/ (the default)
 *     Normalize  trailing slashes are dropped before matching, so /users/
 *                matches /users; the root "/" stays as it is
 *     Redirect   a miss whose other spelling matches returns that route
 *                with MatchResult::$redirectTo set to the other spelling
 *
 * Preconditions: under Normalize, the registry rejects a pattern that ends
 * with "/" other than the root, since no path could reach it. Under
 * Redirect, the adapter answers with a redirect to $redirectTo, keeping the
 * query string: 301 or 308, the latter keeping the method and body (RFC
 * 9110 §15.4.2 and §15.4.9). A path that exists for other methods still
 * throws MethodNotAllowedException under every policy.
 *
 * Thread-safety: enum cases are immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * $router = new \KaririCode\Router\Core\RouteRegistry(trailingSlash: \KaririCode\Router\Enum\TrailingSlashPolicy::Redirect);
 * $router->get('/users', 'Users');
 * assert($router->match('GET', '/users/')->redirectTo === '/users');
 * ```
 *
 * References: ADR-006 (trailing slash and fallback); RFC 3986 §3.3; RFC
 * 9110 §15.4.2 (301) and §15.4.9 (308), which obsolete RFC 7538.
 *
 * @see https://www.rfc-editor.org/rfc/rfc9110#section-15.4.9
 *
 * @api
 */
enum TrailingSlashPolicy
{
    case Strict;
    case Normalize;
    case Redirect;
}
