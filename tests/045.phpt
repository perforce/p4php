--TEST--
P4::input - hash, empty and sparse lists for prompts; a client fatal error reconnects; an empty SSO result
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

$p4->run('counter', 'marker', '42');
$p4->disconnect();

$common = <<<'PHP'
$p4 = childConnect();
$warnings = array();
set_error_handler(function ($no, $str) use (&$warnings) { $warnings[] = $str; return true; });
function marker($p4)
{
    $counters = $p4->run('counters');
    foreach ((array) $counters as $c) {
        if (is_array($c) && $c['counter'] === 'marker') {
            return $c['value'];
        }
    }
    return null;
}

PHP;

runChild('hash input to login', $common . <<<'PHP'
$p4->input = array('Password' => SUPER_PASSWORD);
$message = '';
try {
    $p4->run('login');
} catch (P4_Exception $e) {
    $message = $e->getMessage();
}
ok(strpos($message, 'No specdef available. Cannot convert hash to a Perforce form') !== false,
    'a hash for a prompt raises P4_Exception');
ok($p4->connected(), 'P4 is connected after the client fatal error');
ok(marker($p4) === '42', 'the next command works after the client fatal error');
ok(marker($p4) === '42', 'the command after that works too');
PHP
);

runChild('hash input at exception_level 0', $common . <<<'PHP'
$p4->exception_level = 0;
$p4->input = array('Password' => SUPER_PASSWORD);
$p4->run('login');
ok(count(preg_grep('/No specdef available/', $p4->errors)) === 1, 'the conversion error is in errors at exception_level 0');
ok(marker($p4) === '42' && count($p4->errors) === 0, 'the next command works at exception_level 0');
PHP
);

runChild('empty list input to login', $common . <<<'PHP'
$p4->exception_level = 0;
$p4->input = array();
$p4->run('login');
ok($warnings === array('P4::run() - Expected user input, found none. Missing call to P4::input?'),
    'an empty input list warns that no input was found');
ok(count($p4->errors) === 1, 'the login fails with one error');
ok(marker($p4) === '42', 'the next command works after an empty input list');
PHP
);

runChild('list input starting at index 1', $common . <<<'PHP'
$p4->input = array(1 => SUPER_PASSWORD);
$result = $p4->run('login');
ok(count($p4->errors) === 0 && isset($result[0]['User']), 'a list that starts at index 1 supplies the password');
PHP
);

runChild('short list input to passwd', $common . <<<'PHP'
$p4->exception_level = 0;
$p4->input = array(SUPER_PASSWORD);
$p4->run('passwd');
ok(count($warnings) > 0 && $warnings[0] === 'P4::run() - Expected user input, found none. Missing call to P4::input?',
    'running out of list input warns');
ok(count($p4->errors) === 1, 'the password change fails with one error');
ok(marker($p4) === '42', 'the next command works after a short input list');
PHP
);

runChild('list input memory', $common . <<<'PHP'
$form = $p4->format_client($p4->fetch_client());
for ($i = 0; $i < 5; $i++) {
    $p4->input = array($form);
    $p4->run('client', '-i');
}
$before = memory_get_usage();
for ($i = 0; $i < 40; $i++) {
    $p4->input = array($form);
    $p4->run('client', '-i');
}
$growth = memory_get_usage() - $before;
ok($growth < 40 * 32, 'list input does not leak');
PHP
);

runChild('empty SSO result', $common . <<<'PHP'
$p4->save_triggers(array('Triggers' => array('loginsso auth-check-sso auth pass')));
$p4->run_admin('restart');
$p4->disconnect();
$p4->connect();
$p4->exception_level = 0;
$p4->loginsso = true;
$p4->ssopassresult = array();
$p4->run('login');
ok(true, 'a login with an empty SSO result returns');
$p4->loginsso = false;
$p4->save_triggers(array('Triggers' => array()));
PHP
);
?>
--CLEAN--
<?php
require_once('teardown.inc');
?>
--EXPECT--
ok - a hash for a prompt raises P4_Exception
ok - P4 is connected after the client fatal error
ok - the next command works after the client fatal error
ok - the command after that works too
ok - hash input to login exits cleanly
ok - the conversion error is in errors at exception_level 0
ok - the next command works at exception_level 0
ok - hash input at exception_level 0 exits cleanly
ok - an empty input list warns that no input was found
ok - the login fails with one error
ok - the next command works after an empty input list
ok - empty list input to login exits cleanly
ok - a list that starts at index 1 supplies the password
ok - list input starting at index 1 exits cleanly
ok - running out of list input warns
ok - the password change fails with one error
ok - the next command works after a short input list
ok - short list input to passwd exits cleanly
ok - list input does not leak
ok - list input memory exits cleanly
ok - a login with an empty SSO result returns
ok - empty SSO result exits cleanly
