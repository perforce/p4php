--TEST--
Test harness - tests use their own tickets and P4ENVIRO files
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

function check($condition, $label)
{
    echo ($condition ? 'ok' : 'not ok') . ' - ' . $label . "\n";
}

check(defined('TICKET_FILE') && $p4->ticket_file === TICKET_FILE, 'the test uses its own tickets file');
check(defined('TICKET_FILE') && is_file(TICKET_FILE), 'the login wrote the test tickets file');
check(defined('TICKET_FILE') && getenv('P4TICKETS') === TICKET_FILE, 'processes the test starts get the same tickets file');
check(defined('ENVIRO_FILE') && getenv('P4ENVIRO') === ENVIRO_FILE, 'the test uses its own P4ENVIRO file');

$p4->disconnect();
?>
--CLEAN--
<?php
require_once('teardown.inc');
?>
--EXPECT--
ok - the test uses its own tickets file
ok - the login wrote the test tickets file
ok - processes the test starts get the same tickets file
ok - the test uses its own P4ENVIRO file
