<?php

declare(strict_types=1);

/**
 * Where the scan prefixes come from, and what happens when one resolves nothing.
 *
 * A prefix copied by hand into boot.php is a silent trap: after a package renames
 * its namespace, Composer keeps autoloading it, the map stops seeing it, and the
 * route simply does not exist any more. These checks cover both halves of the
 * answer — read the prefixes from each package's composer.json, and say so when a
 * declared prefix maps no class.
 *
 * Run: php tests/packages.php
 */

require __DIR__ . '/bootstrap.php';

use Wispr\ErrorCatalogue;
use Wispr\HttpError;
use Wispr\Map\MapCompiler;
use Wispr\Packages;

$passed = 0;
$failed = 0;

function check(string $label, bool $ok, string $detail = ''): void
{
    global $passed, $failed;

    if ($ok) {
        $passed++;
        printf("  \033[32mok\033[0m   %s\n", $label);

        return;
    }

    $failed++;
    printf("  \033[31mFAIL\033[0m %s%s\n", $label, $detail === '' ? '' : " — {$detail}");
}

$tmp = sys_get_temp_dir() . '/wispr-packages-' . bin2hex(random_bytes(4));
@mkdir($tmp . '/vendor/acme/widget/src', 0o775, true);
@mkdir($tmp . '/vendor/acme/widget/lib', 0o775, true);
@mkdir($tmp . '/vendor/acme/empty/src', 0o775, true);

file_put_contents($tmp . '/vendor/acme/widget/composer.json', json_encode([
    'name' => 'acme/widget',
    'autoload' => ['psr-4' => ['Acme\\Widget\\' => 'src/']],
]));

file_put_contents($tmp . '/vendor/acme/empty/composer.json', json_encode([
    'name' => 'acme/empty',
    'autoload' => ['psr-4' => ['Acme\\Empty\\' => 'src/']],
]));

echo "\nprefixes come from the packages\n";

$prefixes = Packages::scan($tmp . '/vendor/acme', 'widget');
check('a package declares its own prefix', $prefixes === ['Acme\\Widget\\' => $tmp . '/vendor/acme/widget/src/'],
    var_export($prefixes, true));
check('the directory carries a trailing slash', str_ends_with(array_values($prefixes)[0], '/'));

$missing = null;

try {
    Packages::scan($tmp . '/vendor/acme', 'ghost');
} catch (HttpError $e) {
    $missing = $e->errorCode;
}

check('a package that is not installed is named, not skipped', $missing === 'E_PACKAGE_NOT_INSTALLED', (string) $missing);
check('the catalogue explains the code', str_contains(ErrorCatalogue::of('E_PACKAGE_NOT_INSTALLED')['fix'], 'composer require'));

echo "\na prefix that resolves nothing is said out loud\n";

file_put_contents($tmp . '/vendor/acme/widget/src/Panel.php', <<<'PHP'
<?php

declare(strict_types=1);

namespace Acme\Widget;

use Wispr\Map\Get;
use Wispr\Response;

final class Panel
{
    #[Get('/acme')]
    public function index(): Response
    {
        return Response::html('acme');
    }
}
PHP);

// the compiler asks class_exists(), exactly as it does in an application, so the
// fixture is loaded the way an autoloader would load it
require_once $tmp . '/vendor/acme/widget/src/Panel.php';

$compiler = new MapCompiler(['Acme\\Widget\\' => $tmp . '/vendor/acme/widget/src/'], null);
$map = $compiler->compile();

check('a good prefix maps its controller', count($map['routes']) === 1, (string) count($map['routes']));
check('and produces no warning', $map['warnings'] === [], implode(' | ', $map['warnings']));

$ghost = (new MapCompiler(['Acme\\Widget\\' => $tmp . '/vendor/acme/elsewhere/'], null))->compile();
check('a missing directory warns', str_contains(implode(' ', $ghost['warnings']), 'does not exist'), implode(' | ', $ghost['warnings']));

// the exact accident: the directory is right, the namespace in the prefix is not
$renamed = (new MapCompiler(['Acme\\Gadget\\' => $tmp . '/vendor/acme/widget/src/'], null))->compile();
check('a prefix nothing declares warns', count($renamed['routes']) === 0
    && str_contains(implode(' ', $renamed['warnings']), 'maps no class'), implode(' | ', $renamed['warnings']));

$empty = (new MapCompiler(['Acme\\Empty\\' => $tmp . '/vendor/acme/empty/src/'], null))->compile();
check('an empty source tree warns too', str_contains(implode(' ', $empty['warnings']), 'maps no class'), implode(' | ', $empty['warnings']));

array_map('unlink', glob($tmp . '/vendor/acme/widget/src/*.php') ?: []);
@rmdir($tmp . '/vendor/acme/widget/src');
@rmdir($tmp . '/vendor/acme/widget/lib');
@rmdir($tmp . '/vendor/acme/empty/src');
@rmdir($tmp . '/vendor/acme/empty');
@rmdir($tmp . '/vendor/acme');
@rmdir($tmp . '/vendor');
@rmdir($tmp);

echo "\n" . ($failed === 0 ? "packages: {$passed} passed\n" : "packages: {$passed} passed, {$failed} failed\n");

exit($failed === 0 ? 0 : 1);
