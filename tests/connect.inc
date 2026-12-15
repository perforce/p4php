<?php

require_once 'helper.inc';

if (!file_exists(DEPOT_ROOT))
    mkdir(DEPOT_ROOT);

if (!file_exists(CLIENT_ONE_ROOT))
    mkdir(CLIENT_ONE_ROOT);

if (!file_exists(CLIENT_TWO_ROOT))
    mkdir(CLIENT_TWO_ROOT);

$p4d = whichP4d();

// die early (and loudly) if no p4d can be found.
if ($p4d === false) {
	die('Cannot locate p4d binary. Aborting!');
}

// create instance and connect.
$p4 = new P4();
$p4->ticket_file = TICKET_FILE;
$p4->port = "rsh:$p4d -r " . DEPOT_ROOT . " -i";
$p4->user = "tester";
$p4->tagged = true;
$p4->connect();

// p4d 2026.1+ enforces Secure By Default: the user is auto-provisioned and a
// password must be set pre-auth. Pre-2026.1 servers don't auto-provision, so the
// user must be created first. Detect the server generation and order accordingly.
// serverVersion from "p4 info" looks like "P4D/LINUX26X86_64/2026.1/2724026".
// If the server could not be reached the result is not a tagged array; fall back
// to pre-SBD so the user-first ordering still runs. Assumes SBD was introduced in
// 2026.1; all 2025.x releases are treated as pre-SBD.
$info = $p4->run("info");
$serverVersion = (is_array($info) && isset($info[0]['serverVersion']))
    ? $info[0]['serverVersion'] : '';
$isSecureByDefault = preg_match('#/(\d{4})\.\d+#', $serverVersion, $svMatch)
    && (int)$svMatch[1] >= 2026;

// SBD: set password + login before creating the user.
if ($isSecureByDefault) {
    $p4->run_password('', SUPER_PASSWORD);
    $p4->password = SUPER_PASSWORD;
    $p4->run_login(SUPER_PASSWORD);
}

// create user. If auth wasn't maintained through login (SBD) or the spec is
// rejected, fail loudly here with the real server error rather than letting a
// confusing downstream command break instead.
$user = $p4->fetch_user();
$user['Name'] = 'tester';
$p4->save_user($user);
if (count($p4->errors)) {
    die('Cannot create tester user: ' . implode('; ', $p4->errors) . '. Aborting!');
}

// Pre-SBD: user now exists, so set the password here. Keeps 'tester' password-set
// on every server generation (tests 005/015/003 rely on this).
if (!$isSecureByDefault) {
    $p4->run_password('', SUPER_PASSWORD);
    $p4->password = SUPER_PASSWORD;
    $p4->run_login(SUPER_PASSWORD);
}

// create clients
$p4->client = CLIENT_ONE_NAME;
$clientOne = $p4->fetch_client();
$clientOne['Root'] = CLIENT_ONE_ROOT;
$p4->save_client($clientOne);

$p4->client = CLIENT_TWO_NAME;
$clientTwo = $p4->fetch_client();
$clientTwo['Root'] = CLIENT_TWO_ROOT;
$p4->save_client($clientTwo);


