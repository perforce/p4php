--TEST--
P4_Resolver - P4_MergeData after its resolve, MergeData lifetime, action resolve with a resolver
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
class KeepResolver extends P4_Resolver
{
    public $mergeData;
    public $refs = array();
    public $calls = 0;
    public $insidePath = '';

    public function resolve($mergeData)
    {
        $this->calls++;
        $this->mergeData = $mergeData;
        $this->refs[] = WeakReference::create($mergeData);
        $this->insidePath = $mergeData->your_path;
        return 'at';
    }
}
function conflicts($p4, $dir, $count)
{
    $root = CLIENT_ONE_ROOT . DIRECTORY_SEPARATOR . $dir;
    @mkdir($root, 0777, true);
    $files = array();
    for ($i = 0; $i < $count; $i++) {
        $files[] = $f = $root . DIRECTORY_SEPARATOR . "f$i.txt";
        file_put_contents($f, "base\n");
    }
    $p4->run('add', ...$files);
    $p4->run('submit', '-d', "$dir base");
    $p4->run('edit', ...$files);
    foreach ($files as $f) {
        file_put_contents($f, "theirs\n");
    }
    $p4->run('submit', '-d', "$dir theirs");
    $p4->run('sync', '-f', "$root/...#1");
    $p4->run('edit', ...$files);
    foreach ($files as $f) {
        file_put_contents($f, "yours\n");
    }
    $p4->run('sync', "$root/...");
}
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

runChild('P4_MergeData after its resolve', $common . <<<'PHP'
conflicts($p4, 'kept', 1);
$resolver = new KeepResolver();
$p4->run_resolve($resolver);
$md = $resolver->mergeData;
ok($resolver->calls === 1 && $resolver->insidePath !== '', 'the paths are readable during the resolve');
ok($md->merge_hint === 'at' || $md->merge_hint === 'e' || $md->merge_hint === 'am', 'merge_hint is readable after the resolve');
ok(strpos($md->your_name, '/kept/f0.txt') !== false, 'your_name is readable after the resolve');
foreach (array('your_path', 'their_path', 'base_path', 'result_path') as $name) {
    ok(message(function () use ($md, $name) { return $md->$name; }) === 'P4_MergeData is only valid during its resolve',
        "$name after the resolve raises P4_Exception");
}
ok(message(function () use ($md) { return $md->run_merge(); }) === 'P4_MergeData is only valid during its resolve',
    'run_merge() after the resolve raises P4_Exception');
PHP
);

runChild('P4_MergeData lifetime', $common . <<<'PHP'
conflicts($p4, 'many', 20);
$resolver = new KeepResolver();
$p4->run_resolve($resolver);
$resolver->mergeData = null;
$md = null;
gc_collect_cycles();
$alive = 0;
foreach ($resolver->refs as $ref) {
    if ($ref->get() !== null) {
        $alive++;
    }
}
ok($resolver->calls === 20 && $alive === 0, 'no P4_MergeData outlives its resolve');
PHP
);

runChild('action resolve with a resolver', $common . <<<'PHP'
$root = CLIENT_ONE_ROOT . DIRECTORY_SEPARATOR . 'filetype';
@mkdir($root . DIRECTORY_SEPARATOR . 'a', 0777, true);
$f = $root . DIRECTORY_SEPARATOR . 'a' . DIRECTORY_SEPARATOR . 'f.txt';
file_put_contents($f, "x\n");
$p4->run('add', '-t', 'text', $f);
$p4->run('submit', '-d', 'filetype base');
$p4->run('integ', "$root/a/...", "$root/b/...");
$p4->run('submit', '-d', 'filetype branch');
$p4->run('edit', '-t', 'text+x', $f);
$p4->run('submit', '-d', 'filetype change');
$p4->run('integ', "$root/a/...", "$root/b/...");
$resolver = new KeepResolver();
$message = message(function () use ($p4, $resolver) { return $p4->run_resolve($resolver); });
ok($message === 'P4::resolve() - Action resolve is not supported in this version of p4-php.',
    'an action resolve with a resolver raises P4_Exception');
ok($resolver->calls === 0, 'the resolver is not called');
ok(count($p4->run('counters')) >= 0 && count($p4->errors) === 0, 'the next command works');
PHP
);
?>
--CLEAN--
<?php
require_once('teardown.inc');
?>
--EXPECT--
ok - the paths are readable during the resolve
ok - merge_hint is readable after the resolve
ok - your_name is readable after the resolve
ok - your_path after the resolve raises P4_Exception
ok - their_path after the resolve raises P4_Exception
ok - base_path after the resolve raises P4_Exception
ok - result_path after the resolve raises P4_Exception
ok - run_merge() after the resolve raises P4_Exception
ok - P4_MergeData after its resolve exits cleanly
ok - no P4_MergeData outlives its resolve
ok - P4_MergeData lifetime exits cleanly
ok - an action resolve with a resolver raises P4_Exception
ok - the resolver is not called
ok - the next command works
ok - action resolve with a resolver exits cleanly
