--TEST--
P4_MergeData::run_merge - reports the merge tool's exit status
--ARGS--
-c tests/php.ini
--SKIPIF--
<?php
include_once 'helper.inc';
requireP4d();
if (isWindows()
    && (preg_match('#\((\d{4})\.(\d+)[^)]* API\)#', P4::identify(), $m) !== 1
        || (int) $m[1] < 2026 || ((int) $m[1] == 2026 && (int) $m[2] < 2))) {
    die('Skip merge tool exit codes need P4API 2026.2 on Windows');
}
?>
--FILE--
<?php
include 'connect.inc';

function mergeTool($name, $status)
{
    if (isWindows()) {
        $tool = DEPOT_ROOT . DIRECTORY_SEPARATOR . $name . '.bat';
        file_put_contents($tool, "@exit /b $status\r\n");
    } else {
        $tool = DEPOT_ROOT . DIRECTORY_SEPARATOR . $name . '.sh';
        file_put_contents($tool, "#!/bin/sh\nexit $status\n");
        chmod($tool, 0755);
    }
    return $tool;
}

function scheduleResolves($p4, $files)
{
    foreach ($files as $file) {
        $path = CLIENT_ONE_ROOT . DIRECTORY_SEPARATOR . $file;
        file_put_contents($path, "First Line!\n");
        $p4->run_add($path);
        $p4->run_submit('-d', "Add $file", $path);
        $p4->run_edit($path);
        file_put_contents($path, "Second Line.\n", FILE_APPEND);
        $p4->run_submit('-d', "Edit $file", $path);
    }
    foreach ($files as $file) {
        $path = CLIENT_ONE_ROOT . DIRECTORY_SEPARATOR . $file;
        $p4->run_sync($path . '#1');
        $p4->run_edit($path);
        file_put_contents($path, "Different Line.\n", FILE_APPEND);
        $p4->run_sync($path);
    }
}

class MergeToolResolver extends P4_Resolver
{
    public $merged = null;

    public function resolve($mergeData)
    {
        $this->merged = $mergeData->run_merge();
        return 'at';
    }
}

function runMergeWith($port, $file, $tool)
{
    $p4 = new P4();
    $p4->port = $port;
    $p4->user = 'tester';
    $p4->password = SUPER_PASSWORD;
    $p4->client = CLIENT_ONE_NAME;
    $p4->connect();
    $p4->run_login(SUPER_PASSWORD);

    scheduleResolves($p4, array($file));

    putenv('P4MERGE=' . $tool);
    $resolver = new MergeToolResolver();
    $p4->run_resolve($resolver);
    putenv('P4MERGE');

    $p4->run_revert('//...');
    $p4->disconnect();
    return $resolver->merged;
}

$port = $p4->port;
$p4->disconnect();

var_dump(runMergeWith($port, 'merge-fails.txt', mergeTool('failing_merge', 1)));
var_dump(runMergeWith($port, 'merge-succeeds.txt', mergeTool('passing_merge', 0)));
?>
--CLEAN--
<?php
require_once('teardown.inc');
?>
--EXPECT--
bool(false)
bool(true)
