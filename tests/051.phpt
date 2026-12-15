--TEST--
P4_Map::join() argument types; join() and reverse() memory
--ARGS--
-c tests/php.ini
--SKIPIF--
<?php
include_once 'helper.inc';
if (!function_exists('proc_open')) {
    die('Skip proc_open is disabled');
}
if (!function_exists('getrusage')) {
    die('Skip getrusage is not available');
}
?>
--FILE--
<?php
require_once 'child.inc';

if (!file_exists(DEPOT_ROOT)) {
    mkdir(DEPOT_ROOT);
}

runChild('join() argument types', <<<'PHP'
class UnbuiltMap extends P4_Map
{
    public function __construct()
    {
    }
}
$map = new P4_Map(array('//a/... //b/...'));
foreach (array('a string' => 'x', 'a stdClass' => new stdClass, 'a P4' => new P4) as $label => $value) {
    $message = '';
    try {
        P4_Map::join($map, $value);
    } catch (TypeError $e) {
        $message = $e->getMessage();
    }
    ok(strpos($message, 'P4_Map::join(): Argument #2') === 0 && strpos($message, 'must be of type P4_Map') !== false,
        "join() with $label raises TypeError");
}
$message = '';
try {
    P4_Map::join(new UnbuiltMap(), $map);
} catch (P4_Exception $e) {
    $message = $e->getMessage();
}
ok($message !== '', 'join() with an unconstructed P4_Map subclass raises P4_Exception');
$joined = P4_Map::join($map, new P4_Map(array('//b/... //c/...')));
ok($joined->as_array() === array('//a/... //c/...'), 'join() of two maps still works');
PHP
);

runChild('join() and reverse() memory', <<<'PHP'
$a = new P4_Map(array('//a/... //b/...'));
$b = new P4_Map(array('//b/... //c/...'));
$calls = array(
    'join' => function () use ($a, $b) { return P4_Map::join($a, $b); },
    'reverse' => function () use ($a) { return $a->reverse(); }
);
foreach ($calls as $name => $fn) {
    for ($i = 0; $i < 2000; $i++) {
        $fn();
    }
    $before = getrusage()['ru_maxrss'];
    for ($i = 0; $i < 40000; $i++) {
        $fn();
    }
    $growth = getrusage()['ru_maxrss'] - $before;
    if (PHP_OS_FAMILY !== 'Darwin') {
        $growth *= 1024;
    }
    ok($growth < 40000 * 32, "$name() does not leak");
}
PHP
);
?>
--CLEAN--
<?php
require_once('teardown.inc');
?>
--EXPECT--
ok - join() with a string raises TypeError
ok - join() with a stdClass raises TypeError
ok - join() with a P4 raises TypeError
ok - join() with an unconstructed P4_Map subclass raises P4_Exception
ok - join() of two maps still works
ok - join() argument types exits cleanly
ok - join() does not leak
ok - reverse() does not leak
ok - join() and reverse() memory exits cleanly
