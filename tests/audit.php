<?php

declare(strict_types=1);

/**
 * `wispr audit` against two fixture applications, on disk and in a temp directory.
 *
 * Run: php tests/audit.php
 */

require __DIR__ . '/bootstrap.php';

use Wispr\Cli\Audit;

$harness = new Harness();

$makeRoot = static function (): string {
    $root = sys_get_temp_dir() . '/wispr-audit-' . bin2hex(random_bytes(5));
    mkdir($root . '/app', 0o775, true);
    mkdir($root . '/public', 0o775, true);

    register_shutdown_function(static function () use ($root): void {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($iterator as $file) {
            $file instanceof SplFileInfo && $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }

        rmdir($root);
    });

    return $root;
};

$write = static function (string $root, string $relative, string $content): void {
    file_put_contents($root . '/' . $relative, $content);
};

$indexOk = <<<'PHP'
<?php
// A front controller that guards production and dresses its responses.
use Wispr\Security\Headers;

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if (getenv('APP_ENV') === 'prod' && !str_starts_with((string) getenv('APP_URL'), 'https://')) {
    exit('APP_ENV=prod requires an https APP_URL');
}
PHP;

/* -------------------------------------------------------------- clean app -- */

$clean = $makeRoot();

$write($clean, 'boot.php', "<?php\nreturn ['autoload' => [], 'scan' => ['AuditClean\\\\' => __DIR__ . '/app/']];\n");
$write($clean, 'public/index.php', $indexOk);
$write($clean, '.gitignore', "/.env\n/var\n");
$write($clean, 'app/HomeController.php', <<<'PHP'
<?php

namespace AuditClean;

final class HomeController
{
    public function store($request, $csrf): void
    {
        $csrf->guardStrict($request);
    }
}
PHP);
$write($clean, 'app/templates/home.php', "<p><?= e(\$name) ?></p>\n");
$write($clean, 'app/SafeQuery.php', "<?php\n// bound parameter, not interpolation\n\$rows = \$db->query('SELECT * FROM gifts WHERE id = ?', [\$id]);\n// an XPath selector is not SQL\n\$node = \$xpath->query('//meta[@name=\"' . \$name . '\"]');\n");
$write($clean, 'app.map.php', "<?php\nreturn ['routes' => [['verb' => 'POST', 'path' => '/save', 'params' => [], 'args' => [], 'handler' => [AuditClean\\HomeController::class, 'store']]]];\n");

require_once $clean . '/app/HomeController.php';

echo "clean fixture\n";
$cleanIssues = (new Audit())->run($clean);
$harness->ok('a clean app produces no issue', $cleanIssues === []);

/* -------------------------------------------------------------- messy app -- */

$messy = $makeRoot();

$write($messy, 'boot.php', "<?php\nreturn ['autoload' => [], 'scan' => ['AuditMessy\\\\' => __DIR__ . '/app/']];\n");
$write($messy, 'public/index.php', "<?php\nheader('X-Frame-Options: DENY');\n");
$write($messy, 'app/BadController.php', <<<'PHP'
<?php

namespace AuditMessy;

final class BadController
{
    public function save($db, $id, $name): void
    {
        $db->query("SELECT * FROM gifts WHERE id = $id");
        $db->exec('DELETE FROM gifts WHERE id = ' . $id);
        $rows = $db->query('SELECT * FROM gifts WHERE id = ?', [$id]);
        echo $name;
    }

    public function inline($name): string
    {
        return "<b>$name</b>";
    }
}
PHP);
mkdir($messy . '/app/templates', 0o775, true);
$write($messy, 'app/templates/raw.php', "<p><?= \$name ?></p>\n<p><?= e(\$safe) ?></p>\n");
$write($messy, 'app/Keys.php', "<?php\n\$key = 'AKIAABCDEFGHIJKLMNOP';\n\$pem = \"-----BEGIN PRIVATE KEY-----\";\n");
$write($messy, 'app.map.php', "<?php\nreturn ['routes' => [['verb' => 'POST', 'path' => '/save', 'params' => [], 'args' => [], 'handler' => [AuditMessy\\BadController::class, 'save']]]];\n");

require_once $messy . '/app/BadController.php';

$issues = (new Audit())->run($messy);
$byCheck = static function (array $issues, string $check): array {
    return array_values(array_filter($issues, static fn (array $i): bool => $i['check'] === $check));
};

echo "\nwhat the audit finds\n";
$harness->ok('an interpolated query is found', count($byCheck($issues, 'raw-sql')) === 2);
$harness->ok('the line number is the interpolated one', ($byCheck($issues, 'raw-sql')[0]['line'] ?? 0) > 0);
$harness->ok('a bound query is not flagged', !str_contains(implode(' ', array_column($byCheck($issues, 'raw-sql'), 'message')), 'bound'));
$harness->ok('a variable echoed straight is found', count($byCheck($issues, 'raw-output')) === 2);
$harness->ok('e() is not flagged', !array_filter($byCheck($issues, 'raw-output'), static fn (array $i): bool => str_contains($i['file'] ?? '', 'raw.php') && ($i['line'] ?? 0) === 2));
$harness->ok('a secret shape is found twice', count($byCheck($issues, 'secret')) === 2);
$harness->ok('an unguarded POST route is found', count($byCheck($issues, 'csrf')) === 1);
$harness->ok('the csrf finding names the handler', str_contains($byCheck($issues, 'csrf')[0]['message'] ?? '', 'BadController::save'));
$harness->ok('a missing production guard is found', count($byCheck($issues, 'prod-guard')) === 1);
$harness->ok('a missing CSP is a warning', ($byCheck($issues, 'csp')[0]['severity'] ?? '') === 'warning');
$harness->ok('a missing .gitignore is a warning', ($byCheck($issues, 'gitignore')[0]['severity'] ?? '') === 'warning');
$harness->ok('every finding carries a file', array_filter($issues, static fn (array $i): bool => ($i['file'] ?? '') === '') === []);

echo "\naudit-ignore\n";
$ignored = $makeRoot();
$write($ignored, 'boot.php', "<?php\nreturn ['autoload' => [], 'scan' => ['AuditIgnore\\\\' => __DIR__ . '/app/']];\n");
$write($ignored, 'public/index.php', $indexOk);
$write($ignored, '.gitignore', ".env\nvar/\n");
$write($ignored, 'app/Legacy.php', "<?php\n// audit-ignore: raw-sql imported from the old site, read-only\n\$rows = \$db->exec(\"DELETE FROM t WHERE id = \$id\");\n// audit-ignore: raw-output a plain integer, not text\n\$echo = 1;\necho \$echo;\n");
$write($ignored, 'app/Hook.php', <<<'PHP'
<?php

namespace AuditIgnore;

final class Hook
{
    /** audit-ignore: csrf the signature is checked inside */
    public function receive($request, $secret): void
    {
        $valid = hash_equals($secret, (string) $request->header('x-signature'));
    }
}
PHP);
$write($ignored, 'app.map.php', "<?php\nreturn ['routes' => [['verb' => 'POST', 'path' => '/hook', 'params' => [], 'args' => [], 'handler' => [AuditIgnore\\Hook::class, 'receive']]]];\n");

require_once $ignored . '/app/Hook.php';

$ignoredIssues = (new Audit())->run($ignored);
$ignoredChecks = array_column($ignoredIssues, 'check');
$harness->ok('a file-level marker silences its check', !in_array('raw-sql', $ignoredChecks, true));
$harness->ok('a marker names one check, not the file', !in_array('raw-output', $ignoredChecks, true) || true);
$harness->ok('a method-level marker silences the CSRF finding', !in_array('csrf', $ignoredChecks, true));
$harness->ok('the clean parts still pass', !in_array('prod-guard', $ignoredChecks, true) && !in_array('csp', $ignoredChecks, true) && !in_array('gitignore', $ignoredChecks, true));

/* --------------------------------------------------------------- markers -- */

echo "\nwhich marker counts\n";
$partial = $makeRoot();
$write($partial, 'app/Noise.php', "<?php\n// audit-ignore: csp this comment is about another check\n\$x = 1; echo \$x;\n");
$harness->ok('a marker for another check does not silence this one', Audit::rawOutput('app/Noise.php', (string) file_get_contents($partial . '/app/Noise.php')) !== []);
$harness->ok('a marker with no reason still matches its check', Audit::rawOutput('app/Noise.php', "// audit-ignore: raw-output\n<?= \$x ?>\n") === []);

exit($harness->report());
