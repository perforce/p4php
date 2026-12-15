--TEST--
P4::connect(), P4::disconnect() - refused while a command is running (output handler, set_break callback)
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
require_once 'child.inc';

$p4->disconnect();
$port = freePort();
$server = startTcpServer($port);
$p4 = connectTcp($port);
for ($i = 0; $i < 50; $i++) {
    $p4->run('counter', "c$i", "$i");
}
$p4->disconnect();

$common = '$p4 = childConnect(' . var_export('127.0.0.1:' . $port, true) . ");\n" . <<<'PHP'
$p4->exception_level = 1;
class DisconnectingHandler extends P4_OutputHandlerAbstract
{
    public $p4;
    public $calls = 0;

    public function outputStat($stat)
    {
        if ($this->calls++ === 0) {
            $this->p4->disconnect();
        }
        return self::HANDLER_HANDLED;
    }
}
function attempt($p4)
{
    try {
        $p4->run('counters');
        return 'no exception';
    } catch (P4_Exception $e) {
        return $e->getMessage();
    }
}
function after($p4)
{
    $p4->handler = null;
    $p4->set_break(null);
    ok($p4->connected(), 'P4 is still connected');
    $counters = $p4->run('counters');
    ok(count($p4->errors) === 0 && count($counters) >= 50, 'the next command works');
}

PHP;

runChild('disconnect() in an output handler', $common . <<<'PHP'
$handler = new DisconnectingHandler();
$handler->p4 = $p4;
$p4->handler = $handler;
ok(strpos(attempt($p4), "[P4.disconnect()] Can't disconnect while a command is running.") === 0,
    'disconnect() in an output handler raises P4_Exception');
after($p4);
PHP
);

runChild('disconnect() in a set_break callback', $common . <<<'PHP'
$calls = 0;
$p4->set_break(function () use ($p4, &$calls) {
    if ($calls++ === 0) {
        $p4->disconnect();
    }
    return true;
});
ok(strpos(attempt($p4), "[P4.disconnect()] Can't disconnect while a command is running.") === 0,
    'disconnect() in a set_break callback raises P4_Exception');
after($p4);
PHP
);

runChild('connect() in a set_break callback', $common . <<<'PHP'
$calls = 0;
$p4->set_break(function () use ($p4, &$calls) {
    if ($calls++ === 0) {
        $p4->connect();
    }
    return true;
});
ok(strpos(attempt($p4), "[P4.connect()] Can't connect while a command is running.") === 0,
    'connect() in a set_break callback raises P4_Exception');
after($p4);
PHP
);

stopTcpServer($server);
?>
--CLEAN--
<?php
require_once('teardown.inc');
?>
--EXPECT--
ok - disconnect() in an output handler raises P4_Exception
ok - P4 is still connected
ok - the next command works
ok - disconnect() in an output handler exits cleanly
ok - disconnect() in a set_break callback raises P4_Exception
ok - P4 is still connected
ok - the next command works
ok - disconnect() in a set_break callback exits cleanly
ok - connect() in a set_break callback raises P4_Exception
ok - P4 is still connected
ok - the next command works
ok - connect() in a set_break callback exits cleanly
