<?php
declare(strict_types=1);
/* PHP tests (temp SQLite + temp storage) + Node editor-core tests. Non-zero exit on failure. */
$tmp=sys_get_temp_dir().'/snapmark-test-'.bin2hex(random_bytes(6));
mkdir($tmp.'/private',0775,true);
putenv('APP_SQLITE_PATH='.$tmp.'/test.sqlite');
putenv('APP_STORAGE_PATH='.$tmp.'/private');
require dirname(__DIR__).'/app/bootstrap.php';
$pass=0;$fail=0;
function ok(bool $c,string $name): void { global $pass,$fail; if($c){$pass++;echo "ok - $name\n";}else{$fail++;echo "FAIL - $name\n";} }
function throws(callable $fn,string $name): void { try{$fn();ok(false,$name);}catch(Throwable){ok(true,$name);} }
/** Build a real PNG (no GD needed) with solid color. */
function make_png(int $w,int $h,int $r=200,int $g=30,int $b=30): string {
    $raw=''; for($y=0;$y<$h;$y++){ $raw.="\x00"; for($x=0;$x<$w;$x++) $raw.=chr($r).chr($g).chr($b); }
    $chunk=function(string $type,string $data): string { return pack('N',strlen($data)).$type.$data.pack('N',crc32($type.$data)); };
    return "\x89PNG\r\n\x1a\n"
      .$chunk('IHDR',pack('NNCCCCC',$w,$h,8,2,0,0,0))
      .$chunk('IDAT',gzcompress($raw))
      .$chunk('IEND','');
}
try{
    $alice=create_user('Alice','alice@example.test','password123');
    $bob=create_user('Bob','bob@example.test','password123');
    ok((int)$alice['is_admin']===1,'first user is admin');
    ok(attempt_login('alice@example.test','password123')!==null,'login works');
    ok(attempt_login('alice@example.test','nope-nope')===null,'wrong password rejected');

    // image validation
    $png=make_png(8,6);
    [$mime,$w,$h]=validate_image_bytes($png);
    ok($mime==='image/png'&&$w===8&&$h===6,'valid PNG accepted with dimensions');
    throws(fn()=>validate_image_bytes('not an image'),'non-image rejected');
    throws(fn()=>validate_image_bytes('<?php echo 1;'),'script disguised as image rejected');
    throws(fn()=>validate_image_bytes(''),'empty image rejected');
    throws(fn()=>validate_image_bytes(make_png(9000,2)),'oversized dimensions rejected');

    // annotation validation
    ok(validate_annotations('[]')==='[]','empty annotations ok');
    ok(str_contains(validate_annotations('[{"type":"arrow","x":1}]'),'arrow'),'valid annotation ok');
    throws(fn()=>validate_annotations('{"type":"arrow"}'),'non-array annotations rejected');
    throws(fn()=>validate_annotations('[{"type":"evil"}]'),'unknown annotation type rejected');
    throws(fn()=>validate_annotations('not json'),'invalid JSON rejected');

    // save / ownership
    $ann=json_encode([['type'=>'arrow','x'=>1,'y'=>1,'x2'=>7,'y2'=>5,'color'=>'#e03131','width'=>4],
                      ['type'=>'pixelate','x'=>2,'y'=>2,'x2'=>6,'y2'=>4]]);
    $p=save_project((int)$alice['id'],'My screenshot',$png,$ann,null,null,make_png(8,6,255,255,255));
    ok((int)$p['width']===8&&(int)$p['height']===6,'project saved with dimensions');
    ok(is_file(project_path($p)),'flattened image stored privately');
    ok(!empty($p['base_stored_name'])&&is_file(storage_dir().'/'.basename((string)$p['base_stored_name'])),'base image stored for re-edit');
    ok(json_decode((string)$p['annotations_json'],true)[0]['type']==='arrow','annotations persisted');
    ok(owned_project((int)$bob['id'],(int)$p['id'])===null,'ownership: other user cannot access project');
    ok(owned_project((int)$alice['id'],(int)$p['id'])!==null,'ownership: owner can access project');
    throws(fn()=>save_project((int)$bob['id'],'Hijack',$png,'[]',(int)$p['id']),'cannot update another user project');
    throws(fn()=>save_project((int)$alice['id'],'Bad','garbage','[]'),'invalid image save rejected');

    // update keeps same project
    $p2=save_project((int)$alice['id'],'Renamed via save',make_png(8,6,0,128,0),'[]',(int)$p['id']);
    ok($p2['title']==='Renamed via save'&&(int)$p2['id']===(int)$p['id'],'project update in place');

    // share links
    $res=create_share_link((int)$alice['id'],(int)$p['id'],7);
    ok($res['link']['token_hash']===hash('sha256',$res['token']),'share token stored hashed');
    $raw=db()->query('SELECT token_hash FROM share_links WHERE id='.(int)$res['link']['id'])->fetch()['token_hash'];
    ok($raw!==$res['token'],'raw share token not in DB');
    ok(link_state($res['link'])==='active','share link active');
    ok(link_by_token($res['token'])!==null,'link found by token');
    throws(fn()=>create_share_link((int)$bob['id'],(int)$p['id'],7),'cannot share another user project');
    // expiry
    q('UPDATE share_links SET expires_at=? WHERE id=?',[gmdate('Y-m-d H:i:s',time()-60),(int)$res['link']['id']]);
    ok(link_state(one('SELECT * FROM share_links WHERE id=?',[(int)$res['link']['id']]))==='expired','expired share link state');
    // revoke
    $res2=create_share_link((int)$alice['id'],(int)$p['id'],null);
    ok(revoke_link((int)$bob['id'],(int)$res2['link']['id'])===false,'non-owner cannot revoke');
    ok(revoke_link((int)$alice['id'],(int)$res2['link']['id'])===true,'owner revokes share link');
    ok(link_state(one('SELECT * FROM share_links WHERE id=?',[(int)$res2['link']['id']]))==='revoked','revoked state');

    // plan project limit
    q('UPDATE plans SET max_projects=1 WHERE id=?',[(int)$alice['plan_id']]);
    throws(fn()=>save_project((int)$alice['id'],'One too many',$png,'[]'),'plan project limit enforced');
    q('UPDATE plans SET max_projects=20 WHERE id=?',[(int)$alice['plan_id']]);

    // expiry + cron + delete
    $pe=save_project((int)$alice['id'],'Expiring',$png,'[]',null,1);
    q('UPDATE projects SET expires_at=? WHERE id=?',[gmdate('Y-m-d H:i:s',time()-60),(int)$pe['id']]);
    $cron=cron_cleanup();
    ok($cron['expired_projects']>=1,'cron deletes expired projects');
    ok(one('SELECT status FROM projects WHERE id=?',[(int)$pe['id']])['status']==='deleted','expired project marked deleted');
    $path=project_path($p); delete_project($p);
    ok(!is_file($path),'delete removes stored image');
    ok((int)one("SELECT COUNT(*) c FROM audit_logs WHERE action='project.create'")['c']>=2,'audit log records project creation');
}catch(Throwable $ex){ $fail++; echo "FAIL - exception: ".$ex->getMessage()." @ ".$ex->getFile().":".$ex->getLine()."\n"; }
finally{
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $x){ $x->isDir()?rmdir($x->getPathname()):unlink($x->getPathname()); } rmdir($tmp);
}
echo "PHP: $pass passed, $fail failed\n";

/* Node editor-core tests */
$nodePass=0;$nodeFail=0;
$cmd='node '.escapeshellarg(__DIR__.'/editor-core.test.js').' 2>&1';
exec($cmd,$out,$code);
foreach($out as $line) echo "[node] $line\n";
if(preg_match('/(\d+) passed, (\d+) failed/',implode("\n",$out),$m)){ $nodePass=(int)$m[1]; $nodeFail=(int)$m[2]; }
else { $nodeFail=1; echo "[node] FAIL - could not parse node test output (is node installed?)\n"; }
if($code!==0&&$nodeFail===0) $nodeFail=1;
echo "----\nPHP $pass passed/$fail failed · Node $nodePass passed/$nodeFail failed · Total ".($pass+$nodePass)." passed, ".($fail+$nodeFail)." failed\n";
exit(($fail+$nodeFail)?1:0);
