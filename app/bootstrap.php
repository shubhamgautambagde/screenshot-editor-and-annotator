<?php
declare(strict_types=1);
/* 036 Online Screenshot Editor — Core PHP 8 + MySQL (PDO).
   Editor is fully client-side (guest-friendly, no upload in local-only mode).
   Accounts add saved projects + share links. No config => labeled SQLite DEMO. */
define('APP_ROOT', dirname(__DIR__));

function app_config(): array {
    static $cfg=null; if($cfg!==null) return $cfg;
    $d=['app_name'=>'SnapMark','driver'=>'sqlite','sqlite_path'=>APP_ROOT.'/storage/demo.sqlite',
      'db_host'=>'127.0.0.1','db_port'=>3306,'db_name'=>'','db_user'=>'','db_pass'=>'',
      'demo_mode'=>true,'base_url'=>'','mail_from'=>'','currency'=>'INR',
      'storage_path'=>APP_ROOT.'/storage/private',
      'max_project_bytes'=>10*1024*1024,'max_annotations_bytes'=>512*1024,
      'max_dimension'=>8000,'max_projects_free'=>20];
    $f=APP_ROOT.'/config/config.php';
    if(is_file($f)){ $l=require $f; if(is_array($l)){ $d=array_merge($d,$l);
        if(($d['driver']??'')==='mysql') $d['demo_mode']=(bool)($l['demo_mode']??false); } }
    if(getenv('APP_SQLITE_PATH')){ $d['driver']='sqlite'; $d['sqlite_path']=getenv('APP_SQLITE_PATH'); $d['demo_mode']=true; }
    if(getenv('APP_STORAGE_PATH')) $d['storage_path']=getenv('APP_STORAGE_PATH');
    if(getenv('APP_DEMO_MODE')!==false) $d['demo_mode']=getenv('APP_DEMO_MODE')==='1';
    return $cfg=$d;
}
function cfg(string $k,$d=null){ $c=app_config(); return $c[$k]??$d; }
function is_demo(): bool { return (bool)cfg('demo_mode',true); }
function now(): string { return gmdate('Y-m-d H:i:s'); }
function e($v): string { return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8'); }
function db(): PDO {
    static $pdo=null; if($pdo) return $pdo; $c=app_config();
    if(($c['driver']??'sqlite')==='mysql'){
        $pdo=new PDO(sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',$c['db_host'],(int)$c['db_port'],$c['db_name']),$c['db_user'],$c['db_pass']);
    } else {
        $dir=dirname((string)$c['sqlite_path']); if(!is_dir($dir)) mkdir($dir,0775,true);
        $pdo=new PDO('sqlite:'.$c['sqlite_path']); $pdo->exec('PRAGMA foreign_keys=ON'); $pdo->exec('PRAGMA busy_timeout=5000');
    }
    $pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE,PDO::FETCH_ASSOC);
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES,false);
    create_tables($pdo); seed_plans($pdo); return $pdo;
}
function driver(PDO $p): string { return (string)$p->getAttribute(PDO::ATTR_DRIVER_NAME); }
function create_tables(PDO $pdo): void {
    $my=driver($pdo)==='mysql'; $id=$my?'INT UNSIGNED AUTO_INCREMENT PRIMARY KEY':'INTEGER PRIMARY KEY AUTOINCREMENT';
    $eng=$my?' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4':'';
    $t=[
     "users(id $id,name VARCHAR(120) NOT NULL,email VARCHAR(190) NOT NULL UNIQUE,password_hash VARCHAR(255) NOT NULL,is_admin INT NOT NULL DEFAULT 0,is_active INT NOT NULL DEFAULT 1,plan_id INT NULL,created_at VARCHAR(19) NOT NULL,updated_at VARCHAR(19) NOT NULL)",
     "plans(id $id,name VARCHAR(80) NOT NULL,price_monthly DECIMAL(10,2) NOT NULL DEFAULT 0,currency VARCHAR(3) NOT NULL DEFAULT 'INR',max_projects INT NOT NULL DEFAULT 20,is_sample INT NOT NULL DEFAULT 1,created_at VARCHAR(19) NOT NULL)",
     "projects(id $id,user_id INT NOT NULL,title VARCHAR(180) NOT NULL,stored_name VARCHAR(80) NOT NULL UNIQUE,base_stored_name VARCHAR(80) NOT NULL DEFAULT '',mime VARCHAR(40) NOT NULL,size_bytes BIGINT NOT NULL,width INT NOT NULL,height INT NOT NULL,annotations_json TEXT NOT NULL,status VARCHAR(20) NOT NULL DEFAULT 'active',expires_at VARCHAR(19) NULL,created_at VARCHAR(19) NOT NULL,updated_at VARCHAR(19) NOT NULL)",
     "share_links(id $id,owner_id INT NOT NULL,project_id INT NOT NULL,token_hash VARCHAR(64) NOT NULL UNIQUE,expires_at VARCHAR(19) NULL,revoked_at VARCHAR(19) NULL,view_count INT NOT NULL DEFAULT 0,created_at VARCHAR(19) NOT NULL)",
     "audit_logs(id $id,actor_id INT NULL,action VARCHAR(80) NOT NULL,detail VARCHAR(255) NOT NULL DEFAULT '',created_at VARCHAR(19) NOT NULL)",
     "login_attempts(id $id,email VARCHAR(190) NOT NULL,ip VARCHAR(64) NOT NULL DEFAULT '',success INT NOT NULL DEFAULT 0,created_at VARCHAR(19) NOT NULL)",
     "password_resets(id $id,user_id INT NOT NULL,token_hash VARCHAR(64) NOT NULL,expires_at VARCHAR(19) NOT NULL,used_at VARCHAR(19) NULL,created_at VARCHAR(19) NOT NULL)",
    ];
    foreach($t as $s) $pdo->exec("CREATE TABLE IF NOT EXISTS $s$eng");
    $idx=[['idx_projects_user','projects','user_id,status'],['idx_share_owner','share_links','owner_id'],
      ['idx_share_project','share_links','project_id'],['idx_audit_created','audit_logs','created_at']];
    foreach($idx as [$n,$tb,$cols]){
        if($my){$q=$pdo->prepare("SELECT COUNT(*) c FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND INDEX_NAME=?");$q->execute([$n]);if(!(int)$q->fetch()['c'])$pdo->exec("CREATE INDEX $n ON $tb($cols)");}
        else $pdo->exec("CREATE INDEX IF NOT EXISTS $n ON $tb($cols)");
    }
}
function seed_plans(PDO $pdo): void {
    if((int)$pdo->query('SELECT COUNT(*) c FROM plans')->fetch()['c']) return;
    $st=$pdo->prepare('INSERT INTO plans(name,price_monthly,currency,max_projects,is_sample,created_at) VALUES(?,?,?,?,1,?)');
    foreach([['Free (sample)',0,20],['Pro (sample)',199,500],['Team (sample)',599,5000]] as $p)
        $st->execute([$p[0],$p[1],'INR',$p[2],now()]);
}
function q(string $sql,array $a=[]): PDOStatement { $s=db()->prepare($sql); $s->execute($a); return $s; }
function one(string $sql,array $a=[]): ?array { $r=q($sql,$a)->fetch(); return $r?:null; }
function all(string $sql,array $a=[]): array { return q($sql,$a)->fetchAll(); }
function audit(?int $actor,string $action,string $detail=''): void {
    try{q('INSERT INTO audit_logs(actor_id,action,detail,created_at) VALUES(?,?,?,?)',[$actor,$action,mb_substr($detail,0,255),now()]);}catch(Throwable){}
}
function fmt_bytes($n): string { $n=(float)$n; foreach(['B','KB','MB','GB'] as $u){ if($n<1024||$u==='GB') return ($u==='B'?(string)(int)$n:number_format($n,1)).' '.$u; $n/=1024; } return $n.' B'; }

/* ---------- session / csrf / auth ---------- */
function start_session(): void {
    if(session_status()===PHP_SESSION_ACTIVE) return;
    $https=(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off');
    session_set_cookie_params(['lifetime'=>0,'path'=>'/','secure'=>$https,'httponly'=>true,'samesite'=>'Lax']);
    session_name('snapmark_sess'); session_start();
}
function csrf_token(): string { start_session(); if(empty($_SESSION['csrf'])) $_SESSION['csrf']=bin2hex(random_bytes(32)); return $_SESSION['csrf']; }
function csrf_field(): string { return '<input type="hidden" name="csrf" value="'.e(csrf_token()).'">'; }
function csrf_ok(): bool { start_session(); return isset($_POST['csrf'])&&is_string($_POST['csrf'])&&hash_equals($_SESSION['csrf']??'',$_POST['csrf']); }
function current_user(): ?array { start_session(); if(empty($_SESSION['uid'])) return null;
    $u=one('SELECT * FROM users WHERE id=? AND is_active=1',[(int)$_SESSION['uid']]); return $u?:null; }
function client_ip(): string { return (string)($_SERVER['REMOTE_ADDR']??''); }
function login_rate_limited(string $email): bool {
    $r=one('SELECT COUNT(*) c FROM login_attempts WHERE email=? AND success=0 AND created_at>?',[$email,gmdate('Y-m-d H:i:s',time()-900)]);
    return (int)($r['c']??0)>=8;
}
function create_user(string $name,string $email,string $password): array {
    $email=mb_strtolower(trim($email));
    if(mb_strlen(trim($name))<2) throw new InvalidArgumentException('Name is required.');
    if(!filter_var($email,FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('Valid email is required.');
    if(strlen($password)<8) throw new InvalidArgumentException('Password must be at least 8 characters.');
    if(one('SELECT id FROM users WHERE email=?',[$email])) throw new InvalidArgumentException('An account with this email already exists.');
    $first=(int)one('SELECT COUNT(*) c FROM users')['c']===0;
    $plan=one('SELECT id FROM plans ORDER BY price_monthly ASC LIMIT 1');
    q('INSERT INTO users(name,email,password_hash,is_admin,is_active,plan_id,created_at,updated_at) VALUES(?,?,?,?,1,?,?,?)',
      [trim($name),$email,password_hash($password,PASSWORD_DEFAULT),$first?1:0,$plan?(int)$plan['id']:null,now(),now()]);
    $u=one('SELECT * FROM users WHERE id=?',[(int)db()->lastInsertId()]);
    audit((int)$u['id'],'user.register',$email); return $u;
}
function attempt_login(string $email,string $password): ?array {
    $email=mb_strtolower(trim($email));
    if(login_rate_limited($email)) throw new RuntimeException('Too many failed attempts. Try again in 15 minutes.');
    $u=one('SELECT * FROM users WHERE email=?',[$email]);
    $ok=$u&&(int)$u['is_active']===1&&password_verify($password,(string)$u['password_hash']);
    q('INSERT INTO login_attempts(email,ip,success,created_at) VALUES(?,?,?,?)',[$email,client_ip(),$ok?1:0,now()]);
    if(!$ok) return null;
    if(password_needs_rehash((string)$u['password_hash'],PASSWORD_DEFAULT))
        q('UPDATE users SET password_hash=? WHERE id=?',[password_hash($password,PASSWORD_DEFAULT),(int)$u['id']]);
    return $u;
}
function user_plan(array $u): array {
    $p=!empty($u['plan_id'])?one('SELECT * FROM plans WHERE id=?',[(int)$u['plan_id']]):null;
    return $p?:one('SELECT * FROM plans ORDER BY price_monthly ASC LIMIT 1')?:['name'=>'Free (sample)','max_projects'=>20];
}
function new_token(): string { return rtrim(strtr(base64_encode(random_bytes(32)),'+/','-_'),'='); }
function token_hash(string $t): string { return hash('sha256',$t); }

/* ---------- projects ---------- */
function storage_dir(): string { $d=(string)cfg('storage_path'); if(!is_dir($d)) mkdir($d,0775,true); return $d; }
function project_path(array $p): string { return storage_dir().'/'.basename((string)$p['stored_name']); }
/** Validate image bytes (PNG/JPEG/WebP/GIF) via getimagesizefromstring + finfo. Returns [mime,w,h]. */
function validate_image_bytes(string $bytes): array {
    if($bytes===''||strlen($bytes)>(int)cfg('max_project_bytes',10*1024*1024))
        throw new InvalidArgumentException('Image is empty or exceeds '.fmt_bytes((int)cfg('max_project_bytes')).'.');
    $info=@getimagesizefromstring($bytes);
    if($info===false) throw new InvalidArgumentException('Not a valid image.');
    $mime=(string)($info['mime']??'');
    if(!in_array($mime,['image/png','image/jpeg','image/webp','image/gif'],true))
        throw new InvalidArgumentException('Only PNG, JPEG, WebP or GIF images are accepted.');
    $finfo=(new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
    if($finfo!==$mime) throw new InvalidArgumentException('Image content does not match its type.');
    $w=(int)$info[0]; $h=(int)$info[1]; $max=(int)cfg('max_dimension',8000);
    if($w<1||$h<1||$w>$max||$h>$max) throw new InvalidArgumentException("Image dimensions must be within {$max}x{$max}.");
    return [$mime,$w,$h];
}
function validate_annotations(string $json): string {
    if(strlen($json)>(int)cfg('max_annotations_bytes',512*1024)) throw new InvalidArgumentException('Annotation data too large.');
    if(trim($json)==='') return '[]';
    $data=json_decode($json,true);
    if(!is_array($data)||!array_is_list($data)) throw new InvalidArgumentException('Annotations must be a JSON array.');
    $types=['arrow','line','rect','ellipse','pen','highlight','text','blur','pixelate','step'];
    foreach($data as $a){
        if(!is_array($a)||!in_array($a['type']??'',$types,true)) throw new InvalidArgumentException('Invalid annotation object.');
    }
    return json_encode($data,JSON_UNESCAPED_SLASHES);
}
/** Save (create or update) a project. $imageBytes = flattened PNG/JPEG from the editor. */
function save_project(int $uid,string $title,string $imageBytes,string $annotationsJson,?int $projectId=null,?int $expiryDays=null,?string $baseBytes=null): array {
    $user=one('SELECT * FROM users WHERE id=? AND is_active=1',[$uid]); if(!$user) throw new RuntimeException('Account not found.');
    [$mime,$w,$h]=validate_image_bytes($imageBytes);
    if($baseBytes!==null) validate_image_bytes($baseBytes);
    $ann=validate_annotations($annotationsJson);
    $title=mb_substr(trim($title)!==''?trim($title):'Untitled screenshot',0,180);
    $expires=$expiryDays!==null?gmdate('Y-m-d H:i:s',time()+max(1,$expiryDays)*86400):null;
    if($projectId!==null){
        $p=owned_project($uid,$projectId); if(!$p) throw new InvalidArgumentException('Project not found or not yours.');
        $dest=project_path($p);
        if(file_put_contents($dest,$imageBytes)===false) throw new RuntimeException('Could not write project image.');
        chmod($dest,0600);
        if($baseBytes!==null){
            $baseName=!empty($p['base_stored_name'])?basename((string)$p['base_stored_name']):bin2hex(random_bytes(24)).'.bin';
            file_put_contents(storage_dir().'/'.$baseName,$baseBytes); chmod(storage_dir().'/'.$baseName,0600);
            q('UPDATE projects SET base_stored_name=? WHERE id=?',[$baseName,$projectId]);
        }
        q('UPDATE projects SET title=?,mime=?,size_bytes=?,width=?,height=?,annotations_json=?,expires_at=?,updated_at=? WHERE id=?',
          [$title,$mime,strlen($imageBytes),$w,$h,$ann,$expires,now(),$projectId]);
        audit($uid,'project.update',$title);
        return one('SELECT * FROM projects WHERE id=?',[$projectId]);
    }
    $plan=user_plan($user);
    $count=(int)one("SELECT COUNT(*) c FROM projects WHERE user_id=? AND status='active'",[$uid])['c'];
    if($count>=(int)$plan['max_projects']) throw new InvalidArgumentException('Project limit reached for your plan ('.(int)$plan['max_projects'].', sample plans). Delete a project or upgrade.');
    $stored=bin2hex(random_bytes(24)).'.bin'; $dest=storage_dir().'/'.$stored;
    if(file_put_contents($dest,$imageBytes)===false) throw new RuntimeException('Could not write project image.');
    chmod($dest,0600);
    $baseName='';
    if($baseBytes!==null){ $baseName=bin2hex(random_bytes(24)).'.bin';
        file_put_contents(storage_dir().'/'.$baseName,$baseBytes); chmod(storage_dir().'/'.$baseName,0600); }
    q('INSERT INTO projects(user_id,title,stored_name,base_stored_name,mime,size_bytes,width,height,annotations_json,status,expires_at,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)',
      [$uid,$title,$stored,$baseName,$mime,strlen($imageBytes),$w,$h,$ann,'active',$expires,now(),now()]);
    $p=one('SELECT * FROM projects WHERE id=?',[(int)db()->lastInsertId()]);
    audit($uid,'project.create',$title);
    return $p;
}
function owned_project(int $uid,int $pid): ?array { return one("SELECT * FROM projects WHERE id=? AND user_id=? AND status<>'deleted'",[$pid,$uid]); }
function delete_project(array $p): void {
    $path=project_path($p); if(is_file($path)) unlink($path);
    if(!empty($p['base_stored_name'])){ $bp=storage_dir().'/'.basename((string)$p['base_stored_name']); if(is_file($bp)) unlink($bp); }
    q("UPDATE projects SET status='deleted',updated_at=? WHERE id=?",[now(),(int)$p['id']]);
    q('UPDATE share_links SET revoked_at=? WHERE project_id=? AND revoked_at IS NULL',[now(),(int)$p['id']]);
    audit((int)$p['user_id'],'project.delete',(string)$p['title']);
}
function send_project_image(array $p,bool $download=false): void {
    $path=project_path($p); if(!is_file($path)) throw new RuntimeException('Project image is missing.');
    $ext=['image/png'=>'png','image/jpeg'=>'jpg','image/webp'=>'webp','image/gif'=>'gif'][$p['mime']]??'png';
    $name=preg_replace('/[^A-Za-z0-9._-]+/','-',(string)$p['title']).'.'.$ext;
    header('Content-Type: '.$p['mime']);
    header('Content-Disposition: '.($download?'attachment':'inline').'; filename="'.rawurlencode($name).'"');
    header('Content-Length: '.filesize($path));
    header('X-Content-Type-Options: nosniff');
    header("Content-Security-Policy: sandbox; default-src 'none'");
    header('Cache-Control: private, no-store');
    readfile($path);
}

function send_project_base_image(array $p): void {
    if(empty($p['base_stored_name'])){ send_project_image($p); return; }
    $path=storage_dir().'/'.basename((string)$p['base_stored_name']);
    if(!is_file($path)) throw new RuntimeException('Base image is missing.');
    header('Content-Type: image/png'); header('Content-Disposition: inline; filename="base.png"');
    header('Content-Length: '.filesize($path)); header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store'); readfile($path);
}
/* ---------- share links ---------- */
function create_share_link(int $uid,int $projectId,?int $expiryDays): array {
    $p=owned_project($uid,$projectId); if(!$p||$p['status']!=='active') throw new InvalidArgumentException('Project not found or unavailable.');
    if($expiryDays!==null&&($expiryDays<1||$expiryDays>365)) throw new InvalidArgumentException('Expiry must be 1–365 days.');
    $token=new_token();
    q('INSERT INTO share_links(owner_id,project_id,token_hash,expires_at,revoked_at,view_count,created_at) VALUES(?,?,?,?,NULL,0,?)',
      [$uid,$projectId,token_hash($token),$expiryDays!==null?gmdate('Y-m-d H:i:s',time()+$expiryDays*86400):null,now()]);
    $lid=(int)db()->lastInsertId();
    audit($uid,'share.create','project #'.$projectId);
    return ['link'=>one('SELECT * FROM share_links WHERE id=?',[$lid]),'token'=>$token];
}
function link_by_token(string $token): ?array {
    if($token===''||strlen($token)>200) return null;
    return one('SELECT * FROM share_links WHERE token_hash=?',[token_hash($token)]);
}
function link_state(array $l): string {
    if(!empty($l['revoked_at'])) return 'revoked';
    if(!empty($l['expires_at'])&&$l['expires_at']<=now()) return 'expired';
    return 'active';
}
function revoke_link(int $uid,int $lid): bool {
    $st=q('UPDATE share_links SET revoked_at=? WHERE id=? AND owner_id=? AND revoked_at IS NULL',[now(),$lid,$uid]);
    if($st->rowCount()) audit($uid,'share.revoke','link #'.$lid);
    return $st->rowCount()>0;
}
function cron_cleanup(): array {
    $out=['expired_resets'=>0,'old_attempts'=>0,'expired_projects'=>0,'purged_files'=>0];
    $out['expired_resets']=q('DELETE FROM password_resets WHERE expires_at<?',[now()])->rowCount();
    $out['old_attempts']=q('DELETE FROM login_attempts WHERE created_at<?',[gmdate('Y-m-d H:i:s',time()-30*86400)])->rowCount();
    foreach(all("SELECT * FROM projects WHERE status='active' AND expires_at IS NOT NULL AND expires_at<?",[now()]) as $p){
        delete_project($p); $out['expired_projects']++;
    }
    foreach(all("SELECT * FROM projects WHERE status='deleted'") as $p){ $path=project_path($p); if(is_file($path)){unlink($path);$out['purged_files']++;} }
    return $out;
}
