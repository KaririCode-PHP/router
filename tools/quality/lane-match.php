<?php

declare(strict_types=1);

/*
 * The workload of the lane router-match, for kcode perf:cachegrind
 * (Specification 4.8.1 §13.4, E-078): every request an application serves
 * asks the router for its route first. Devkit passes the number of passes in
 * $argv[1] and counts the instructions of one steady pass. A pass matches
 * 1,000 requests against a table of 120 routes: 40 static paths, 60 paths
 * with typed parameters (int, slug, uuid) and 20 paths of a group under
 * /admin; one request in ten asks a path no route has, and one in twenty a
 * path whose route has another method. A run whose counts of matched,
 * missing and refused requests differ from the expected ones fails.
 */

namespace KaririCode\Router\Tools\Quality;

use KaririCode\Router\Core\RouteRegistry;
use KaririCode\Router\Exception\MethodNotAllowedException;
use KaririCode\Router\Exception\RouteNotFoundException;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

// The cycle collector runs when its root buffer fills, at sizes unrelated to
// matching, and would move a count from one run to the next (§13.4).
gc_disable();

const LANE_REQUESTS = 1_000;

$registry = new RouteRegistry();
for ($i = 0; $i < 40; ++$i) {
    $registry->get('/static/page-' . $i, 'StaticAction', 'static.' . $i);
}
for ($i = 0; $i < 20; ++$i) {
    $registry->get('/users-' . $i . '/{id:int}', 'UserAction', 'users.' . $i);
    $registry->get('/posts-' . $i . '/{slug:slug}/comments/{page:int}', 'CommentAction', 'comments.' . $i);
    $registry->put('/files-' . $i . '/{file:uuid}', 'FileAction', 'files.' . $i);
}
for ($i = 0; $i < 20; ++$i) {
    $registry->get('/admin/reports-' . $i . '/{year:int}', 'ReportAction', 'reports.' . $i);
}

$requests = [];
for ($i = 0; $i < LANE_REQUESTS; ++$i) {
    $requests[] = match (true) {
        $i % 10 === 9 => ['GET', '/nowhere/' . $i],
        $i % 20 === 4 => ['GET', '/files-' . ($i % 20) . '/3f2a8c1e-5b7d-4e9f-a1c3-0d4e6f8a9b2c'],
        $i % 5 === 0 => ['GET', '/static/page-' . ($i % 40)],
        $i % 5 === 1 => ['GET', '/users-' . ($i % 20) . '/' . (1000 + $i)],
        $i % 5 === 2 => ['GET', '/posts-' . ($i % 20) . '/release-notes-' . $i . '/comments/' . ($i % 7 + 1)],
        $i % 5 === 3 => ['PUT', '/files-' . ($i % 20) . '/3f2a8c1e-5b7d-4e9f-a1c3-0d4e6f8a9b2c'],
        default => ['GET', '/admin/reports-' . ($i % 20) . '/' . (2000 + $i % 26)],
    };
}

$passes = (int) ($argv[1] ?? 1);
$matched = $missing = $refused = 0;

for ($pass = 0; $pass < $passes; ++$pass) {
    foreach ($requests as [$method, $path]) {
        try {
            $registry->match($method, $path);
            ++$matched;
        } catch (MethodNotAllowedException) {
            ++$refused;
        } catch (RouteNotFoundException) {
            ++$missing;
        }
    }
}

if ([$matched, $missing, $refused] !== [850 * $passes, 100 * $passes, 50 * $passes]) {
    fwrite(STDERR, sprintf("router-match: %d matched, %d missing, %d refused over %d passes\n", $matched, $missing, $refused, $passes));
    exit(1);
}
