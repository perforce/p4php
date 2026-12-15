<?php

require_once 'helper.inc';

function freePort()
{
    $sock = @stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
    if (!$sock) {
        return false;
    }
    $name = stream_socket_get_name($sock, false);
    fclose($sock);
    return (int) substr($name, strrpos($name, ':') + 1);
}

function startTcpServer($port)
{
    $null = isWindows() ? 'NUL' : '/dev/null';
    $desc = array(
        0 => array('file', $null, 'r'),
        1 => array('file', $null, 'a'),
        2 => array('file', $null, 'a')
    );

    $cmd = escapeshellarg(whichP4d())
         . ' -r ' . escapeshellarg(DEPOT_ROOT)
         . ' -L ' . escapeshellarg(DEPOT_ROOT . DIRECTORY_SEPARATOR . 'log')
         . ' -p 127.0.0.1:' . $port;

    if (isWindows()) {
        $proc = proc_open($cmd, $desc, $pipes, null, null, array('bypass_shell' => true));
    } else {
        $proc = proc_open('exec ' . $cmd, $desc, $pipes);
    }

    $GLOBALS['tcpServerPorts'][(int) $proc] = $port;
    register_shutdown_function('stopTcpServer', $proc);

    return $proc;
}

function killProcessTree($proc)
{
    $status = proc_get_status($proc);
    if (!$status['running']) {
        return;
    }
    if (isWindows()) {
        exec('taskkill /F /T /PID ' . (int) $status['pid'] . ' > NUL 2>&1');
    } else {
        exec('pkill -9 -P ' . (int) $status['pid']);
        proc_terminate($proc, 9);
    }
}

function waitForPortClosed($port)
{
    $deadline = microtime(true) + 15;
    while (microtime(true) < $deadline) {
        $sock = @stream_socket_client('tcp://127.0.0.1:' . $port, $errno, $errstr, 1);
        if (!$sock) {
            return true;
        }
        fclose($sock);
        usleep(100000);
    }
    return false;
}

function stopTcpServer($proc)
{
    if (!is_resource($proc)) {
        return;
    }
    $id = (int) $proc;
    killProcessTree($proc);
    @proc_close($proc);
    if (isset($GLOBALS['tcpServerPorts'][$id])) {
        waitForPortClosed($GLOBALS['tcpServerPorts'][$id]);
        unset($GLOBALS['tcpServerPorts'][$id]);
    }
}

function connectTcp($port)
{
    $p4 = new P4();
    $p4->ticket_file = TICKET_FILE;
    $p4->port = '127.0.0.1:' . $port;
    $p4->user = 'tester';
    $p4->password = SUPER_PASSWORD;
    $p4->tagged = true;
    $p4->exception_level = 0;

    $deadline = microtime(true) + 15;
    while (true) {
        $p4->connect();
        if ($p4->connected() && count($p4->errors) == 0) {
            break;
        }
        if (microtime(true) > $deadline) {
            die('Cannot connect to the test server. Aborting!');
        }
        usleep(250000);
    }

    $p4->run_login(SUPER_PASSWORD);
    $p4->exception_level = 2;
    return $p4;
}

function slowCommandTrigger($p4, $command, $seconds)
{
    $sleep = isWindows()
        ? sprintf('cmd /c cd \\ && ping -n %d 127.0.0.1 > NUL', $seconds + 1)
        : sprintf('sleep %d', $seconds);

    $triggers = $p4->fetch_triggers();
    $triggers['Triggers'] = array(sprintf('slow command pre-user-%s "%s"', $command, $sleep));
    $p4->input = $triggers;
    $p4->run('triggers', '-i');

    $p4->disconnect();
    $p4->connect();
}

function clearTriggers($p4)
{
    $triggers = $p4->fetch_triggers();
    $triggers['Triggers'] = array();
    $p4->input = $triggers;
    $p4->run('triggers', '-i');
    $p4->disconnect();
    $p4->connect();
}

function p4ApiAtLeast($year, $release)
{
    if (preg_match('#\((\d{4})\.(\d+)[^)]* API\)#', P4::identify(), $m) !== 1) {
        return false;
    }
    return (int) $m[1] > $year || ((int) $m[1] == $year && (int) $m[2] >= $release);
}

function commandStarts($command)
{
    $log = @file_get_contents(DEPOT_ROOT . DIRECTORY_SEPARATOR . 'log');
    if ($log === false) {
        return 0;
    }
    return preg_match_all("/'user-" . preg_quote($command, '/') . "[ ']/", $log);
}

function perforceExtensionPath()
{
    $name = isWindows() ? 'php_perforce.dll' : 'perforce.' . PHP_SHLIB_SUFFIX;
    foreach (array(ini_get('extension_dir'), dirname(PHP_BINARY)) as $dir) {
        if ($dir !== '' && $dir !== false && is_file($dir . DIRECTORY_SEPARATOR . $name)) {
            return realpath($dir . DIRECTORY_SEPARATOR . $name);
        }
    }
    die('Cannot find the perforce extension for the slot holder. Aborting!');
}

function startSlotHolder($port, $password)
{
    $script = DEPOT_ROOT . DIRECTORY_SEPARATOR . 'holder.php';

    file_put_contents($script,
        '<?php $p4 = new P4();'
        . ' $p4->ticket_file = ' . var_export(TICKET_FILE, true) . ';'
        . ' $p4->port = "127.0.0.1:' . $port . '";'
        . ' $p4->user = "tester";'
        . ' $p4->password = "' . $password . '";'
        . ' $p4->exception_level = 0;'
        . ' $p4->connect();'
        . ' $p4->run_login("' . $password . '");'
        . ' $p4->run("counters");'
        . ' $p4->disconnect();');

    $cmd = escapeshellarg(PHP_BINARY)
         . ' -n -d extension=' . escapeshellarg(perforceExtensionPath())
         . ' ' . escapeshellarg($script);

    $null = isWindows() ? 'NUL' : '/dev/null';
    $desc = array(
        0 => array('file', $null, 'r'),
        1 => array('file', $null, 'a'),
        2 => array('file', $null, 'a')
    );

    $before = commandStarts('counters');

    if (isWindows()) {
        $proc = proc_open($cmd, $desc, $pipes, null, null, array('bypass_shell' => true));
    } else {
        $proc = proc_open('exec ' . $cmd, $desc, $pipes);
    }
    register_shutdown_function('stopTcpServer', $proc);

    $deadline = microtime(true) + 20;
    while (microtime(true) < $deadline) {
        if (commandStarts('counters') > $before) {
            return $proc;
        }
        usleep(100000);
    }

    die('The rate limit slot holder never started. Aborting!');
}

function waitForRateLimit($p4)
{
    $saved = $p4->rpc_retries;
    $p4->rpc_retries = 0;
    $level = $p4->exception_level;
    $p4->exception_level = 0;

    $limited = false;
    $deadline = microtime(true) + 20;
    while (microtime(true) < $deadline) {
        $p4->run('changes', '-m1');
        foreach ($p4->errors as $error) {
            if (strpos($error, 'rate limit') !== false) {
                $limited = true;
            }
        }
        if ($limited) {
            break;
        }
        usleep(100000);
    }

    $p4->exception_level = $level;
    $p4->rpc_retries = $saved;
    return $limited;
}

function ok($condition, $label)
{
    echo ($condition ? 'ok' : 'not ok') . ' - ' . $label . "\n";
}

function timedCancel($p4, $callable)
{
    $start = microtime(true);
    $cancelled = false;
    $errors = array();
    try {
        $callable();
        $errors = $p4->errors;
    } catch (P4_Exception $e) {
        $errors = $p4->errors;
    }
    foreach ($errors as $error) {
        if (strpos($error, 'Command cancelled') !== false) {
            $cancelled = true;
        }
    }
    return array($cancelled, microtime(true) - $start, $errors);
}
