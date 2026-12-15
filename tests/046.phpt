--TEST--
P4::save_<spec>, format_spec() - non-string spec values, sparse lists, bad field names, unknown spec types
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
$p4->client = CLIENT_ONE_NAME;
$client = $p4->fetch_client();
$client['View'] = array(
    '//depot/a/... //' . CLIENT_ONE_NAME . '/a/...',
    '//depot/b/... //' . CLIENT_ONE_NAME . '/b/...',
    '//depot/c/... //' . CLIENT_ONE_NAME . '/c/...'
);
$client['Description'] = "original\n";
$p4->save_client($client);
$p4->disconnect();

$common = <<<'PHP'
$p4 = childConnect();
$warnings = array();
set_error_handler(function ($no, $str) use (&$warnings) { $warnings[] = $str; return true; });
function views($p4)
{
    $c = $p4->fetch_client();
    $out = array();
    foreach ($c['View'] as $line) {
        $out[] = substr($line, 0, strpos($line, ' '));
    }
    return implode(',', $out);
}
function saveClient($p4, $client)
{
    try {
        $p4->save_client($client);
        return '';
    } catch (P4_Exception $e) {
        return $e->getMessage();
    }
}

PHP;

runChild('scalar spec values', $common . <<<'PHP'
foreach (array(array(12345, '12345'), array(1.5, '1.5'), array(true, '1')) as $case) {
    $c = $p4->fetch_client();
    $c['Description'] = $case[0];
    saveClient($p4, $c);
    $after = $p4->fetch_client();
    ok(trim($after['Description']) === $case[1], 'a ' . gettype($case[0]) . ' Description is saved as ' . $case[1]);
}
$c = $p4->fetch_client();
$c['Description'] = "restored\n";
$c['Options'] = null;
saveClient($p4, $c);
$after = $p4->fetch_client();
ok(trim($after['Description']) === 'restored' && isset($after['Options']), 'a null field is left out of the form');
ok($warnings === array(), 'scalar values give no warnings');
PHP
);

runChild('group limits as integers', $common . <<<'PHP'
$g = $p4->fetch_group('limited');
$g['Users'] = array('tester');
$g['MaxResults'] = 100;
$g['MaxScanRows'] = 200;
$g['MaxLockTime'] = 300;
$g['Timeout'] = 4000;
$p4->save_group($g);
$after = $p4->fetch_group('limited');
ok($after['MaxResults'] === '100' && $after['MaxScanRows'] === '200'
    && $after['MaxLockTime'] === '300' && $after['Timeout'] === '4000',
    'integer group limits are saved');
$p4->run('group', '-d', 'limited');
PHP
);

runChild('a non-string list entry', $common . <<<'PHP'
$c = $p4->fetch_client();
$c['View'][1] = 42;
$message = saveClient($p4, $c);
ok(strpos($message, "Wrong number of words for field 'View'") !== false, 'a bad list entry is rejected by the server');
ok(views($p4) === '//depot/a/...,//depot/b/...,//depot/c/...', 'a rejected form leaves the View unchanged');
PHP
);

runChild('an unset list entry', $common . <<<'PHP'
$c = $p4->fetch_client();
unset($c['View'][0]);
saveClient($p4, $c);
ok(views($p4) === '//depot/b/...,//depot/c/...', 'a list without index 0 is saved in order');
$c = $p4->fetch_client();
$c['View'] = array_filter($c['View'], function ($l) { return strpos($l, '/b/') === false; });
$c['View'][] = '//depot/a/... //' . CLIENT_ONE_NAME . '/a/...';
saveClient($p4, $c);
ok(views($p4) === '//depot/c/...,//depot/a/...', 'a filtered list is saved without gaps');
PHP
);

runChild('an integer field name', $common . <<<'PHP'
$p4->input = array('Change' => 'new', 'Description' => "x\n", 0 => 'junk');
$message = '';
try {
    $p4->run('change', '-i');
} catch (P4_Exception $e) {
    $message = $e->getMessage();
}
ok(strpos($message, 'Spec field names must be strings') !== false, 'an integer field name raises P4_Exception');
ok(count($p4->run('changes')) === 0, 'no change was created');
ok($p4->connected() && $p4->run('counter', 'marker')[0]['value'] === '42', 'the next command works');
PHP
);

runChild('values that cannot be converted', $common . <<<'PHP'
$c = $p4->fetch_client();
$c['View'][1] = array('//depot/x/... //x/...');
$message = saveClient($p4, $c);
ok(strpos($message, 'Cannot convert spec field View to a string') !== false, 'a nested array raises P4_Exception');
$c = $p4->fetch_client();
$c['Description'] = new stdClass;
$message = saveClient($p4, $c);
ok(strpos($message, 'Cannot convert spec field Description to a string') !== false, 'an object raises P4_Exception');
ok(views($p4) === '//depot/c/...,//depot/a/...' && trim($p4->fetch_client()['Description']) === 'restored',
    'nothing was saved');
$p4->exception_level = 0;
$c['Description'] = new stdClass;
ok($p4->format_spec('client', $c) === null, 'format_spec returns null for an object at exception_level 0');
PHP
);

runChild('format_spec with an unknown spec type', <<<'PHP'
$p4 = new P4();
$p4->exception_level = 0;
ok($p4->format_spec('nosuchtype', array('Client' => 'x')) === null, 'an unknown spec type returns null at exception_level 0');
$p4->exception_level = 1;
$message = '';
try {
    $p4->format_spec('clinet', array('Client' => 'x'));
} catch (P4_Exception $e) {
    $message = $e->getMessage();
}
ok($message === '[P4.format_spec()] No spec definition for clinet objects.', 'an unknown spec type raises P4_Exception');
$message = '';
try {
    $p4->format_nosuchtype(array('Client' => 'x'));
} catch (P4_Exception $e) {
    $message = $e->getMessage();
}
ok($message === '[P4.format_spec()] No spec definition for nosuchtype objects.', 'format_<unknown type> raises P4_Exception');
ok(strpos($p4->format_spec('client', array('Client' => 'x')), "Client:\tx") !== false, 'a known spec type still formats');
PHP
);
?>
--CLEAN--
<?php
require_once('teardown.inc');
?>
--EXPECT--
ok - a integer Description is saved as 12345
ok - a double Description is saved as 1.5
ok - a boolean Description is saved as 1
ok - a null field is left out of the form
ok - scalar values give no warnings
ok - scalar spec values exits cleanly
ok - integer group limits are saved
ok - group limits as integers exits cleanly
ok - a bad list entry is rejected by the server
ok - a rejected form leaves the View unchanged
ok - a non-string list entry exits cleanly
ok - a list without index 0 is saved in order
ok - a filtered list is saved without gaps
ok - an unset list entry exits cleanly
ok - an integer field name raises P4_Exception
ok - no change was created
ok - the next command works
ok - an integer field name exits cleanly
ok - a nested array raises P4_Exception
ok - an object raises P4_Exception
ok - nothing was saved
ok - format_spec returns null for an object at exception_level 0
ok - values that cannot be converted exits cleanly
ok - an unknown spec type returns null at exception_level 0
ok - an unknown spec type raises P4_Exception
ok - format_<unknown type> raises P4_Exception
ok - a known spec type still formats
ok - format_spec with an unknown spec type exits cleanly
