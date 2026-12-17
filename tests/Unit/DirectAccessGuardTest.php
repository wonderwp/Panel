<?php

declare(strict_types=1);

namespace WonderWp\Component\Panel\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * PANEL-007: when vendor/ is served by the web server, init.php is directly reachable
 * over HTTP. Today it fatals with the server's absolute path in the error message. It
 * should instead exit silently when ABSPATH is not defined.
 *
 * The CLI guards added to tests/bootstrap.php, tests/stub-wordpress.php and
 * tests/Unit/*.php (`PHP_SAPI !== 'cli'`) are not covered here: PHPUnit itself only runs
 * from the CLI, so PHP_SAPI can't meaningfully be flipped from inside a unit test. Their
 * proof is the manual curl check from the finding ("Test de preuve" in panel.md).
 */
final class DirectAccessGuardTest extends TestCase
{
    public function testInitPhpExitsSilentlyWithoutAbspath(): void
    {
        $file = dirname(__DIR__, 2) . '/init.php';
        $code = sprintf('require %s;', var_export($file, true));

        $descriptors = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $process = proc_open([PHP_BINARY, '-r', $code], $descriptors, $pipes);
        $output  = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);

        $this->assertSame(0, $exitCode, "init.php should exit 0 without ABSPATH, got: $output");
        $this->assertStringNotContainsString('Fatal error', $output);
        $this->assertStringNotContainsString(dirname(__DIR__, 2), $output, 'The absolute install path must not leak.');
    }
}
