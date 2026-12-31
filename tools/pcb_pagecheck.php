<?php
// Server-side check for the staging builder page. Command line only; lives outside the web folder.
if (PHP_SAPI !== 'cli') { exit; }
$root = '/home/aknetcom/staging.aknet.com.bd';
$files = array('catalog/controller/extension/pcbuilder/page.php', 'catalog/view/theme/default/template/extension/pcbuilder/page.twig',
	'catalog/view/javascript/pcbuilder/index.html', 'catalog/controller/extension/pcbuilder/feed.php');
$sums = array();
foreach ($files as $f) { $sums[] = basename($f) . ' ' . (is_file("$root/$f") ? md5_file("$root/$f") . ' ' . filesize("$root/$f") . 'B' : 'MISSING'); }
ob_start();
chdir($root);
$_SERVER += array('HTTP_HOST' => 'staging.aknet.com.bd', 'REQUEST_METHOD' => 'GET', 'HTTPS' => 'on', 'REMOTE_ADDR' => '127.0.0.1',
	'REQUEST_URI' => '/index.php?route=extension/pcbuilder/page', 'SERVER_PORT' => 443, 'SERVER_PROTOCOL' => 'HTTP/1.1');
$_GET['route'] = 'extension/pcbuilder/page';
include 'index.php';
$out = ob_get_clean();
echo implode("\n", $sums), "\n";
preg_match('/<title>([^<]*)<\/title>/', $out, $t);
preg_match('/<iframe id="pcb-frame" src="([^"]+)"/', $out, $f);
preg_match_all('/(Fatal error|Warning|Notice|Deprecated)<\/b>?:?[^<\n]{0,160}/', $out, $e);
echo 'page bytes ', strlen($out), "\n", 'title: ', isset($t[1]) ? $t[1] : '(none)', "\n", 'frame: ', isset($f[1]) ? $f[1] : '(missing)', "\n";
echo 'php errors: ', count($e[0]), "\n", implode("\n", array_slice($e[0], 0, 5)), "\n";
echo 'has breadcrumb: ', strpos($out, 'PC Builder</a>') !== false ? 'yes' : 'no', "\n";
