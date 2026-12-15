--TEST--
P4_OutputHandlerAbstract - an exception thrown by a handler stops a sync (P4API 2026.2)
--ARGS--
-c tests/php.ini
--SKIPIF--
<?php
include_once 'helper.inc';
requireP4d();
if (!function_exists('proc_open')) {
    die('Skip proc_open is disabled');
}
if (preg_match('#\\((\\d{4})\\.(\\d+)[^)]* API\\)#', P4::identify(), $m) !== 1
    || (int) $m[1] < 2026 || ((int) $m[1] == 2026 && (int) $m[2] < 2)) {
    die('Skip P4API 2026.1 crashes after a cancelled sync (job132557)');
}
?>
--FILE--
<?php
include 'connect.inc';
require_once 'break.inc';

$p4->disconnect();
$port = freePort();
$server = startTcpServer($port);
$p4 = connectTcp($port);

function check($condition, $label)
{
    echo ($condition ? 'ok' : 'not ok') . ' - ' . $label . "\n";
}

class ThrowingHandler extends P4_OutputHandlerAbstract
{
    public $calls = 0;

    public function outputStat($stat)
    {
        $this->calls++;
        throw new RuntimeException('handler failed');
    }
}

function syncedFiles($dir)
{
    return count(glob($dir . DIRECTORY_SEPARATOR . '*.txt'));
}

function syncWithHandler($p4, $dir, $handler)
{
    $p4->run('sync', $dir . '/...#0');
    $p4->handler = $handler;
    $caught = null;
    try {
        $p4->run('sync', $dir . '/...');
    } catch (Exception $e) {
        $caught = $e;
    }
    $p4->handler = null;
    return $caught;
}

$files = 100;
$dir = CLIENT_ONE_ROOT . DIRECTORY_SEPARATOR . 'handler';
mkdir($dir);
for ($i = 0; $i < $files; $i++) {
    file_put_contents($dir . DIRECTORY_SEPARATOR . "f$i.txt", str_repeat("line $i\n", 100));
}
$p4->client = CLIENT_ONE_NAME;
$p4->run_add($dir . '/...');
$p4->run_submit('-d', 'Add handler files');

$caught = syncWithHandler($p4, $dir, new ThrowingHandler());
check($caught instanceof RuntimeException, 'the handler exception reaches the caller');
check(syncedFiles($dir) < $files, 'the handler exception stops the sync');

$p4->run('sync', '-f', $dir . '/...');
check(count($p4->errors) === 0 && syncedFiles($dir) === $files, 'a sync works again after the exception');

$p4->disconnect();
stopTcpServer($server);
?>
--CLEAN--
<?php
require_once('teardown.inc');
?>
--EXPECT--
ok - the handler exception reaches the caller
ok - the handler exception stops the sync
ok - a sync works again after the exception
