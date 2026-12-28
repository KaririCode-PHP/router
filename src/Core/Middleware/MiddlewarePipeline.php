<?php

declare(strict_types=1);

namespace KaririCode\Router\Core\Middleware;

use KaririCode\Router\Contract\Middleware;

/**
 * Runs a route's middleware around its handler, onion style: the first
 * middleware in the list is the outermost layer, sees the context first
 * and the result last. It works on the protocol-neutral context array of
 * Middleware, so the same pipeline serves every protocol.
 *
 * Preconditions: the middleware are instances; resolving MatchResult's
 * middleware definitions to objects is the dispatcher's job. An exception
 * from a layer or the handler propagates through the outer layers, which
 * may catch it.
 *
 * Thread-safety: keeps no state; a pipeline can run many requests.
 *
 * Side effects: those of the middleware and the handler.
 *
 * Example:
 *
 * ```php
 * $pipeline = new \KaririCode\Router\Core\Middleware\MiddlewarePipeline();
 * // The fixture demonstrates the order of effects without external services.
 * $middleware = new \KaririCode\Router\Tests\Fixture\TraceMiddleware('first');
 * assert($pipeline->execute([$middleware], static fn (array $context) => $context['trace'] . 'handler', ['trace' => '']) === 'first>handler<first');
 * ```
 *
 * References: ADR-002; PSR-15, the model it follows without PSR-7.
 *
 * @see https://www.php-fig.org/psr/psr-15/
 *
 * @api
 */
final readonly class MiddlewarePipeline
{
    /**
     * @param list<Middleware>                      $middleware outermost first
     * @param callable(array<string, mixed>): mixed $handler    the innermost layer
     * @param array<string, mixed>                  $context    protocol-decoded request data
     */
    public function execute(array $middleware, callable $handler, array $context): mixed
    {
        return $this->run(middleware: $middleware, index: 0, handler: $handler, context: $context);
    }

    /**
     * Runs the layer at $index, or the handler once the layers run out.
     *
     * @param list<Middleware>                      $middleware
     * @param callable(array<string, mixed>): mixed $handler
     * @param array<string, mixed>                  $context
     */
    private function run(array $middleware, int $index, callable $handler, array $context): mixed
    {
        $layer = $middleware[$index] ?? null;

        if ($layer === null) {
            return $handler($context);
        }

        return $layer->handle($context, fn(array $inner): mixed => $this->run(middleware: $middleware, index: $index + 1, handler: $handler, context: $inner));
    }
}
