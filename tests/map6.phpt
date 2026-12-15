--TEST--
P4_Map - reverse() and join() keep the case sensitivity
--ARGS--
-c tests/php.ini
--FILE--
<?php
function check($condition, $label)
{
    echo ($condition ? 'ok' : 'not ok') . ' - ' . $label . "\n";
}

function caseMap($sensitive, $mapping)
{
    $map = new P4_Map();
    $map->set_case_sensitive(!$sensitive);
    $map->set_case_sensitive($sensitive);
    $map->insert($mapping);
    return $map;
}

foreach (array(true, false) as $sensitive) {
    $mode = $sensitive ? 'sensitive' : 'insensitive';

    $map = caseMap($sensitive, '//Depot/... //Client/...');
    check($map->translate('//Depot/File.txt') === '//Client/File.txt', "$mode: exact case translates");
    check(($map->translate('//depot/File.txt') === null) === $sensitive, "$mode: other case follows the mode");

    $rev = $map->reverse();
    check($rev->translate('//Client/File.txt') === '//Depot/File.txt', "$mode: reverse translates");
    check(($rev->translate('//client/File.txt') === null) === $sensitive, "$mode: reverse keeps the mode");

    $back = $rev->reverse();
    check(($back->translate('//depot/File.txt') === null) === $sensitive, "$mode: a second reverse keeps the mode");

    $join = P4_Map::join($map, caseMap($sensitive, '//Client/... /Workspace/...'));
    check($join->translate('//Depot/File.txt') === '/Workspace/File.txt', "$mode: join translates");
    check(($join->translate('//depot/File.txt') === null) === $sensitive, "$mode: join keeps the mode");

    $join->insert('//Other/... /Other/...');
    check(($join->translate('//other/File.txt') === null) === $sensitive, "$mode: insert after join keeps the mode");

    $joinRev = $join->reverse();
    check(($joinRev->translate('/workspace/File.txt') === null) === $sensitive, "$mode: reverse of a join keeps the mode");

    $left = P4_Map::join($map, new P4_Map('//Client/... /Workspace/...'))->reverse();
    check(($left->translate('/workspace/File.txt') === null) === $sensitive, "$mode: join follows the left map");
}

$plain = new P4_Map('//Depot/... //Client/...');
$platformSensitive = $plain->translate('//depot/File.txt') === null;
$plainRev = $plain->reverse();
check(($plainRev->translate('//client/File.txt') === null) === $platformSensitive, 'no mode: reverse keeps the platform default');
$plainJoin = P4_Map::join($plain, new P4_Map('//Client/... /Workspace/...'))->reverse();
check(($plainJoin->translate('/workspace/File.txt') === null) === $platformSensitive, 'no mode: join keeps the platform default');
?>
--EXPECT--
ok - sensitive: exact case translates
ok - sensitive: other case follows the mode
ok - sensitive: reverse translates
ok - sensitive: reverse keeps the mode
ok - sensitive: a second reverse keeps the mode
ok - sensitive: join translates
ok - sensitive: join keeps the mode
ok - sensitive: insert after join keeps the mode
ok - sensitive: reverse of a join keeps the mode
ok - sensitive: join follows the left map
ok - insensitive: exact case translates
ok - insensitive: other case follows the mode
ok - insensitive: reverse translates
ok - insensitive: reverse keeps the mode
ok - insensitive: a second reverse keeps the mode
ok - insensitive: join translates
ok - insensitive: join keeps the mode
ok - insensitive: insert after join keeps the mode
ok - insensitive: reverse of a join keeps the mode
ok - insensitive: join follows the left map
ok - no mode: reverse keeps the platform default
ok - no mode: join keeps the platform default
