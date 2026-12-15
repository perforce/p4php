--TEST--
P4::run_password() - caller's password strings survive the command and can be reused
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

$common = <<<'PHP'
function churn()
{
    $junk = array();
    for ($i = 0; $i < 20000; $i++) {
        $junk[] = str_repeat(chr(65 + $i % 26), 1 + $i % 40);
    }
    return count($junk);
}
function check($label, $value, $expected)
{
    echo ($value === $expected ? 'ok' : 'not ok') . ' - ' . $label . "\n";
}

PHP;

runChild('change password with old and new', $common . <<<'PHP'
$p4 = childConnect();
$old = implode('', array('P4PHP!', 'Super1'));
$new = implode('', array('P4PHP!', 'Changed', (string) 53));
$p4->run_password($old, $new);
churn();
check('old password intact', $old, SUPER_PASSWORD);
check('new password intact', $new, 'P4PHP!Changed53');
$p4->password = $new;
$p4->run_login($new);
$login = $p4->run('login', '-s');
check('login with new password', $login[0]['User'], 'tester');
$p4->run_password($new, $old);
churn();
check('new password intact after restore', $new, 'P4PHP!Changed53');
$p4->password = $old;
$p4->run_login($old);
$login = $p4->run('login', '-s');
check('login with restored password', $login[0]['User'], 'tester');
$p4->disconnect();
PHP
);

runChild('set first password', $common . <<<'PHP'
$root = DEPOT_ROOT . DIRECTORY_SEPARATOR . 'pwroot';
if (!is_dir($root)) {
    mkdir($root);
}
$p4 = new P4();
$p4->ticket_file = TICKET_FILE;
$p4->port = 'rsh:' . whichP4d() . ' -r ' . $root . ' -i';
$p4->user = 'pwuser';
$p4->connect();
$pw = implode('', array('P4PHP!', 'First', (string) 53));
$p4->run_password('', $pw);
churn();
check('password intact', $pw, 'P4PHP!First53');
$p4->password = $pw;
$p4->run_login($pw);
$login = $p4->run('login', '-s');
check('login with first password', $login[0]['User'], 'pwuser');
$p4->run_password($pw, $pw . 'x');
churn();
check('password intact after second change', $pw, 'P4PHP!First53');
$p4->disconnect();
PHP
);
?>
--CLEAN--
<?php
require_once('teardown.inc');
?>
--EXPECT--
ok - old password intact
ok - new password intact
ok - login with new password
ok - new password intact after restore
ok - login with restored password
ok - change password with old and new exits cleanly
ok - password intact
ok - login with first password
ok - password intact after second change
ok - set first password exits cleanly
