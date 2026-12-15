--TEST--
P4 - unset env()/get_evar() values, property types, rpc_retries range, unconvertible run() arguments, dynamic property names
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

$p4->run('counter', 'mark', '1');
$p4->disconnect();

runChild('env() of an unset variable', <<<'PHP'
putenv('P4PHP_TEST_UNSET_VARIABLE');
putenv('P4PHP_TEST_SET_VARIABLE=hello');
$p4 = new P4();
ok($p4->env('P4PHP_TEST_UNSET_VARIABLE') === null, 'env() of an unset variable returns null');
ok($p4->env('P4PHP_TEST_SET_VARIABLE') === 'hello', 'env() of a set variable returns its value');
PHP
);

runChild('get_evar() of an unset variable', <<<'PHP'
$p4 = new P4();
ok($p4->get_evar('p4php-test-unset') === null, 'get_evar() of an unset variable returns null');
$p4->set_evar('p4php-test-set', 'bar');
ok($p4->get_evar('p4php-test-set') === 'bar', 'get_evar() of a set variable returns its value');
PHP
);

runChild('ticket_file types', <<<'PHP'
putenv('P4PHP_TEST_UNSET_VARIABLE');
$p4 = new P4();
$p4->ticket_file = 'tickets.txt';
foreach (array('getenv() of an unset variable' => getenv('P4PHP_TEST_UNSET_VARIABLE'), 'an int' => 5, 'null' => null) as $label => $value) {
    $message = '';
    try {
        $p4->ticket_file = $value;
    } catch (TypeError $e) {
        $message = $e->getMessage();
    }
    ok($message === 'P4::$ticket_file must be of type string, ' . get_debug_type($value) . ' given',
        "a ticket_file of $label raises TypeError");
}
ok($p4->ticket_file === 'tickets.txt', 'a rejected ticket_file leaves the old value');
PHP
);

runChild('api_level types', <<<'PHP'
$p4 = new P4();
$p4->api_level = 79;
ok($p4->api_level === 79, 'an int api_level is set');
$p4->api_level = '80';
ok($p4->api_level === 80, 'a numeric string api_level is set');
foreach (array('a non-numeric string' => 'abc', 'null' => null, 'a float string' => '1.5') as $label => $value) {
    $message = '';
    try {
        $p4->api_level = $value;
    } catch (TypeError $e) {
        $message = $e->getMessage();
    }
    ok($message === 'P4::$api_level must be of type int, ' . get_debug_type($value) . ' given',
        "an api_level of $label raises TypeError");
}
$message = '';
try {
    $p4->api_level = 2147483648;
} catch (Error $e) {
    $message = $e->getMessage();
}
ok($message !== '', 'an api_level above the int range is rejected');
ok($p4->api_level === 80, 'a rejected api_level leaves the old value');
PHP
);

runChild('rpc_retries range', <<<'PHP'
$p4 = new P4();
$supported = p4ApiAtLeast(2026, 2);
foreach (array(2147483648, 4294967297) as $value) {
    $message = '';
    try {
        $p4->rpc_retries = $value;
    } catch (P4_Exception $e) {
        $message = $e->getMessage();
    }
    $expected = $supported ? '[P4.rpc_retries] rpc_retries is too large.'
                           : '[P4.rpc_retries] rpc_retries requires P4API 2026.2 or later.';
    ok($message === $expected, "rpc_retries = $value is rejected");
}
$message = '';
try {
    $p4->rpc_retries = 2.5;
} catch (Throwable $e) {
    $message = $e->getMessage();
}
ok($message === ($supported ? 'P4::$rpc_retries must be of type int, float given'
                            : '[P4.rpc_retries] rpc_retries requires P4API 2026.2 or later.'),
    'a fractional rpc_retries is rejected');
$message = '';
try {
    $p4->rpc_retries = '5abc';
} catch (Throwable $e) {
    $message = $e->getMessage();
}
ok($message === ($supported ? 'P4::$rpc_retries must be of type int, string given'
                            : '[P4.rpc_retries] rpc_retries requires P4API 2026.2 or later.'),
    'a non-numeric rpc_retries string is rejected');
if ($supported) {
    $p4->rpc_retries = 2147483647;
    ok($p4->rpc_retries === 2147483647, 'the largest rpc_retries is accepted');
} else {
    ok(true, 'the largest rpc_retries is accepted');
}
PHP
);

runChild('an unconvertible run() argument', <<<'PHP'
$p4 = childConnect();
$message = '';
try {
    $p4->run('counter', 'mark', new stdClass);
} catch (Error $e) {
    $message = $e->getMessage();
}
ok($message === 'Object of class stdClass could not be converted to string', 'run() with an object argument raises Error');
ok($p4->run('counter', 'mark')[0]['value'] === '1', 'the command did not run');
PHP
);

runChild('dynamic property names', <<<'PHP'
$p4 = new P4();
@$p4->customfield = 1;
@$p4->customXYZ = 2;
$props = array_keys(get_object_vars($p4));
sort($props);
ok($props === array('customXYZ', 'customfield'), 'dynamic property names are kept whole');
ok(@$p4->customfield === 1 && @$p4->customXYZ === 2, 'dynamic properties read back');
PHP
);
?>
--CLEAN--
<?php
require_once('teardown.inc');
?>
--EXPECT--
ok - env() of an unset variable returns null
ok - env() of a set variable returns its value
ok - env() of an unset variable exits cleanly
ok - get_evar() of an unset variable returns null
ok - get_evar() of a set variable returns its value
ok - get_evar() of an unset variable exits cleanly
ok - a ticket_file of getenv() of an unset variable raises TypeError
ok - a ticket_file of an int raises TypeError
ok - a ticket_file of null raises TypeError
ok - a rejected ticket_file leaves the old value
ok - ticket_file types exits cleanly
ok - an int api_level is set
ok - a numeric string api_level is set
ok - an api_level of a non-numeric string raises TypeError
ok - an api_level of null raises TypeError
ok - an api_level of a float string raises TypeError
ok - an api_level above the int range is rejected
ok - a rejected api_level leaves the old value
ok - api_level types exits cleanly
ok - rpc_retries = 2147483648 is rejected
ok - rpc_retries = 4294967297 is rejected
ok - a fractional rpc_retries is rejected
ok - a non-numeric rpc_retries string is rejected
ok - the largest rpc_retries is accepted
ok - rpc_retries range exits cleanly
ok - run() with an object argument raises Error
ok - the command did not run
ok - an unconvertible run() argument exits cleanly
ok - dynamic property names are kept whole
ok - dynamic properties read back
ok - dynamic property names exits cleanly
