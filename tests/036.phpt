--TEST--
 P4 Handler - a CANCEL keeps its output and reconnects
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

 $p4->client = CLIENT_ONE_NAME;
 $client = $p4->fetch_client();
 $client['Root'] = CLIENT_ONE_ROOT;
 $p4->save_client($client);

 $size = 8 << 20;
 $path = CLIENT_ONE_ROOT . DIRECTORY_SEPARATOR . 'cancel.bin';
 $chunk = '';
 for ($i = 0; $i < 256; $i++) $chunk .= chr($i);
 file_put_contents($path, str_repeat($chunk, $size >> 8));

 $p4->run_add('-tbinary', $path);
 $p4->run_submit('-d', 'Add cancel.bin');

 class CancelOnBinary extends P4_OutputHandlerAbstract
 {
     public function outputBinary($d) { return self::HANDLER_CANCEL; }
 }

 function receivedBytes($results)
 {
     $total = 0;
     foreach ($results as $r) {
         if (is_string($r)) $total += strlen($r);
     }
     return $total;
 }

 $p4->handler = new CancelOnBinary;
 $results = $p4->run('print', '-q', '//depot/cancel.bin');
 $received = receivedBytes($results);

 ok(count($p4->errors) == 0, 'a handler CANCEL reports no error');
 ok($received > 0, 'output received before the cancel is kept');
 ok($received < $size, 'the handler CANCEL interrupted the command');

 $p4->handler = null;
 ok($p4->connected(), 'P4 reconnected after a handler CANCEL');
 $p4->run_depots();
 ok(count($p4->errors) == 0, 'a command works again after a handler CANCEL');

 $p4->set_break(function () { return true; });
 $p4->handler = new CancelOnBinary;
 $results = $p4->run('print', '-q', '//depot/cancel.bin');
 $received = receivedBytes($results);

 ok(count($p4->errors) == 0, 'a handler CANCEL with a break set reports no error');
 ok($received > 0 && $received < $size, 'the handler CANCEL interrupted the command with a break set');

 $p4->handler = null;
 $p4->set_break(null);
 $p4->run_depots();
 ok(count($p4->errors) == 0, 'a command works again with the break removed');

 $p4->disconnect();
 stopTcpServer($server);
 ?>
--CLEAN--
 <?php
 require_once('teardown.inc');
 ?>
--EXPECT--
ok - a handler CANCEL reports no error
ok - output received before the cancel is kept
ok - the handler CANCEL interrupted the command
ok - P4 reconnected after a handler CANCEL
ok - a command works again after a handler CANCEL
ok - a handler CANCEL with a break set reports no error
ok - the handler CANCEL interrupted the command with a break set
ok - a command works again with the break removed
