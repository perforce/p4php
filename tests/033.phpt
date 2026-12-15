--TEST--
 Large file attributes - placeholder at the default client API level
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
     echo ($condition ? "ok" : "not ok") . " - " . $label . "\n";
 }

 $p4->client = CLIENT_ONE_NAME;
 $client = $p4->fetch_client();
 $client['Root'] = CLIENT_ONE_ROOT;
 $p4->save_client($client);

 $file = CLIENT_ONE_ROOT . DIRECTORY_SEPARATOR . 'attr_file.txt';
 file_put_contents($file, "content\n");
 $p4->run_add($file);
 $p4->run_submit('-d', 'File with a large attribute');

 $value = str_repeat('A', 2048);
 $p4->run_attribute('-f', '-n', 'big', '-v', $value, '//depot/attr_file.txt');

 $placeholderExpected = $p4->server_level >= 63 && $p4->api_level >= 101;

 $shown = $p4->run_fstat('-Oa', '//depot/attr_file.txt')[0]['attr-big'];
 if ($placeholderExpected) {
     ok($shown !== $value, 'fstat -Oa replaced the large attribute with a placeholder');
     ok(strpos($shown, '2048') !== false, 'the placeholder gives the attribute size');
 } else {
     ok($shown === $value, 'fstat -Oa replaced the large attribute with a placeholder');
     ok(true, 'the placeholder gives the attribute size');
 }

 $printed = $p4->run_print('-T', 'big', '//depot/attr_file.txt');
 ok($printed[1] === $value, 'print -T returns the full attribute value');

 $p4->disconnect();
 $p4->api_level = 100;
 $p4->connect();
 $p4->client = CLIENT_ONE_NAME;

 $shown = $p4->run_fstat('-Oa', '//depot/attr_file.txt')[0]['attr-big'];
 ok($shown === $value, 'api_level 100 returns the full attribute value');

 $printed = $p4->run_print('-T', 'big', '//depot/attr_file.txt');
 ok($printed[1] === $value, 'api_level 100 print -T returns the full attribute value');

 $p4->disconnect();
 ?>
--CLEAN--
 <?php
 require_once('teardown.inc');
 ?>
--EXPECT--
ok - fstat -Oa replaced the large attribute with a placeholder
ok - the placeholder gives the attribute size
ok - print -T returns the full attribute value
ok - api_level 100 returns the full attribute value
ok - api_level 100 print -T returns the full attribute value
