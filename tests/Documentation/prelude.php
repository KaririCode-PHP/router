<?php

declare(strict_types=1);

/*
 * Shared fixture of the README's PHP examples. kcode docs:examples:run runs
 * every example in a fresh process after this file, so the examples that go
 * on from the quickstart find what it built.
 */

use KaririCode\Router\Core\RouteRegistry;

// The optional PSR interfaces are pinned in the engineering toolchain.
require_once dirname(__DIR__) . '/bootstrap.php';

$router = new RouteRegistry();
