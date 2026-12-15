--TEST--
 P4::rpc_retries and P4::access_token are refused on P4API 2026.1 and older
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

 function ok($condition, $label)
 {
     echo ($condition ? 'ok' : 'not ok') . ' - ' . $label . "\n";
 }

 function refused($callable)
 {
     try {
         $callable();
     } catch (P4_Exception $e) {
         return strpos($e->getMessage(), 'P4API 2026.2') !== false;
     }
     return false;
 }

 function accepted($callable)
 {
     try {
         return $callable();
     } catch (P4_Exception $e) {
         return false;
     }
 }

 $supported = preg_match('#\((\d{4})\.(\d+)[^)]* API\)#', P4::identify(), $m) === 1
     && ((int) $m[1] > 2026 || ((int) $m[1] == 2026 && (int) $m[2] >= 2));

 if ($supported) {
     ok(accepted(function () use ($p4) { $p4->rpc_retries = 2; return true; }),
        'setting rpc_retries matches the P4API level');
     ok(accepted(function () use ($p4) { return $p4->rpc_retries === 2; }),
        'reading rpc_retries matches the P4API level');
     ok(accepted(function () use ($p4) { $p4->access_token = 'x'; return true; }),
        'setting access_token matches the P4API level');
     ok(accepted(function () use ($p4) { return $p4->access_token === 'x'; }),
        'reading access_token matches the P4API level');
     $p4->rpc_retries = 0;
     $p4->access_token = null;
 } else {
     ok(refused(function () use ($p4) { $p4->rpc_retries = 2; }),
        'setting rpc_retries matches the P4API level');
     ok(refused(function () use ($p4) { $x = $p4->rpc_retries; }),
        'reading rpc_retries matches the P4API level');
     ok(refused(function () use ($p4) { $p4->access_token = 'x'; }),
        'setting access_token matches the P4API level');
     ok(refused(function () use ($p4) { $x = $p4->access_token; }),
        'reading access_token matches the P4API level');
 }

 $p4->run_depots();
 ok(count($p4->errors) === 0, 'commands still work after the attributes are used');

 $p4->disconnect();
 ?>
--CLEAN--
 <?php
 require_once('teardown.inc');
 ?>
--EXPECT--
ok - setting rpc_retries matches the P4API level
ok - reading rpc_retries matches the P4API level
ok - setting access_token matches the P4API level
ok - reading access_token matches the P4API level
ok - commands still work after the attributes are used
