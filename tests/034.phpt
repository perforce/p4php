--TEST--
 Large change attributes - describe -A placeholder (P4 Server 2026.2)
--ARGS--
 -c tests/php.ini
--SKIPIF--
 <?php
 include_once 'helper.inc';
 requireMinP4d(2026, 2);
 ?>
--FILE--
 <?php
 include 'connect.inc';

 function ok($condition, $label)
 {
     echo ($condition ? "ok" : "not ok") . " - " . $label . "\n";
 }

 $p4->client = CLIENT_ONE_NAME;
 $client = $p4->fetch_client();
 $client['Root'] = CLIENT_ONE_ROOT;
 $p4->save_client($client);

 $file = CLIENT_ONE_ROOT . DIRECTORY_SEPARATOR . 'attr_file.txt';
 file_put_contents($file, "content\n");
 $p4->run_add($file);
 $submitted = $p4->run_submit('-d', 'File with a large attribute');
 $change = $submitted[count($submitted) - 1]['submittedChange'];

 $value = str_repeat('B', 2048);
 $p4->run_attribute('-c', $change, '-f', '-n', 'big', '-v', $value);

 $shown = $p4->run_describe('-s', '-A', $change)[0]['attr-big'];
 ok($shown !== $value, 'describe -A replaced the large change attribute with a placeholder');
 ok(strpos($shown, '2048') !== false, 'the placeholder gives the change attribute size');

 $printed = $p4->run_print('-T', 'big', '-c', $change);
 ok($printed[1] === $value, 'print -T -c returns the full change attribute value');

 $p4->disconnect();
 $p4->api_level = 100;
 $p4->connect();

 $shown = $p4->run_describe('-s', '-A', $change)[0]['attr-big'];
 ok($shown !== $value && strpos($shown, '2048') !== false,
     'describe -A still shows a placeholder at api_level 100');

 $printed = $p4->run_print('-T', 'big', '-c', $change);
 ok($printed[1] === $value, 'api_level 100 print -T -c returns the full change attribute value');

 $p4->disconnect();
 ?>
--CLEAN--
 <?php
 require_once('teardown.inc');
 ?>
--EXPECT--
ok - describe -A replaced the large change attribute with a placeholder
ok - the placeholder gives the change attribute size
ok - print -T -c returns the full change attribute value
ok - describe -A still shows a placeholder at api_level 100
ok - api_level 100 print -T -c returns the full change attribute value
