<?php

namespace Kyslik\ColumnSortable\Tests\SourceDeprecation;

/**
 * Compile every source file in a fresh PHP process with E_ALL.
 *
 * Compile-time deprecations (e.g. PHP 8.4's implicitly nullable parameters) are raised while the autoloader
 * includes a file, where PHPUnit does not report them, so check them in a subprocess instead.
 */
class SourceDeprecationTest extends \PHPUnit\Framework\TestCase
{

    public function testSourceFilesCompileWithoutDeprecations()
    {
        $root  = dirname(__DIR__);
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root.'/src', \FilesystemIterator::SKIP_DOTS));

        $checked = 0;
        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $code    = sprintf('require %s; require_once %s;', var_export($root.'/vendor/autoload.php', true), var_export($file->getPathname(), true));
            $command = sprintf('%s -d error_reporting=-1 -d display_errors=1 -d log_errors=0 -r %s 2>&1',
                escapeshellarg(PHP_BINARY), escapeshellarg($code));
            exec($command, $output, $status);

            // Only this package's files count: loading the service provider also compiles framework code,
            // which may raise its own deprecations on older Laravel releases.
            $ownMessages = array_filter($output, function ($line) use ($root) {
                return strpos($line, $root.'/src/') !== false;
            });
            $this->assertSame([], array_values($ownMessages), $file->getPathname());
            $this->assertSame(0, $status, $file->getPathname());
            $output = [];
            $checked++;
        }

        $this->assertGreaterThan(0, $checked);
    }
}
