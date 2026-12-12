<?php

declare(strict_types=1);

namespace KaririCode\Router\ValueObject;

/**
 * Where a request arrived: the host and the scheme a route can be bound to
 * (ADR-005). The protocol adapter takes them from its native request, such
 * as the URI of a PSR-7 request, and passes them to Router::match().
 *
 * The host is stored lowercase (RFC 4343), without a port and without the
 * trailing dot of a fully qualified name, so "API.Example.com.:8443" and
 * "api.example.com" are the same host; an IPv6 literal keeps its brackets.
 * The scheme is stored lowercase (RFC 3986 §3.1). An empty string counts as
 * absent.
 *
 * Preconditions: none; a context with neither host nor scheme, the
 * default of match(), meets only routes bound to neither, so a route bound
 * to a host is never served by an adapter that forgot to pass it.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $context = new MatchContext('Acme.App.com:8443', 'HTTPS');
 *     $context->host;   // 'acme.app.com'
 *     $context->scheme; // 'https'
 *     $context->hostParameters(new HostPattern('{tenant}.app.com'), 'https'); // ['tenant' => 'acme']
 *     $context->hostParameters(null, 'http');                                // null
 *     $router->match('GET', '/dashboard', $context);
 *
 * References: ADR-005 (host and scheme matching); RFC 9110 §7.2 (Host);
 * RFC 3986 §3.1 and §3.2.2; RFC 4343 (case-insensitive names).
 *
 * @see https://www.rfc-editor.org/rfc/rfc9110#section-7.2
 *
 * @api
 */
final readonly class MatchContext
{
    /** A host, with an optional trailing dot and port: group 1 is the name to keep. */
    private const string AUTHORITY = '/\A(\[[^\]]*\]|[^:]*?)\.?(?::\d*)?\z/';

    /** Lowercase, without port or trailing dot; null when absent. */
    public ?string $host;

    /** Lowercase; null when absent. */
    public ?string $scheme;

    public function __construct(?string $host = null, ?string $scheme = null)
    {
        $this->host = self::nameOf(strtolower(preg_replace(self::AUTHORITY, '$1', $host ?? '') ?? ''));
        $this->scheme = self::nameOf(strtolower($scheme ?? ''));
    }

    /**
     * The parameters $host takes from this context when the context meets
     * both $host and $scheme: [] when neither is set, null when one is set
     * and this context does not meet it.
     *
     * @return array<string, string>|null
     */
    public function hostParameters(?HostPattern $host, ?string $scheme): ?array
    {
        if ($scheme !== null && $scheme !== $this->scheme) {
            return null;
        }

        return match (true) {
            $host === null => [],
            $this->host === null => null,
            default => $host->matchAgainst($this->host),
        };
    }

    private static function nameOf(string $value): ?string
    {
        return $value === '' ? null : $value;
    }
}
