--TEST--
P4_OutputHandlerAbstract::outputStat and P4_Map is_empty/clear/lhs/rhs (no server).
--ARGS--
-c tests/php.ini
--FILE--
<?php
// P4_OutputHandlerAbstract is abstract; subclass it without overriding
// outputStat, then call the inherited base implementation directly. This is a
// deliberately server-free test, so outputStat is exercised by direct
// invocation rather than by driving a server command through a handler
// callback; the coverage script's generic instance-call pattern
// ($var->outputStat(...)) still counts it. The base implementation ignores
// whatever argument it is handed and always returns HANDLER_REPORT -- pass a
// non-empty array to demonstrate the argument really is ignored.
class MyHandler extends P4_OutputHandlerAbstract {}
$h = new MyHandler();
var_dump($h->outputStat(array('key' => 'value')) === P4_OutputHandlerAbstract::HANDLER_REPORT);

// P4_Map::is_empty is inverted: it returns TRUE when the map is non-empty
// (count > 0) and FALSE when empty. This is the existing C++ behavior
// (see php_p4_map.cc and map2.phpt) and is asserted here as-is.
$m = new P4_Map();
$m->insert("//depot/main/... //client/...");
var_dump($m->is_empty());   // non-empty -> TRUE
$m->clear();
var_dump($m->is_empty());   // empty -> FALSE

// P4_Map::lhs / rhs
$m2 = new P4_Map("//depot/main/... //client/...");
var_dump($m2->lhs());
var_dump($m2->rhs());

// Result-object constructors. These classes are normally populated by the
// extension during run_filelog/run_resolve, but their constructors are public
// (ZEND_ACC_CTOR) and instantiable directly. Confirm instantiation and, for
// P4_DepotFile/P4_Revision, that the constructor really ran by inspecting the
// array property it initialises (declared null, replaced with an empty array
// in the ctor) -- an unrun ctor would leave it null.
$df = new P4_DepotFile();
var_dump($df instanceof P4_DepotFile);
var_dump($df->revisions);
$rev = new P4_Revision();
var_dump($rev instanceof P4_Revision);
var_dump($rev->integrations);
var_dump(new P4_Integration() instanceof P4_Integration);
var_dump(new P4_MergeData()   instanceof P4_MergeData);
?>
--EXPECT--
bool(true)
bool(true)
bool(false)
array(1) {
  [0]=>
  string(16) "//depot/main/..."
}
array(1) {
  [0]=>
  string(12) "//client/..."
}
bool(true)
array(0) {
}
bool(true)
array(0) {
}
bool(true)
bool(true)
