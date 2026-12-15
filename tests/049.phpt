--TEST--
P4::set_break() with a private method; a P4 object referenced from its own callbacks is collected
--ARGS--
-c tests/php.ini
--SKIPIF--
<?php
include_once 'helper.inc';
requireP4d();
?>
--FILE--
<?php
include 'connect.inc';
require_once 'break.inc';

$p4->exception_level = 1;

class Watch
{
    public $calls = 0;

    public function install($p4)
    {
        $p4->set_break(array($this, 'alive'));
    }

    private function alive()
    {
        $this->calls++;
        return true;
    }
}

class StaticWatch
{
    public static $calls = 0;

    public static function install($p4)
    {
        $p4->set_break('StaticWatch::alive');
    }

    private static function alive()
    {
        self::$calls++;
        return true;
    }
}

function attempt($p4)
{
    try {
        $p4->run('counters');
        return count($p4->errors) === 0;
    } catch (Throwable $e) {
        return false;
    }
}

$watch = new Watch();
$watch->install($p4);
ok(attempt($p4), 'a private method installed from its class runs the command');
ok($watch->calls > 0, 'the private method is called');
ok(attempt($p4), 'the next command runs too');
$p4->set_break(null);

StaticWatch::install($p4);
ok(attempt($p4), 'a private static method installed from its class runs the command');
ok(StaticWatch::$calls > 0, 'the private static method is called');
$p4->set_break(null);

$rejected = false;
try {
    $p4->set_break(array(new Watch(), 'alive'));
} catch (TypeError $e) {
    $rejected = true;
}
ok($rejected, 'a private method from outside its class is still rejected');

$p4->disconnect();

function cycleCollected($setup)
{
    $obj = new P4();
    $obj->ticket_file = TICKET_FILE;
    $obj->port = 'rsh:' . whichP4d() . ' -r ' . DEPOT_ROOT . ' -i';
    $obj->user = 'tester';
    $obj->password = SUPER_PASSWORD;
    $obj->connect();
    $obj->run('counters');
    $setup($obj);
    $ref = WeakReference::create($obj);
    unset($obj);
    gc_collect_cycles();
    return $ref->get() === null;
}

class BackRefHandler extends P4_OutputHandlerAbstract
{
    public $p4;
}

ok(cycleCollected(function ($obj) { }), 'a P4 object is collected');
ok(cycleCollected(function ($obj) { $obj->set_break(function () use ($obj) { return true; }); }),
    'a P4 object whose set_break closure uses it is collected');
ok(cycleCollected(function ($obj) { $h = new BackRefHandler(); $h->p4 = $obj; $obj->handler = $h; }),
    'a P4 object whose handler references it is collected');
ok(cycleCollected(function ($obj) { $obj->input = array($obj); }),
    'a P4 object whose input references it is collected');
?>
--CLEAN--
<?php
require_once('teardown.inc');
?>
--EXPECT--
ok - a private method installed from its class runs the command
ok - the private method is called
ok - the next command runs too
ok - a private static method installed from its class runs the command
ok - the private static method is called
ok - a private method from outside its class is still rejected
ok - a P4 object is collected
ok - a P4 object whose set_break closure uses it is collected
ok - a P4 object whose handler references it is collected
ok - a P4 object whose input references it is collected
