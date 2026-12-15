--TEST--
Messages that contain % are reported verbatim (run() arguments, format_spec types, method names, resolver replies)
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
$p4 = childConnect();
function message($fn)
{
    try {
        $fn();
        return 'no exception';
    } catch (P4_Exception $e) {
        return $e->getMessage();
    }
}

PHP;

runChild('a run() argument with %s', $common . <<<'PHP'
$path = '//depot/a/x' . str_repeat('%s', 8);
$message = message(function () use ($p4, $path) { $p4->run('files', $path); });
ok(strpos($message, '( "p4 files ' . $path . '" )') !== false, 'the command line keeps its %s');
ok(strpos($message, $path . ' - no such file(s).') !== false, 'the server warning keeps its %s');
PHP
);

runChild('a submit description with %', $common . <<<'PHP'
$message = message(function () use ($p4) { $p4->run('submit', '-d', 'cut CPU use by 50% so far'); });
ok(strpos($message, '( "p4 submit -d cut CPU use by 50% so far" )') !== false, 'the description is reported verbatim');
PHP
);

runChild('a format_spec type with %s', $common . <<<'PHP'
$p4->exception_level = 1;
$type = str_repeat('%s', 8);
$message = message(function () use ($p4, $type) { $p4->format_spec($type, array('Client' => 'x')); });
ok($message === '[P4.format_spec()] No spec definition for ' . $type . ' objects.', 'the spec type is reported verbatim');
PHP
);

runChild('a method name with %s', $common . <<<'PHP'
ini_set('display_errors', '0');
$name = 'nosuch' . str_repeat('%s', 8);
register_shutdown_function(function () use ($name) {
    $error = error_get_last();
    ok($error !== null && $error['message'] === 'Call to undefined method P4::' . $name . '()',
        'the undefined method name is reported verbatim');
    exit(0);
});
$p4->{$name}();
PHP
);

runChild('a resolver reply with %s', $common . <<<'PHP'
class PercentResolver extends P4_Resolver
{
    public function resolve($mergeData)
    {
        return str_repeat('%s', 12);
    }
}
$root = CLIENT_ONE_ROOT . DIRECTORY_SEPARATOR . 'percent';
@mkdir($root, 0777, true);
$f = $root . DIRECTORY_SEPARATOR . 'f.txt';
file_put_contents($f, "base\n");
$p4->run('add', $f);
$p4->run('submit', '-d', 'percent base', "$root/...");
$p4->run('edit', $f);
file_put_contents($f, "theirs\n");
$p4->run('submit', '-d', 'percent theirs', "$root/...");
$p4->run('sync', '-f', "$f#1");
$p4->run('edit', $f);
file_put_contents($f, "yours\n");
$p4->run('sync', $f);
$warnings = array();
set_error_handler(function ($no, $str) use (&$warnings) { $warnings[] = $str; return true; });
$p4->run_resolve(new PercentResolver());
restore_error_handler();
ok(in_array("[P4::Resolve] Illegal response : '" . str_repeat('%s', 12) . "', skipping resolve", $warnings, true),
    'the resolver reply is reported verbatim');
$p4->run('revert', $f);
PHP
);
?>
--CLEAN--
<?php
require_once('teardown.inc');
?>
--EXPECT--
ok - the command line keeps its %s
ok - the server warning keeps its %s
ok - a run() argument with %s exits cleanly
ok - the description is reported verbatim
ok - a submit description with % exits cleanly
ok - the spec type is reported verbatim
ok - a format_spec type with %s exits cleanly
ok - the undefined method name is reported verbatim
ok - a method name with %s exits cleanly
ok - the resolver reply is reported verbatim
ok - a resolver reply with %s exits cleanly
