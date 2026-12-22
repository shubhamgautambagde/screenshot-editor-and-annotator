<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
$checks=[];
$checks[]=['PHP >= 8.1',version_compare(PHP_VERSION,'8.1','>='),PHP_VERSION];
foreach(['pdo_mysql','pdo_sqlite','openssl','mbstring','fileinfo','json'] as $ext)
  $checks[]=['ext '.$ext,extension_loaded($ext),extension_loaded($ext)?'loaded':'MISSING'];
$checks[]=['GD/Imagick',true,'not required — editor is client-side canvas; server only validates/stores images'];
$checks[]=['config/config.php present',is_file(APP_ROOT.'/config/config.php'),is_file(APP_ROOT.'/config/config.php')?'yes (MySQL production)':'no — SQLite DEMO mode'];
$sd=storage_dir(); $checks[]=['storage/private writable',is_writable($sd),$sd];
$dbmsg='not tested'; $dbok=false;
try{ db(); $dbok=true; $dbmsg='connected ('.driver(db()).'), tables ensured'; }catch(Throwable $e){ $dbmsg=$e->getMessage(); }
$checks[]=['database',$dbok,$dbmsg];
echo '<!doctype html><meta charset="utf-8"><title>Install check</title><link rel="stylesheet" href="assets/style.css"><main><h1>Install check</h1><div class="tablewrap"><table><tr><th>Check</th><th>Status</th><th>Detail</th></tr>';
foreach($checks as $c) echo '<tr><td>'.e($c[0]).'</td><td>'.($c[1]?'OK':'FAIL').'</td><td>'.e($c[2]).'</td></tr>';
echo '</table></div><ol><li>Copy config/config.example.php to config/config.php with MySQL credentials (or stay in DEMO).</li>'
 .'<li>Point the document root at public/ (or keep the root .htaccess rewrite).</li>'
 .'<li>Register the first account — it becomes admin. Guest editor works without any account.</li>'
 .'<li><strong>Delete or block public/install.php after setup.</strong></li>'
 .'<li>Schedule scripts/cron.php daily.</li></ol><p><a href="index.php">Open app</a></p></main>';
