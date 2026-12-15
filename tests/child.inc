<?php

require_once 'helper.inc';
require_once 'break.inc';

function childConnect($port = null)
{
    $p4 = new P4();
    $p4->ticket_file = TICKET_FILE;
    $p4->port = $port === null ? 'rsh:' . whichP4d() . ' -r ' . DEPOT_ROOT . ' -i' : $port;
    $p4->user = 'tester';
    $p4->password = SUPER_PASSWORD;
    $p4->client = CLIENT_ONE_NAME;
    $p4->tagged = true;
    $p4->connect();
    return $p4;
}

function runChild($label, $code)
{
    static $count = 0;
    $count++;

    $script = DEPOT_ROOT . DIRECTORY_SEPARATOR . 'child' . $count . '.php';
    file_put_contents($script,
        "<?php\n"
        . 'chdir(' . var_export(getcwd(), true) . ");\n"
        . 'require_once ' . var_export(__DIR__ . DIRECTORY_SEPARATOR . 'child.inc', true) . ";\n"
        . $code);

    $cmd = array(
        PHP_BINARY, '-n',
        '-d', 'extension=' . perforceExtensionPath(),
        '-d', 'display_errors=stdout',
        '-d', 'error_reporting=-1',
        $script
    );
    $desc = array(
        0 => array('file', isWindows() ? 'NUL' : '/dev/null', 'r'),
        1 => array('pipe', 'w'),
        2 => array('file', isWindows() ? 'NUL' : '/dev/null', 'a')
    );

    $proc = proc_open($cmd, $desc, $pipes, null, null, array('bypass_shell' => true));
    $output = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    do {
        $status = proc_get_status($proc);
        if ($status['running']) {
            usleep(10000);
        }
    } while ($status['running']);
    proc_close($proc);

    echo $output;
    $clean = !$status['signaled'] && $status['exitcode'] === 0;
    echo ($clean ? 'ok' : 'not ok') . ' - ' . $label . ' exits cleanly'
        . ($clean ? '' : ' (' . ($status['signaled'] ? 'signal ' . $status['termsig'] : 'exit ' . $status['exitcode']) . ')')
        . "\n";
}
