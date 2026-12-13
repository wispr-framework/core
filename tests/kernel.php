<?php

declare(strict_types=1);

/**
 * The kernel alone: a hand-written map, no application, no scan.
 *
 * Run: php tests/kernel.php
 */

require __DIR__ . '/bootstrap.php';

use Wispr\Container;
use Wispr\ErrorCatalogue;
use Wispr\HttpError;
use Wispr\Kernel;
use Wispr\Request;
use Wispr\Response;

final class Greeter
{
    public function greet(string $name): string
    {
        return 'Hello, ' . $name;
    }
}

final class KernelProbe
{
    public function hello(Request $request, Greeter $greeter): Response
    {
        return Response::html($greeter->greet('world'));
    }

    public function bye(string $name): Response
    {
        return Response::html('Bye, ' . $name);
    }

    /** @return Response */
    public function search(Request $request): Response
    {
        return Response::json(['query' => $request->query]);
    }

    public function wrong(): string
    {
        return 'not a response';
    }
}

/**
 * @param list<array<string, mixed>> $routes
 * @param list<array<string, mixed>> $commands
 */
function kernelWith(array $routes, array $commands = []): Kernel
{
    return new Kernel(['routes' => $routes, 'commands' => $commands], new Container());
}

$harness = new Harness();

$map = [
    [
        'verb' => 'GET',
        'path' => '/hello',
        'params' => [],
        'args' => [['kind' => 'request'], ['kind' => 'service', 'class' => Greeter::class]],
        'handler' => [KernelProbe::class, 'hello'],
    ],
    [
        'verb' => 'POST',
        'path' => '/hello',
        'params' => [],
        'args' => [['kind' => 'request'], ['kind' => 'service', 'class' => Greeter::class]],
        'handler' => [KernelProbe::class, 'hello'],
    ],
    [
        'verb' => 'GET',
        'path' => '/bye/{name}',
        'params' => ['name'],
        'args' => [['kind' => 'param', 'name' => 'name', 'cast' => null]],
        'handler' => [KernelProbe::class, 'bye'],
    ],
    [
        'verb' => 'GET',
        'path' => '/search',
        'params' => [],
        'args' => [['kind' => 'request']],
        'handler' => [KernelProbe::class, 'search'],
    ],
    [
        'verb' => 'GET',
        'path' => '/wrong',
        'params' => [],
        'args' => [],
        'handler' => [KernelProbe::class, 'wrong'],
    ],
];

echo "dispatch from the map\n";

$kernel = kernelWith($map);
$response = $kernel->handle(Request::create('GET', '/hello'));

$harness->ok('a route is dispatched', $response->status() === 200);
$harness->ok('the handler output is the body', $response->body() === 'Hello, world');
$harness->ok('the content type is html', str_contains($response->headers()['Content-Type'] ?? '', 'text/html'));

$harness->ok(
    'a route parameter reaches the handler',
    str_contains($kernel->handle(Request::create('GET', '/bye/Ada'))->body(), 'Ada'),
);
$harness->ok(
    'a parameter is url-decoded',
    str_contains($kernel->handle(Request::create('GET', '/bye/Ada%20Lovelace'))->body(), 'Ada Lovelace'),
);

$search = $kernel->handle(Request::create('GET', '/search', [], [], ['q' => 'map', 'page' => '2']));
$harness->ok('a query array reaches the handler', str_contains($search->body(), '"q":"map"'));
$harness->ok('the query stays out of the path', !str_contains($search->body(), '?'));

echo "\nfailures carry a code\n";

// handle() renders an HttpError rather than letting it escape: a 404 is a
// response like any other, and the code tells an operator what happened.
$notFound = $kernel->handle(Request::create('GET', '/nowhere'));
$harness->ok('an unknown route is a 404', $notFound->status() === 404);
$harness->ok('the 404 names its code', str_contains($notFound->body(), 'E_ROUTE_NOT_FOUND'));

$wrongVerb = $kernel->handle(Request::create('DELETE', '/hello'));
$harness->ok('a known path, wrong verb, is a 405', $wrongVerb->status() === 405);
$harness->ok('the 405 names its code', str_contains($wrongVerb->body(), 'E_METHOD_NOT_ALLOWED'));

$wrong = $kernel->handle(Request::create('GET', '/wrong'));
$harness->ok('a handler returning a string is refused', $wrong->status() === 500);

echo "\ncodes mean something\n";

$harness->ok('every code has a status, a message and a fix', (static function (): bool {
    foreach (array_keys(ErrorCatalogue::CODES) as $code) {
        $entry = ErrorCatalogue::of($code);

        if ($entry['status'] < 400 || $entry['message'] === '' || $entry['fix'] === '') {
            return false;
        }
    }

    return true;
})());

echo "\nproduction says less\n";

$error = ErrorCatalogue::error('E_MAP_STALE');

$verbose = Kernel::renderError(Request::create('GET', '/'), $error, true);
$quiet = Kernel::renderError(Request::create('GET', '/'), $error, false);

$harness->ok('a verbose error carries the fix', str_contains($verbose->body(), 'wispr map'));
$harness->ok('a quiet 5xx keeps the code but drops the fix', str_contains($quiet->body(), 'E_MAP_STALE') && !str_contains($quiet->body(), 'wispr map'));
$harness->ok('a quiet 5xx does not leak the message detail', !str_contains($quiet->body(), 'older than the code'));

echo "\nescaping is the default\n";

$harness->ok('e() escapes quotes and tags', e('<a href="x">') === '&lt;a href=&quot;x&quot;&gt;');
$harness->ok('e() keeps null empty', e(null) === '');
$harness->ok('e() keeps an int readable', e(42) === '42');

echo "\na file is a response\n";

// Pictures are served by the application, not by the web server: an app that keeps a
// copy of what it shows needs a way to hand bytes back with an honest type.
$tmp = sys_get_temp_dir() . '/wispr-response-file-' . bin2hex(random_bytes(4)) . '.png';
file_put_contents($tmp, "\x89PNG\r\n\x1a\nnot really");

$file = \Wispr\Response::file($tmp, 'image/png', cacheSeconds: 3600);
$harness->ok('Response::file returns the bytes', $file->body === file_get_contents($tmp));
$harness->ok('with the type it was given', ($file->headers()['Content-Type'] ?? '') === 'image/png');
$harness->ok('and a cache that says immutable', str_contains($file->headers()['Cache-Control'] ?? '', 'immutable'));

@unlink($tmp);
$harness->throws('a missing file is a 404, not an empty body', static fn () => \Wispr\Response::file($tmp, 'image/png'), \Wispr\HttpError::class, 'E_FILE_NOT_FOUND');

exit($harness->report());
