--TEST--
P4 env, format_spec/parse_spec, set_protocol/set_var, __isset/__unset.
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

// P4::set_protocol and P4::set_var configure the connection and are meaningful
// only on a fresh, unconnected instance -- use a separate object, not the
// already-connected $p4 from connect.inc. Both return null; assert they do not
// throw.
$p4b = new P4();
$p4b->set_protocol("tag", "");            // empty value is valid
$p4b->set_protocol("specstring", "1");    // and a meaningful non-empty value
$p4b->set_var("test_var", "test_value");
echo "set_protocol/set_var ok\n";

// P4::env - reads a value following Perforce environment conventions. Set P4PORT
// in the process environment first so the lookup is deterministic: if the named
// variable is not set anywhere (env/P4CONFIG/registry), the extension's env()
// cannot stringify the result and the test would be at the mercy of whatever the
// CI container happens to have set. Then assert env() returns it as a string.
putenv("P4PORT=dummy:8888");
var_dump(is_string($p4->env("P4PORT")));

// P4::format_spec / parse_spec round-trip on a client spec.
$hash   = $p4->fetch_client();
$formed = $p4->format_spec("client", $hash);
var_dump(strpos($formed, "Client:") !== false);

$parsed = $p4->parse_spec("client", $formed);
var_dump($parsed['Client'] === $hash['Client']);

// P4::__isset / __unset on client-API properties.
// False branch: a property that was never assigned reports not-set.
var_dump(isset($p4->somePropertyNeverSet));
// True branch: connect.inc sets $p4->tagged, so __isset reports it set;
// after unset, __isset must report it unset again.
var_dump(isset($p4->tagged));
unset($p4->tagged);
var_dump(isset($p4->tagged));
?>
--CLEAN--
<?php
require_once('teardown.inc');
?>
--EXPECT--
set_protocol/set_var ok
bool(true)
bool(true)
bool(true)
bool(false)
bool(true)
bool(false)
