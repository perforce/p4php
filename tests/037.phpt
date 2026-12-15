--TEST--
 P4::rpc_retries and P4::access_token (P4API 2026.2, P4 Server 2026.2)
--ARGS--
 -c tests/php.ini
--SKIPIF--
 <?php
 include_once 'helper.inc';
 requireMinP4d(2026, 2);
 if (!function_exists('proc_open')) {
     die('Skip proc_open is disabled');
 }
 if (preg_match('#\((\d{4})\.(\d+)[^)]* API\)#', P4::identify(), $m) !== 1
     || (int) $m[1] < 2026 || ((int) $m[1] == 2026 && (int) $m[2] < 2)) {
     die('Skip rpc_retries and access_token need P4API 2026.2');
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

 ok($p4->rpc_retries === 0, 'rpc_retries defaults to 0');
 $p4->rpc_retries = 3;
 ok($p4->rpc_retries === 3, 'rpc_retries returns the value set');

 $rejected = false;
 try {
     $p4->rpc_retries = -1;
 } catch (P4_Exception $e) {
     $rejected = true;
 }
 ok($rejected, 'a negative rpc_retries is rejected');
 ok($p4->rpc_retries === 3, 'a rejected value did not change rpc_retries');
 $p4->rpc_retries = 0;

 $group = $p4->fetch_group('ratelimited');
 $group['MaxCommands'] = '1';
 $group['Users'] = array('tester');
 $p4->save_group($group);

 slowCommandTrigger($p4, 'counters', 6);
 $holder = startSlotHolder($port, SUPER_PASSWORD);

 ok(waitForRateLimit($p4), 'the server refuses a command while the slot is held');

 $p4->exception_level = 2;
 $before = commandStarts('changes');
 $errors = array();
 try {
     $p4->run_changes('-m1');
     $errors = $p4->errors;
 } catch (P4_Exception $e) {
     $errors = $p4->errors;
 }
 ok(count($errors) === 1 && strpos($errors[0], 'rate limit') !== false,
     'with rpc_retries 0 the refusal is reported once');
 ok(commandStarts('changes') - $before === 1, 'with rpc_retries 0 nothing is retried');

 $p4->rpc_retries = 2;
 $before = commandStarts('changes');
 $errors = array();
 try {
     $p4->run_changes('-m1');
     $errors = $p4->errors;
 } catch (P4_Exception $e) {
     $errors = $p4->errors;
 }
 ok(count($errors) === 1 && strpos($errors[0], 'rate limit') !== false,
     'when the retries run out exactly one refusal is reported');
 ok(commandStarts('changes') - $before === 3, 'one try and two retries were sent');

 class Recorder extends P4_OutputHandlerAbstract
 {
     public $messages = array();
     public function outputError($d) { $this->messages[] = $d; return self::HANDLER_HANDLED; }
     public function outputInfo($d)  { return self::HANDLER_HANDLED; }
     public function outputStat($d)  { return self::HANDLER_HANDLED; }
 }

 $p4->rpc_retries = 30;
 $recorder = new Recorder;
 $p4->handler = $recorder;
 $before = commandStarts('changes');
 $p4->run_changes('-m1');
 $p4->handler = null;
 ok(count($p4->errors) === 0, 'a command that succeeds on a retry reports no errors');
 ok(commandStarts('changes') - $before > 1, 'the command was refused and retried');
 ok(count($recorder->messages) === 0, 'retried refusals are hidden from the output handler');

 stopTcpServer($holder);

 $holder = startSlotHolder($port, SUPER_PASSWORD);
 ok(waitForRateLimit($p4), 'the slot is held again');
 $p4->rpc_retries = 30;
 $before = commandStarts('label');
 $label = $p4->fetch_label('retried');
 $label['Owner'] = 'tester';
 $label['Description'] = 'retried label';
 $p4->save_label($label);
 ok(count($p4->errors) === 0, 'a retried form command reports no errors');
 ok(commandStarts('label') - $before > 1, 'the form command was refused and retried');
 $labels = $p4->run_labels();
 ok(count($labels) === 1 && $labels[0]['label'] === 'retried', 'the form was applied exactly once');

 stopTcpServer($holder);

 $p4->run('group', '-d', 'ratelimited');
 $p4->rpc_retries = 2;
 $before = commandStarts('counters');
 $start = microtime(true);
 $p4->set_break(function () use ($start) { return microtime(true) - $start < 1; });
 list($cancelled, $elapsed, $errors) = timedCancel($p4, function () use ($p4) { $p4->run_counters(); });
 $p4->set_break(null);
 usleep(2000000);
 ok($cancelled, 'a cancel with rpc_retries set is still reported');
 ok(commandStarts('counters') - $before === 1, 'a command cancelled after it was sent is not retried');
 ok($p4->rpc_retries === 2, 'rpc_retries still reads back after a cancel');
 $p4->rpc_retries = 0;

 ok($p4->access_token === '', 'access_token starts empty');
 $p4->access_token = 'p4php-test-access-token';
 ok($p4->access_token === 'p4php-test-access-token', 'access_token returns the value set');
 $p4->access_token = null;
 ok($p4->access_token === '', 'access_token can be cleared');

 $rejected = false;
 try {
     $p4->access_token = array('p4php-test-access-token');
 } catch (P4_Exception $e) {
     $rejected = strpos($e->getMessage(), 'p4php-test-access-token') === false;
 }
 ok($rejected, 'a non-string access_token is rejected without echoing it');

 $p4->access_token = 'p4php-test-access-token';
 $p4->run_depots();
 ok(count($p4->errors) === 0, 'a command still works with an access token set');

 $p4->disconnect();
 stopTcpServer($server);
 ?>
--CLEAN--
 <?php
 require_once('teardown.inc');
 ?>
--EXPECT--
ok - rpc_retries defaults to 0
ok - rpc_retries returns the value set
ok - a negative rpc_retries is rejected
ok - a rejected value did not change rpc_retries
ok - the server refuses a command while the slot is held
ok - with rpc_retries 0 the refusal is reported once
ok - with rpc_retries 0 nothing is retried
ok - when the retries run out exactly one refusal is reported
ok - one try and two retries were sent
ok - a command that succeeds on a retry reports no errors
ok - the command was refused and retried
ok - retried refusals are hidden from the output handler
ok - the slot is held again
ok - a retried form command reports no errors
ok - the form command was refused and retried
ok - the form was applied exactly once
ok - a cancel with rpc_retries set is still reported
ok - a command cancelled after it was sent is not retried
ok - rpc_retries still reads back after a cancel
ok - access_token starts empty
ok - access_token returns the value set
ok - access_token can be cleared
ok - a non-string access_token is rejected without echoing it
ok - a command still works with an access token set
