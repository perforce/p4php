--TEST--
 P4::set_break - cancels a running command and reconnects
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
 require_once 'break.inc';

 $p4->disconnect();

 $port = freePort();
 $server = startTcpServer($port);
 $p4 = connectTcp($port);

 slowCommandTrigger($p4, 'counters', 5);

 class Deadline
 {
     public $calls = 0;
     private $deadline;

     public function __construct($seconds) { $this->extend($seconds); }
     public function extend($seconds) { $this->deadline = microtime(true) + $seconds; }
     public function __invoke() { $this->calls++; return microtime(true) < $this->deadline; }
 }

 $ka = new Deadline(0.3);
 $p4->set_break($ka);
 list($cancelled, $elapsed, $errors) = timedCancel($p4, function () use ($p4) { $p4->run_counters(); });
 ok($cancelled, 'a set_break cancel is reported as an error');
 ok($elapsed < 4, 'set_break interrupted the running command');
 ok($ka->calls > 0, 'the break was polled while the command ran');

 ok($p4->connected(), 'P4 reconnected after the cancel');
 $ka->extend(3600);
 $p4->run_depots();
 ok(count($p4->errors) == 0, 'a command works again after the cancel');

 $ka->extend(0.3);
 list($cancelled, $elapsed, $errors) = timedCancel($p4, function () use ($p4) { $p4->run_counters(); });
 ok($cancelled && $elapsed < 4, 'the break still works after the reconnect');

 $ka->extend(3600);
 $p4->run_counters();
 ok(count($p4->errors) == 0, 'a break that stays alive reports no errors');

 $p4->set_break(new Deadline(-1));
 $p4->set_break(null);
 $p4->run_counters();
 ok(count($p4->errors) == 0, 'set_break(null) removed the break');

 $ka = new Deadline(3600);
 $p4->set_break($ka);
 $p4->disconnect();
 $p4->connect();
 $ka->extend(0.3);
 list($cancelled, $elapsed, $errors) = timedCancel($p4, function () use ($p4) { $p4->run_counters(); });
 ok($cancelled && $elapsed < 4, 'the break survived disconnect() and connect()');

 $p4->set_break(null);
 $p4->disconnect();
 $ka = new Deadline(3600);
 $p4->set_break($ka);
 $p4->connect();
 $ka->extend(0.3);
 list($cancelled, $elapsed, $errors) = timedCancel($p4, function () use ($p4) { $p4->run_counters(); });
 ok($cancelled && $elapsed < 4, 'a break set before connect() cancelled the command');

 class Quiet extends P4_OutputHandlerAbstract
 {
     public function outputStat($d) { return self::HANDLER_HANDLED; }
 }

 $ka->extend(0.3);
 $p4->handler = new Quiet;
 list($cancelled, $elapsed, $errors) = timedCancel($p4, function () use ($p4) { $p4->run_counters(); });
 ok($cancelled && $elapsed < 4, 'setting an output handler did not remove the break');

 $p4->handler = null;
 $ka->extend(0.3);
 list($cancelled, $elapsed, $errors) = timedCancel($p4, function () use ($p4) { $p4->run_counters(); });
 ok($cancelled && $elapsed < 4, 'clearing the output handler did not remove the break');

 $p4->exception_level = 0;
 $ka->extend(0.3);
 $p4->run_counters();
 $reported = false;
 foreach ($p4->errors as $error) {
     if (strpos($error, 'Command cancelled') !== false) $reported = true;
 }
 ok($reported, 'the cancel is reported at exception_level 0');
 $p4->exception_level = 2;

 $ka->extend(0.3);
 $raised = false;
 try {
     $p4->run_counters();
 } catch (P4_Exception $e) {
     $raised = true;
 }
 ok($raised, 'the cancel raises P4_Exception at exception_level 2');

 $p4->set_break(function () { throw new RuntimeException('break failed'); });
 $thrown = false;
 $start = microtime(true);
 try {
     $p4->run_counters();
 } catch (RuntimeException $e) {
     $thrown = ($e->getMessage() === 'break failed');
 }
 ok($thrown, 'an exception thrown by the break reaches the caller');
 ok(microtime(true) - $start < 4, 'a throwing break stopped the command');

 $p4->set_break(null);
 ok($p4->connected(), 'still connected after a throwing break');

 $typeError = false;
 try {
     $p4->set_break(42);
 } catch (TypeError $e) {
     $typeError = true;
 }
 ok($typeError, 'set_break rejects a non-callable');

 $p4->exception_level = 0;
 $p4->set_break(function () use ($server) { stopTcpServer($server); return false; });
 $p4->run_counters();
 $sawCancel = false;
 $sawConnectFailure = false;
 foreach ($p4->errors as $error) {
     if (strpos($error, 'Command cancelled') !== false) $sawCancel = true;
     if (strpos($error, 'Connect to server failed') !== false) $sawConnectFailure = true;
 }
 ok($sawCancel, 'the cancel is reported when the reconnect fails');
 ok($sawConnectFailure, 'the failed reconnect is reported');
 ok(!$p4->connected(), 'not reported as connected after a failed reconnect');
 ?>
--CLEAN--
 <?php
 require_once('teardown.inc');
 ?>
--EXPECT--
ok - a set_break cancel is reported as an error
ok - set_break interrupted the running command
ok - the break was polled while the command ran
ok - P4 reconnected after the cancel
ok - a command works again after the cancel
ok - the break still works after the reconnect
ok - a break that stays alive reports no errors
ok - set_break(null) removed the break
ok - the break survived disconnect() and connect()
ok - a break set before connect() cancelled the command
ok - setting an output handler did not remove the break
ok - clearing the output handler did not remove the break
ok - the cancel is reported at exception_level 0
ok - the cancel raises P4_Exception at exception_level 2
ok - an exception thrown by the break reaches the caller
ok - a throwing break stopped the command
ok - still connected after a throwing break
ok - set_break rejects a non-callable
ok - the cancel is reported when the reconnect fails
ok - the failed reconnect is reported
ok - not reported as connected after a failed reconnect
