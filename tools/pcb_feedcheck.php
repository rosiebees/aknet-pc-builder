<?php
// Server-side check for the staging stock feed. Command line only; lives outside the web folder.
// Usage: php pcb_feedcheck.php [cat|all] [product_id ...]
if (PHP_SAPI !== 'cli') { exit; }

$root = '/home/aknetcom/staging.aknet.com.bd';
$md5 = md5_file($root . '/catalog/controller/extension/pcbuilder/feed.php');
ob_start();

chdir($root);
$_SERVER += array('HTTP_HOST' => 'staging.aknet.com.bd', 'REQUEST_METHOD' => 'GET', 'HTTPS' => 'on',
	'REMOTE_ADDR' => '127.0.0.1', 'REQUEST_URI' => '/', 'SERVER_PORT' => 443, 'SERVER_PROTOCOL' => 'HTTP/1.1');
$_GET['route'] = 'extension/pcbuilder/feed';
$_GET['cat'] = isset($argv[1]) ? $argv[1] : 'all';

$t = microtime(true);
include 'index.php';
$out = ob_get_clean();
$ms = round((microtime(true) - $t) * 1000);

echo 'feed.php md5: ', $md5, "\n";
$d = json_decode($out, true);
if (!is_array($d)) { echo "NOT JSON: ", substr(strip_tags($out), 0, 400), "\n"; exit(1); }
if (isset($d['error'])) { echo "ERROR RESPONSE: ", $d['error'], "\n"; exit(1); }

foreach ($d['parts'] as $k => $rows) {
	$c = array(0, 0, 0);
	foreach ($rows as $r) { $c[$r[3]]++; }
	printf("%-9s total %4d  in stock %4d  not in stock %4d  no price %4d\n", $k, count($rows), $c[0], $c[1], $c[2]);
}

$ids = array_slice($argv, 2);
if ($ids) {
	foreach ($d['parts'] as $k => $rows) {
		foreach ($rows as $r) {
			if (in_array((string)$r[0], $ids, true)) { echo $k, ' ', json_encode($r, JSON_UNESCAPED_UNICODE), "\n"; }
		}
	}
}

file_put_contents('/home/aknetcom/pcb_feed_last.json', $out);
echo 'bytes ', strlen($out), ', time ', $ms, " ms\n";
