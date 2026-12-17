<?php

declare(strict_types=1);

/**
 * `wispr ooo` / `wispr live`: the flag file and the 503 page the front controller
 * serves from it. No server needed — the pieces are called the way the front
 * controller calls them.
 *
 * Run: php tests/outoforder.php
 */

require __DIR__ . '/bootstrap.php';

use Wispr\Cli\Application;
use Wispr\OutOfOrder;

$failures = 0;
$check = static function (string $label, bool $ok) use (&$failures): void {
    echo $ok ? "  ok    {$label}\n" : "  FAIL  {$label}\n";

    if (!$ok) {
        $failures++;
    }
};

$root = sys_get_temp_dir() . '/wispr-ooo-' . bin2hex(random_bytes(5));
mkdir($root . '/var', 0o775, true);

register_shutdown_function(static function () use ($root): void {
    @unlink($root . '/var/ooo');
    @rmdir($root . '/var');
    @rmdir($root);
});

$check('a site is live by default', OutOfOrder::note($root) === null && !is_file(OutOfOrder::path($root)));

OutOfOrder::close($root, 'Release in progress');
$check('closing writes the note beside the app', OutOfOrder::note($root) === 'Release in progress');

$response = OutOfOrder::response((string) OutOfOrder::note($root));
$check('the page is a 503', $response->status() === 503);
$check('it says out of order and carries the note', str_contains($response->body, '<h1>Out of order</h1>') && str_contains($response->body, 'Release in progress'));

$escaped = OutOfOrder::response('<b>not html</b>')->body;
$check('the note is escaped, never markup', str_contains($escaped, '&lt;b&gt;not html&lt;/b&gt;') && !str_contains($escaped, '<b>not html</b>'));

$check('opening deletes the flag', OutOfOrder::open($root) === true && OutOfOrder::note($root) === null);
$check('opening a live site answers false', OutOfOrder::open($root) === false);

// The Output class writes to STDOUT, outside output buffering: the state is what
// the test reads, then.
$closedCode = Application::main($root, ['wispr', 'ooo', 'Migration', 'en', 'cours']);
$check('wispr ooo closes with the words given', $closedCode === 0 && OutOfOrder::note($root) === 'Migration en cours');

$liveCode = Application::main($root, ['wispr', 'live']);
$check('wispr live reopens the site', $liveCode === 0 && OutOfOrder::note($root) === null);

$againCode = Application::main($root, ['wispr', 'live']);
$check('live on a live site is not an error', $againCode === 0 && OutOfOrder::note($root) === null);

echo $failures === 0 ? 'outoforder: all clear' : "outoforder: {$failures} failure(s)";
echo "\n";

exit($failures === 0 ? 0 : 1);
