<?php

declare(strict_types=1);

/*
 * Runs every test in tests/: each `*Test.php` file holds one class whose public `test*` methods are the tests. A test
 * fails by throwing. Database tests need the GL_TEST_DB_* variables; without them they are skipped, and the runner says
 * so (CI treats a skipped database test as a failure).
 *
 *   php tests/run.php            all tests
 *   php tests/run.php VersionTest one class
 */

require __DIR__ . '/TestCase.php';
spl_autoload_register(static function (string $class): void {
    $prefix = 'GamesList\\';
    if (str_starts_with($class, $prefix)) {
        $file = dirname(__DIR__) . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

$only = $argv[1] ?? null;
$passed = $failed = $skipped = 0;
foreach (glob(__DIR__ . '/*Test.php') ?: [] as $file) {
    $class = basename($file, '.php');
    if ($only !== null && $class !== $only) {
        continue;
    }
    require $file;
    $test = new $class();
    foreach (get_class_methods($test) as $method) {
        if (!str_starts_with($method, 'test')) {
            continue;
        }
        try {
            $test->$method();
            $passed++;
        } catch (SkippedTest $e) {
            $skipped++;
            echo "SKIPPED: {$class}::{$method}: {$e->getMessage()}\n";
        } catch (Throwable $e) {
            $failed++;
            echo "FAIL: {$class}::{$method}: {$e->getMessage()}\n";
        }
    }
}
echo "{$passed} passed, {$failed} failed, {$skipped} skipped\n";
exit($failed === 0 ? 0 : 1);
