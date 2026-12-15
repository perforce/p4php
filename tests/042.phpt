--TEST--
P4_OutputHandlerAbstract - an exception thrown by a handler stops the command and reaches the caller
--ARGS--
-c tests/php.ini
--SKIPIF--
<?php
include_once 'helper.inc';
requireP4d();
if (!function_exists('proc_open')) {
    die('Skip proc_open is disabled');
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

class HandlingHandler extends P4_OutputHandlerAbstract
{
    public $calls = 0;

    public function outputStat($stat)
    {
        $this->calls++;
        return self::HANDLER_HANDLED;
    }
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

function fstatWithHandler($p4, $dir, $handler)
{
    $p4->handler = $handler;
    $caught = null;
    try {
        $p4->run('fstat', $dir . '/...');
    } catch (Exception $e) {
        $caught = $e;
    }
    $p4->handler = null;
    return $caught;
}

$handler = new ThrowingHandler();
$caught = fstatWithHandler($p4, $dir, $handler);
check($caught instanceof RuntimeException && $caught->getMessage() === 'handler failed', 'the handler exception reaches the caller');
check($caught !== null && $caught->getPrevious() === null, 'the handler exception is not chained');
check($handler->calls === 1, 'the handler is not called again after it throws');
check($p4->connected(), 'P4 is still connected');

$stats = $p4->run('fstat', $dir . '/...');
check(count($p4->errors) === 0 && count($stats) === $files, 'a command works again after the exception');

$p4->exception_level = 0;
$caught = fstatWithHandler($p4, $dir, new ThrowingHandler());
check($caught instanceof RuntimeException, 'the handler exception reaches the caller at exception_level 0');
$p4->exception_level = 2;

$handler = new HandlingHandler();
$p4->handler = $handler;
$p4->run('fstat', $dir . '/...');
$before = memory_get_usage();
$handler->calls = 0;
for ($i = 0; $i < 10; $i++) {
    $p4->run('fstat', $dir . '/...');
}
$growth = memory_get_usage() - $before;
$p4->handler = null;
check($handler->calls === 10 * $files && $growth < $handler->calls * 8, 'a handled output does not leak');

class MessageHandler extends P4_OutputHandlerAbstract
{
    public $calls = 0;

    public function outputWarning($warning)
    {
        $this->calls++;
        return self::HANDLER_HANDLED;
    }

    public function outputError($error)
    {
        $this->calls++;
        return self::HANDLER_HANDLED;
    }
}

$p4->exception_level = 0;
$handler = new MessageHandler();
$p4->handler = $handler;
for ($i = 0; $i < 20; $i++) {
    $p4->run('files', '//depot/none/...');
}
$handler->calls = 0;
$before = memory_get_usage();
for ($i = 0; $i < 500; $i++) {
    $p4->run('files', '//depot/none/...');
}
$growth = memory_get_usage() - $before;
$p4->handler = null;
$p4->exception_level = 2;
check($handler->calls === 500 && $growth < 500 * 8, 'a handled warning does not leak');

class TextThrowingHandler extends P4_OutputHandlerAbstract
{
    public $calls = 0;

    public function outputText($text)
    {
        $this->calls++;
        throw new RuntimeException('handler failed');
    }
}

class TextCountingHandler extends P4_OutputHandlerAbstract
{
    public $bytes = 0;

    public function outputText($text)
    {
        $this->bytes += strlen($text);
        return self::HANDLER_HANDLED;
    }
}

function lastCommandPid($command)
{
    $log = (string) @file_get_contents(DEPOT_ROOT . DIRECTORY_SEPARATOR . 'log');
    preg_match_all("/pid (\\d+) [^\\n]*'user-" . preg_quote($command, '/') . "[ ']/", $log, $m);
    return count($m[1]) ? end($m[1]) : null;
}

$big = $dir . DIRECTORY_SEPARATOR . 'big.txt';
$fh = fopen($big, 'w');
$chunk = str_repeat(str_repeat('x', 99) . "\n", 10000);
for ($i = 0; $i < 20; $i++) {
    fwrite($fh, $chunk);
}
fclose($fh);
$p4->run_add('-t', 'text+C', $big);
$p4->run_submit('-d', 'Add a large file');
chmod($big, 0666);
unlink($big);

$counter = new TextCountingHandler();
$p4->handler = $counter;
$p4->run('print', '-q', $big);
$p4->handler = null;

$p4->run('counters');
$before = lastCommandPid('counters');
$handler = new TextThrowingHandler();
$p4->handler = $handler;
$caught = null;
try {
    $p4->run('print', '-q', $big);
} catch (RuntimeException $e) {
    $caught = $e;
}
$p4->handler = null;
$p4->run('counters');
$after = lastCommandPid('counters');
check($caught !== null && $handler->calls === 1, 'a text handler exception reaches the caller');
check($counter->bytes >= 20000000 && $before !== null && $after !== null && $before !== $after,
    'a text handler exception stops the print');

$p4->disconnect();
stopTcpServer($server);
?>
--CLEAN--
<?php
require_once('teardown.inc');
?>
--EXPECT--
ok - the handler exception reaches the caller
ok - the handler exception is not chained
ok - the handler is not called again after it throws
ok - P4 is still connected
ok - a command works again after the exception
ok - the handler exception reaches the caller at exception_level 0
ok - a handled output does not leak
ok - a handled warning does not leak
ok - a text handler exception reaches the caller
ok - a text handler exception stops the print
