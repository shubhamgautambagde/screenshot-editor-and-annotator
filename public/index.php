<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
start_session();
$r=(string)($_GET['r']??'home');
$user=current_user();
function flash(string $m,string $t='ok'): void { $_SESSION['flash']=[$t,$m]; }
function redirect(string $to): never { header('Location: ?r='.$to); exit; }
function require_user(): array { global $user; if(!$user){ flash('Please log in first.','err'); redirect('login'); } return $user; }
function require_admin(): array { $u=require_user(); if(!(int)$u['is_admin']){ http_response_code(403); layout('Forbidden','<h1>403</h1><p>Admin access only.</p>'); exit; } return $u; }
function check_csrf(): void { if(!csrf_ok()){ http_response_code(419); layout('Session expired','<h1>419</h1><p>Invalid or expired form token. Go back and retry.</p>'); exit; } }
function share_url(string $token): string { $b=(string)cfg('base_url',''); if($b!=='') return rtrim($b,'/').'/?r=share&t='.rawurlencode($token);
    $https=(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'); return ($https?'https':'http').'://'.($_SERVER['HTTP_HOST']??'localhost').($_SERVER['SCRIPT_NAME']??'/index.php').'?r=share&t='.rawurlencode($token); }
function layout(string $title,string $body,bool $editor=false): void {
    global $user; $app=e(cfg('app_name'));
    $nav='<a href="?r=home">Home</a> <a href="?r=editor">Editor</a> <a href="?r=features">Features</a> <a href="?r=pricing">Pricing</a> <a href="?r=faq">FAQ</a> ';
    if($user){ $nav.='<a href="?r=dashboard">Dashboard</a> <a href="?r=projects">My projects</a> ';
        if((int)$user['is_admin']) $nav.='<a href="?r=admin">Admin</a> ';
        $nav.='<a href="?r=profile">Profile</a> <form method="post" action="?r=logout" class="inline">'.csrf_field().'<button>Log out ('.e($user['name']).')</button></form>';
    } else $nav.='<a href="?r=login">Log in</a> <a class="btn" href="?r=register">Create account</a>';
    $flash=''; if(!empty($_SESSION['flash'])){ [$t,$m]=$_SESSION['flash']; unset($_SESSION['flash']); $flash='<p class="flash '.e($t).'">'.e($m).'</p>'; }
    $demo=is_demo()?'<p class="demo">DEMO MODE — SQLite fallback, sample data only. Configure MySQL in config/config.php for production. Email and payments are NOT connected.</p>':'';
    $scripts=$editor?'<script src="assets/editor-core.js"></script><script src="assets/editor.js" defer></script>':'<script src="assets/app.js" defer></script>';
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
      .'<title>'.e($title).' · '.$app.'</title><meta name="description" content="Annotate screenshots in your browser: arrows, text, shapes, blur and pixelate redaction, export PNG/JPEG. Guest mode uploads nothing.">'
      .'<link rel="stylesheet" href="assets/style.css"></head><body><header><a class="brand" href="?r=home">'.$app.'</a><nav>'.$nav.'</nav></header>'
      .'<main'.($editor?' class="wide"':'').'>'.$demo.$flash.$body.'</main><footer><a href="?r=privacy">Privacy</a> · <a href="?r=terms">Terms</a> · <a href="?r=faq">Help</a>'
      .'<p>Placeholder brand — owner to rename. Guest editing is local-only: nothing is uploaded unless you save a project.</p></footer>'
      .$scripts.'</body></html>';
}
function err_page(int $code,string $msg): never { http_response_code($code); layout((string)$code,'<h1>'.$code.'</h1><p>'.e($msg).'</p><p><a href="?r=home">Home</a></p>'); exit; }
function editor_html(?array $project=null): string {
    global $user;
    $tools=[['select','Select / move (V)'],['crop','Crop (C)'],['arrow','Arrow (A)'],['line','Line (L)'],
      ['rect','Rectangle (R)'],['ellipse','Ellipse (E)'],['pen','Pen (P)'],['highlight','Highlighter (H)'],
      ['text','Text (T)'],['blur','Blur redact (B)'],['pixelate','Pixelate redact (X)'],['step','Step marker (N)']];
    $tb=''; foreach($tools as [$id,$label]) $tb.='<button type="button" data-tool="'.$id.'"'.($id==='arrow'?' class="active"':'').'>'.e($label).'</button>';
    $colors=''; foreach(['#e03131','#f08c00','#2f9e44','#1971c2','#7048e8','#000000','#ffffff'] as $c)
        $colors.='<button type="button" data-color="'.$c.'" style="background:'.$c.'" aria-label="Color '.$c.'" class="swatch"></button>';
    $save=$user
      ? '<label>Project title <input id="project-title" value="'.e($project['title']??'').'" placeholder="Untitled screenshot"></label>'
        .'<label>Auto-delete after <select id="project-expiry"><option value="">Never</option><option value="7">7 days</option><option value="30">30 days</option><option value="90">90 days</option></select></label>'
        .'<button type="button" id="btn-save" class="btn" data-csrf="'.e(csrf_token()).'">Save project</button>'
      : '<p class="muted">Guest mode: editing is local-only, nothing is uploaded. <a href="?r=register">Create an account</a> to save projects and share links.</p>';
    $attrs='';
    if($project){ $attrs=' data-project-id="'.(int)$project['id'].'" data-image-url="?r=project-base-image&amp;id='.(int)$project['id'].'"'; }
    $ann=$project?'<script type="application/json" id="saved-annotations">'.json_encode(json_decode((string)$project['annotations_json'],true)?:[],JSON_HEX_TAG|JSON_HEX_AMP).'</script>':'';
    return '<h1>Screenshot editor'.($project?' — '.e($project['title']):'').'</h1>'
      .'<div class="editor-bar"><label>Open image <input type="file" id="file-input" accept="image/*"></label>'
      .'<label>Blank canvas <select id="blank-preset"><option value="800x600">800×600</option><option value="1280x720" selected>1280×720</option><option value="1920x1080">1920×1080</option><option value="1080x1080">1080×1080</option></select></label>'
      .'<button type="button" id="btn-blank">New blank</button>'
      .'<span class="muted">…or drag &amp; drop an image, or paste with Ctrl+V.</span></div>'
      .'<div class="editor-bar" role="toolbar" aria-label="Tools">'.$tb.'</div>'
      .'<div class="editor-bar"><span>Color '.$colors.' <input type="color" id="custom-color" value="#e03131" aria-label="Custom color"></span>'
      .'<label>Stroke <input type="range" id="stroke-width" min="1" max="24" value="4"></label>'
      .'<label>Font size <input type="range" id="font-size" min="12" max="72" value="24"></label>'
      .'<label class="check"><input type="checkbox" id="text-bg" checked> Text background pill</label></div>'
      .'<div class="editor-bar"><button type="button" id="btn-undo">Undo</button><button type="button" id="btn-redo">Redo</button>'
      .'<button type="button" id="btn-delete">Delete selected</button><button type="button" id="btn-clear">Clear all</button>'
      .'<button type="button" id="btn-zoom-out">Zoom −</button><span id="zoom-label">100%</span>'
      .'<button type="button" id="btn-zoom-in">Zoom +</button><button type="button" id="btn-zoom-fit">Fit</button></div>'
      .'<div id="canvas-wrap"><canvas id="editor-canvas" width="1280" height="720"'.$attrs.'></canvas></div>'
      .'<p id="editor-status" aria-live="polite"></p>'
      .'<div class="editor-bar"><button type="button" id="btn-export-png" class="btn">Export PNG</button>'
      .'<button type="button" id="btn-export-jpeg" class="btn ghost">Export JPEG</button>'
      .'<button type="button" id="btn-copy">Copy image</button>'.$save.'</div>'
      .'<details><summary>Keyboard shortcuts</summary><ul>'
      .'<li>Ctrl+Z undo · Ctrl+Y / Ctrl+Shift+Z redo · Ctrl+S export PNG · Delete removes selected annotation</li>'
      .'<li>V select · C crop · A arrow · L line · R rectangle · E ellipse · P pen · H highlighter · T text · B blur · X pixelate · N step marker</li>'
      .'<li>+ / − zoom · Ctrl+V paste image from clipboard</li></ul></details>'
      .'<p class="muted">Blur/pixelate redaction destroys the underlying pixels in the exported image. Keep your original private if it contains sensitive data.</p>'
      .$ann;
}

/* ---------- public pages ---------- */
if($r==='home'){
    layout('Home','<section class="hero"><h1>Annotate screenshots, right in your browser</h1>'
      .'<p>Arrows, shapes, text, numbered steps, and real blur/pixelate redaction. Works as a guest — <strong>nothing is uploaded</strong> in local-only mode. Create an account only if you want saved projects and share links.</p>'
      .'<p><a class="btn" href="?r=editor">Open the editor</a> <a class="btn ghost" href="?r=pricing">Sample pricing</a></p></section>'
      .'<section class="grid">'
      .'<article class="card"><h2>Private by default</h2><p>Paste (Ctrl+V), drag-drop or open a file. Editing and export happen on your device.</p></article>'
      .'<article class="card"><h2>Real redaction</h2><p>Blur and pixelate manipulate the actual pixels, so exported images do not contain the hidden detail.</p></article>'
      .'<article class="card"><h2>Saved projects</h2><p>With an account: save the flattened image plus editable annotations, reopen, rename, expire, delete, and share via expiring revocable links.</p></article>'
      .'</section>'.editor_html(),true); exit;
}
if($r==='editor'){ layout('Editor',editor_html(),true); exit; }
if($r==='features'){ layout('Features','<h1>Features</h1><ul>'
  .'<li>Intake: file upload, drag-drop, clipboard paste (Ctrl+V), blank canvas presets.</li>'
  .'<li>Tools: crop, arrow, line, rectangle, ellipse, freehand pen, translucent highlighter, text (size/color/background pill), blur + pixelate redaction, numbered step markers, color palette + custom color, stroke width.</li>'
  .'<li>Vector annotations over the base image: undo/redo history, select/move/delete, clear-all with confirm, zoom + fit.</li>'
  .'<li>Export PNG/JPEG download; copy image to clipboard where the browser supports it (graceful fallback message otherwise).</li>'
  .'<li>Accounts: saved projects (flattened image + base image + annotation JSON, private storage, ownership checks), share links with expiry/revoke.</li>'
  .'<li>Not connected: email, payments, cloud sync, OCR/AI. Pricing is sample.</li></ul>'); exit; }
if($r==='pricing'){
    $rows=''; foreach(all('SELECT * FROM plans ORDER BY price_monthly') as $p)
        $rows.='<article class="card"><h2>'.e($p['name']).'</h2><p class="price">'.e($p['currency']).' '.e(number_format((float)$p['price_monthly'],2)).'/month</p><ul><li>Full editor (also free as guest)</li><li>Saved projects: '.(int)$p['max_projects'].'</li><li>Share links with expiry/revoke</li></ul></article>';
    layout('Pricing','<h1>Pricing (SAMPLE)</h1><p class="warn">Sample pricing only — owner must set real prices. No payment gateway is connected; the editor itself is free for guests.</p><section class="grid">'.$rows.'</section>'); exit;
}
if($r==='faq'){ layout('FAQ','<h1>FAQ</h1>'
  .'<h2>Is my screenshot uploaded?</h2><p>Not in guest mode. Editing/export are local. Only when a logged-in user clicks “Save project” is the image sent to the server (private storage).</p>'
  .'<h2>Does redaction really remove data?</h2><p>Yes — blur/pixelate alter the pixels during rendering, and export flattens everything. The original file on your device is unchanged, so keep it private.</p>'
  .'<h2>Why can\'t I copy the image?</h2><p>Some browsers block clipboard image writes; use Export PNG instead. The editor tells you when this happens.</p>'
  .'<h2>Can I re-edit a saved project?</h2><p>Yes. The base image and annotation list are saved, so annotations are restored as editable objects.</p>'); exit; }
if($r==='privacy'||$r==='terms'){ $t=$r==='privacy'?'Privacy Policy':'Terms of Service';
    layout($t,'<h1>'.$t.' (placeholder — owner review required)</h1><p>This is placeholder text. The owner must replace it with reviewed legal text before launch.</p><p>Placeholder points: guest editing is local-only; saved projects store images + annotations privately; share-link holders can view/download; retention/expiry; user responsibility for content.</p>'); exit; }

/* ---------- auth ---------- */
if($r==='register'){
    if($_SERVER['REQUEST_METHOD']==='POST'){ check_csrf();
        try{ $u=create_user((string)($_POST['name']??''),(string)($_POST['email']??''),(string)($_POST['password']??''));
            session_regenerate_id(true); $_SESSION['uid']=(int)$u['id']; flash('Welcome!'.((int)$u['is_admin']?' You are the first user, so you are admin.':'')); redirect('dashboard');
        }catch(Throwable $ex){ flash($ex->getMessage(),'err'); redirect('register'); } }
    layout('Register','<h1>Create account</h1><p>Accounts are only needed for saved projects and share links — the editor works as a guest.</p><form method="post">'.csrf_field()
      .'<label>Name <input name="name" required maxlength="120"></label><label>Email <input type="email" name="email" required></label>'
      .'<label>Password (min 8) <input type="password" name="password" required minlength="8"></label>'
      .'<button class="btn">Register</button></form><p>Already registered? <a href="?r=login">Log in</a></p>'); exit;
}
if($r==='login'){
    if($_SERVER['REQUEST_METHOD']==='POST'){ check_csrf();
        try{ $u=attempt_login((string)($_POST['email']??''),(string)($_POST['password']??''));
            if(!$u){ flash('Invalid email or password.','err'); redirect('login'); }
            session_regenerate_id(true); $_SESSION['uid']=(int)$u['id']; audit((int)$u['id'],'user.login'); redirect('dashboard');
        }catch(Throwable $ex){ flash($ex->getMessage(),'err'); redirect('login'); } }
    layout('Log in','<h1>Log in</h1><form method="post">'.csrf_field()
      .'<label>Email <input type="email" name="email" required></label><label>Password <input type="password" name="password" required></label>'
      .'<button class="btn">Log in</button></form><p><a href="?r=forgot">Forgot password?</a> · <a href="?r=register">Create account</a></p>'); exit;
}
if($r==='logout'&&$_SERVER['REQUEST_METHOD']==='POST'){ check_csrf(); $_SESSION=[]; session_destroy(); header('Location: ?r=home'); exit; }
if($r==='forgot'){
    $msg='';
    if($_SERVER['REQUEST_METHOD']==='POST'){ check_csrf();
        $email=mb_strtolower(trim((string)($_POST['email']??''))); $u=one('SELECT * FROM users WHERE email=?',[$email]);
        if($u){ $tok=new_token(); q('INSERT INTO password_resets(user_id,token_hash,expires_at,created_at) VALUES(?,?,?,?)',[(int)$u['id'],token_hash($tok),gmdate('Y-m-d H:i:s',time()+3600),now()]);
            $link='?r=reset&t='.rawurlencode($tok);
            $msg=is_demo()?'<p class="warn">DEMO: email is NOT connected, so the reset link is shown here: <a href="'.e($link).'">'.e($link).'</a> (expires in 1 hour)</p>'
                          :'<p>Email is NOT connected on this server, so no reset email was sent. Ask the owner/admin.</p>';
        } else $msg='<p>If that email is registered, reset instructions would follow. (Email is NOT connected.)</p>';
    }
    layout('Forgot password','<h1>Forgot password</h1>'.$msg.'<form method="post">'.csrf_field().'<label>Email <input type="email" name="email" required></label><button class="btn">Request reset</button></form>'); exit;
}
if($r==='reset'){
    $tok=(string)($_GET['t']??$_POST['t']??'');
    $row=$tok!==''?one('SELECT * FROM password_resets WHERE token_hash=? AND used_at IS NULL AND expires_at>?',[token_hash($tok),now()]):null;
    if(!$row) err_page(400,'Reset link is invalid or expired.');
    if($_SERVER['REQUEST_METHOD']==='POST'){ check_csrf();
        $pw=(string)($_POST['password']??''); if(strlen($pw)<8){ flash('Password must be at least 8 characters.','err'); header('Location: ?r=reset&t='.rawurlencode($tok)); exit; }
        q('UPDATE users SET password_hash=?,updated_at=? WHERE id=?',[password_hash($pw,PASSWORD_DEFAULT),now(),(int)$row['user_id']]);
        q('UPDATE password_resets SET used_at=? WHERE id=?',[now(),(int)$row['id']]);
        flash('Password updated. Log in.'); redirect('login'); }
    layout('Reset password','<h1>Reset password</h1><form method="post">'.csrf_field().'<input type="hidden" name="t" value="'.e($tok).'"><label>New password <input type="password" name="password" required minlength="8"></label><button class="btn">Set password</button></form>'); exit;
}
if($r==='profile'){ $u=require_user();
    if($_SERVER['REQUEST_METHOD']==='POST'){ check_csrf();
        $name=trim((string)($_POST['name']??'')); if(mb_strlen($name)>=2) q('UPDATE users SET name=?,updated_at=? WHERE id=?',[$name,now(),(int)$u['id']]);
        $pw=(string)($_POST['password']??'');
        if($pw!==''){ if(strlen($pw)<8){ flash('Password must be at least 8 characters.','err'); redirect('profile'); }
            if(!password_verify((string)($_POST['current_password']??''),(string)$u['password_hash'])){ flash('Current password is wrong.','err'); redirect('profile'); }
            q('UPDATE users SET password_hash=? WHERE id=?',[password_hash($pw,PASSWORD_DEFAULT),(int)$u['id']]); }
        flash('Profile saved.'); redirect('profile'); }
    $plan=user_plan($u);
    layout('Profile','<h1>Profile</h1><p>Email: '.e($u['email']).' · Plan: '.e($plan['name']).' (sample, max '.(int)$plan['max_projects'].' projects)</p>'
      .'<form method="post">'.csrf_field().'<label>Name <input name="name" value="'.e($u['name']).'" required></label>'
      .'<label>Current password (to change password) <input type="password" name="current_password"></label>'
      .'<label>New password <input type="password" name="password" minlength="8"></label><button class="btn">Save</button></form>'); exit;
}

/* ---------- dashboard / projects ---------- */
if($r==='dashboard'){ $u=require_user(); $uid=(int)$u['id']; $plan=user_plan($u);
    $pc=(int)one("SELECT COUNT(*) c FROM projects WHERE user_id=? AND status='active'",[$uid])['c'];
    $lc=(int)one('SELECT COUNT(*) c FROM share_links WHERE owner_id=? AND revoked_at IS NULL',[$uid])['c'];
    $vc=(int)one('SELECT COALESCE(SUM(view_count),0) s FROM share_links WHERE owner_id=?',[$uid])['s'];
    $bytes=(int)one("SELECT COALESCE(SUM(size_bytes),0) s FROM projects WHERE user_id=? AND status='active'",[$uid])['s'];
    layout('Dashboard','<h1>Dashboard</h1><section class="grid">'
      .'<article class="card"><h2>'.$pc.'</h2><p>Saved projects (plan max '.(int)$plan['max_projects'].')</p></article>'
      .'<article class="card"><h2>'.$lc.'</h2><p>Live share links</p></article>'
      .'<article class="card"><h2>'.$vc.'</h2><p>Share-link views</p></article>'
      .'<article class="card"><h2>'.e(fmt_bytes($bytes)).'</h2><p>Project storage</p></article></section>'
      .'<p><a class="btn" href="?r=editor">Open editor</a> <a class="btn ghost" href="?r=projects">My projects</a></p>'
      .'<p class="muted">Email NOT connected · Payments NOT connected (sample plans) · No cloud sync/OCR/AI.</p>'); exit;
}
if($r==='api-save-project'){ $u=require_user();
    header('Content-Type: application/json');
    if($_SERVER['REQUEST_METHOD']!=='POST'){ http_response_code(405); echo json_encode(['ok'=>false,'error'=>'POST only']); exit; }
    if(!csrf_ok()){ http_response_code(419); echo json_encode(['ok'=>false,'error'=>'Invalid CSRF token']); exit; }
    try{
        $bytes=null;
        if(!empty($_FILES['image'])&&($_FILES['image']['error']??1)===UPLOAD_ERR_OK)
            $bytes=(string)file_get_contents((string)$_FILES['image']['tmp_name']);
        elseif(!empty($_POST['image_data'])){
            $d=(string)$_POST['image_data'];
            if(preg_match('#^data:image/(png|jpeg|webp|gif);base64,(.+)$#s',$d,$m)) $bytes=base64_decode($m[2],true)?:null;
        }
        if($bytes===null||$bytes==='') throw new InvalidArgumentException('No image data received.');
        $baseBytes=null;
        if(!empty($_FILES['base_image'])&&($_FILES['base_image']['error']??1)===UPLOAD_ERR_OK)
            $baseBytes=(string)file_get_contents((string)$_FILES['base_image']['tmp_name']);
        $p=save_project((int)$u['id'],(string)($_POST['title']??''),$bytes,(string)($_POST['annotations']??'[]'),
            !empty($_POST['project_id'])?(int)$_POST['project_id']:null,
            !empty($_POST['expiry_days'])?(int)$_POST['expiry_days']:null,$baseBytes);
        echo json_encode(['ok'=>true,'id'=>(int)$p['id'],'title'=>$p['title']]);
    }catch(Throwable $ex){ http_response_code(422); echo json_encode(['ok'=>false,'error'=>$ex->getMessage()]); }
    exit;
}
if($r==='projects'){ $u=require_user();
    $b='<h1>My projects</h1>';
    if(!empty($_SESSION['new_link'])){ $nl=$_SESSION['new_link']; unset($_SESSION['new_link']);
        $b.='<p class="warn">Copy this share link now — the token is shown only once (only its hash is stored):<br><input readonly size="80" value="'.e(share_url((string)$nl['token'])).'" onclick="this.select()"></p>'; }
    $rows=all("SELECT * FROM projects WHERE user_id=? AND status<>'deleted' ORDER BY id DESC LIMIT 200",[(int)$u['id']]);
    if(!$rows) $b.='<p>No saved projects yet. <a href="?r=editor">Open the editor</a>, annotate, then Save project.</p>';
    else { $b.='<div class="tablewrap"><table><tr><th>Preview</th><th>Title</th><th>Size</th><th>Dimensions</th><th>Status</th><th>Expires (UTC)</th><th>Updated (UTC)</th><th>Actions</th></tr>';
        foreach($rows as $p) $b.='<tr><td><img src="?r=project-image&amp;id='.(int)$p['id'].'" alt="" width="96" loading="lazy"></td>'
          .'<td>'.e($p['title']).'</td><td>'.e(fmt_bytes($p['size_bytes'])).'</td><td>'.(int)$p['width'].'×'.(int)$p['height'].'</td><td>'.e($p['status']).'</td>'
          .'<td>'.e($p['expires_at']??'never').'</td><td>'.e($p['updated_at']).'</td><td>'
          .'<a href="?r=project-edit&id='.(int)$p['id'].'">Re-edit</a> <a href="?r=project-download&id='.(int)$p['id'].'">Download</a>'
          .'<form method="post" action="?r=project-rename" class="inline">'.csrf_field().'<input type="hidden" name="id" value="'.(int)$p['id'].'"><input name="title" value="'.e($p['title']).'" size="14" aria-label="New title"><button>Rename</button></form>'
          .'<form method="post" action="?r=project-share" class="inline">'.csrf_field().'<input type="hidden" name="id" value="'.(int)$p['id'].'"><select name="expiry_days"><option value="7">7d</option><option value="30" selected>30d</option><option value="">No expiry</option></select><button>Share link</button></form>'
          .'<form method="post" action="?r=project-delete" class="inline" onsubmit="return confirm(\'Delete this project permanently?\')">'.csrf_field().'<input type="hidden" name="id" value="'.(int)$p['id'].'"><button>Delete</button></form>'
          .'</td></tr>';
        $b.='</table></div>'; }
    $links=all('SELECT l.*,p.title FROM share_links l JOIN projects p ON p.id=l.project_id WHERE l.owner_id=? ORDER BY l.id DESC LIMIT 100',[(int)$u['id']]);
    if($links){ $b.='<h2>Share links</h2><div class="tablewrap"><table><tr><th>Project</th><th>State</th><th>Views</th><th>Expires (UTC)</th><th>Action</th></tr>';
        foreach($links as $l) $b.='<tr><td>'.e($l['title']).'</td><td>'.e(link_state($l)).'</td><td>'.(int)$l['view_count'].'</td><td>'.e($l['expires_at']??'never').'</td><td>'
          .'<form method="post" action="?r=link-revoke" class="inline">'.csrf_field().'<input type="hidden" name="id" value="'.(int)$l['id'].'"><button>Revoke</button></form></td></tr>';
        $b.='</table></div>'; }
    layout('My projects',$b); exit;
}
if($r==='project-edit'){ $u=require_user();
    $p=owned_project((int)$u['id'],(int)($_GET['id']??0)); if(!$p||$p['status']!=='active') err_page(404,'Project not found.');
    layout('Re-edit project',editor_html($p),true); exit; }
if($r==='project-image'||$r==='project-download'||$r==='project-base-image'){ $u=require_user();
    $p=owned_project((int)$u['id'],(int)($_GET['id']??0)); if(!$p||$p['status']!=='active') err_page(404,'Project not found.');
    try{ if($r==='project-base-image') send_project_base_image($p); else send_project_image($p,$r==='project-download'); }
    catch(Throwable $ex){ err_page(500,$ex->getMessage()); } exit; }
if($r==='project-rename'&&$_SERVER['REQUEST_METHOD']==='POST'){ $u=require_user(); check_csrf();
    $p=owned_project((int)$u['id'],(int)($_POST['id']??0)); if(!$p) err_page(404,'Project not found.');
    $title=mb_substr(trim((string)($_POST['title']??'')),0,180); if($title==='') $title='Untitled screenshot';
    q('UPDATE projects SET title=?,updated_at=? WHERE id=?',[$title,now(),(int)$p['id']]); flash('Renamed.'); redirect('projects'); }
if($r==='project-delete'&&$_SERVER['REQUEST_METHOD']==='POST'){ $u=require_user(); check_csrf();
    $p=owned_project((int)$u['id'],(int)($_POST['id']??0)); if(!$p) err_page(404,'Project not found.');
    delete_project($p); flash('Project deleted; its share links were revoked.'); redirect('projects'); }
if($r==='project-share'&&$_SERVER['REQUEST_METHOD']==='POST'){ $u=require_user(); check_csrf();
    try{ $res=create_share_link((int)$u['id'],(int)($_POST['id']??0),($_POST['expiry_days']??'')!==''?(int)$_POST['expiry_days']:null);
        $_SESSION['new_link']=['id'=>(int)$res['link']['id'],'token'=>$res['token']]; redirect('projects');
    }catch(Throwable $ex){ flash($ex->getMessage(),'err'); redirect('projects'); } }
if($r==='link-revoke'&&$_SERVER['REQUEST_METHOD']==='POST'){ $u=require_user(); check_csrf();
    flash(revoke_link((int)$u['id'],(int)($_POST['id']??0))?'Share link revoked.':'Link not found or already revoked.'); redirect('projects'); }

/* ---------- public share ---------- */
if($r==='share'){
    $tok=(string)($_GET['t']??''); $l=link_by_token($tok); if(!$l) err_page(404,'This share link is invalid.');
    $state=link_state($l);
    if($state!=='active'){ layout('Link unavailable','<h1>Link unavailable</h1><p>This link is '.e($state).'.</p>'); exit; }
    $p=one("SELECT * FROM projects WHERE id=? AND status='active'",[(int)$l['project_id']]);
    if(!$p) err_page(404,'The shared image is no longer available.');
    q('UPDATE share_links SET view_count=view_count+1 WHERE id=?',[(int)$l['id']]);
    layout('Shared screenshot','<h1>'.e($p['title']).'</h1><p>'.(int)$p['width'].'×'.(int)$p['height'].' · '.e(fmt_bytes($p['size_bytes']))
      .' · Link expires: '.e($l['expires_at']??'never').' (UTC)</p>'
      .'<p><img src="?r=share-image&amp;t='.e(rawurlencode($tok)).'" alt="Shared screenshot" style="max-width:100%"></p>'
      .'<form method="post" action="?r=share-download">'.csrf_field().'<input type="hidden" name="t" value="'.e($tok).'"><button class="btn">Download image</button></form>'
      .'<p class="muted">Shared via '.e(cfg('app_name')).'. <a href="?r=editor">Annotate your own screenshot</a> — guest editing uploads nothing.</p>'); exit;
}
if($r==='share-image'){
    $l=link_by_token((string)($_GET['t']??'')); if(!$l||link_state($l)!=='active') err_page(404,'Link unavailable.');
    $p=one("SELECT * FROM projects WHERE id=? AND status='active'",[(int)$l['project_id']]); if(!$p) err_page(404,'Image unavailable.');
    try{ send_project_image($p,false); }catch(Throwable $ex){ err_page(500,$ex->getMessage()); } exit;
}
if($r==='share-download'&&$_SERVER['REQUEST_METHOD']==='POST'){ check_csrf();
    $l=link_by_token((string)($_POST['t']??'')); if(!$l||link_state($l)!=='active') err_page(410,'Link expired or revoked.');
    $p=one("SELECT * FROM projects WHERE id=? AND status='active'",[(int)$l['project_id']]); if(!$p) err_page(404,'Image unavailable.');
    try{ send_project_image($p,true); }catch(Throwable $ex){ err_page(500,$ex->getMessage()); } exit;
}

/* ---------- admin ---------- */
if($r==='admin'){ require_admin();
    layout('Admin','<h1>Admin</h1><section class="grid">'
      .'<article class="card"><h2>'.(int)one('SELECT COUNT(*) c FROM users')['c'].'</h2><p>Users</p></article>'
      .'<article class="card"><h2>'.(int)one("SELECT COUNT(*) c FROM projects WHERE status='active'")['c'].'</h2><p>Active projects</p></article>'
      .'<article class="card"><h2>'.(int)one('SELECT COUNT(*) c FROM share_links WHERE revoked_at IS NULL')['c'].'</h2><p>Live share links</p></article>'
      .'<article class="card"><h2>'.e(fmt_bytes(one("SELECT COALESCE(SUM(size_bytes),0) s FROM projects WHERE status='active'")['s'])).'</h2><p>Project storage</p></article></section>'
      .'<p><a href="?r=admin-users">Users</a> · <a href="?r=admin-projects">Projects / moderation</a> · <a href="?r=admin-plans">Plans (sample)</a> · <a href="?r=admin-audit">Audit log</a></p>'
      .'<p class="muted">Email: NOT connected. Payments: NOT connected.</p>'); exit;
}
if($r==='admin-users'){ $u=require_admin();
    if($_SERVER['REQUEST_METHOD']==='POST'){ check_csrf(); $id=(int)($_POST['id']??0);
        if($id===(int)$u['id']){ flash('You cannot change your own admin/active status here.','err'); redirect('admin-users'); }
        $act=(string)($_POST['action']??'');
        if($act==='toggle-active') q('UPDATE users SET is_active=1-is_active WHERE id=?',[$id]);
        if($act==='toggle-admin') q('UPDATE users SET is_admin=1-is_admin WHERE id=?',[$id]);
        if($act==='plan') q('UPDATE users SET plan_id=? WHERE id=?',[(int)($_POST['plan_id']??0),$id]);
        audit((int)$u['id'],'admin.user',$act.' user #'.$id); flash('Updated.'); redirect('admin-users'); }
    $plans=all('SELECT * FROM plans ORDER BY price_monthly');
    $b='<h1>Users</h1><div class="tablewrap"><table><tr><th>Name</th><th>Email</th><th>Admin</th><th>Active</th><th>Projects</th><th>Plan</th><th>Actions</th></tr>';
    foreach(all('SELECT * FROM users ORDER BY id LIMIT 200') as $x){
        $opts=''; foreach($plans as $p) $opts.='<option value="'.(int)$p['id'].'"'.((int)$x['plan_id']===(int)$p['id']?' selected':'').'>'.e($p['name']).'</option>';
        $cnt=(int)one("SELECT COUNT(*) c FROM projects WHERE user_id=? AND status='active'",[(int)$x['id']])['c'];
        $b.='<tr><td>'.e($x['name']).'</td><td>'.e($x['email']).'</td><td>'.((int)$x['is_admin']?'yes':'no').'</td><td>'.((int)$x['is_active']?'yes':'no').'</td><td>'.$cnt.'</td>'
          .'<td><form method="post" class="inline">'.csrf_field().'<input type="hidden" name="id" value="'.(int)$x['id'].'"><input type="hidden" name="action" value="plan"><select name="plan_id">'.$opts.'</select><button>Set</button></form></td>'
          .'<td><form method="post" class="inline">'.csrf_field().'<input type="hidden" name="id" value="'.(int)$x['id'].'"><input type="hidden" name="action" value="toggle-active"><button>Toggle active</button></form>'
          .'<form method="post" class="inline">'.csrf_field().'<input type="hidden" name="id" value="'.(int)$x['id'].'"><input type="hidden" name="action" value="toggle-admin"><button>Toggle admin</button></form></td></tr>'; }
    layout('Admin users',$b.'</table></div>'); exit;
}
if($r==='admin-projects'){ $u=require_admin();
    if($_SERVER['REQUEST_METHOD']==='POST'){ check_csrf(); $id=(int)($_POST['id']??0);
        $st=($_POST['action']??'')==='enable'?'active':'disabled';
        q("UPDATE projects SET status=?,updated_at=? WHERE id=? AND status<>'deleted'",[$st,now(),$id]);
        if($st==='disabled') q('UPDATE share_links SET revoked_at=? WHERE project_id=? AND revoked_at IS NULL',[now(),$id]);
        audit((int)$u['id'],'admin.project.'.$st,'project #'.$id); flash('Project '.$st.($st==='disabled'?' and its share links revoked':'').'.'); redirect('admin-projects'); }
    $b='<h1>Projects (moderation)</h1><p class="muted">Metadata only — admins do not view private project images here.</p><div class="tablewrap"><table><tr><th>Title</th><th>Owner</th><th>Size</th><th>Dimensions</th><th>Status</th><th>Action</th></tr>';
    foreach(all("SELECT p.*,u.email FROM projects p JOIN users u ON u.id=p.user_id WHERE p.status<>'deleted' ORDER BY p.id DESC LIMIT 200") as $p)
        $b.='<tr><td>'.e($p['title']).'</td><td>'.e($p['email']).'</td><td>'.e(fmt_bytes($p['size_bytes'])).'</td><td>'.(int)$p['width'].'×'.(int)$p['height'].'</td><td>'.e($p['status']).'</td><td>'
          .'<form method="post" class="inline">'.csrf_field().'<input type="hidden" name="id" value="'.(int)$p['id'].'"><input type="hidden" name="action" value="'.($p['status']==='active'?'disable':'enable').'"><button>'.($p['status']==='active'?'Disable':'Enable').'</button></form></td></tr>';
    layout('Admin projects',$b.'</table></div>'); exit;
}
if($r==='admin-plans'){ $u=require_admin();
    if($_SERVER['REQUEST_METHOD']==='POST'){ check_csrf();
        q('UPDATE plans SET name=?,price_monthly=?,max_projects=? WHERE id=?',
          [mb_substr(trim((string)$_POST['name']),0,80),(float)$_POST['price_monthly'],max(0,(int)$_POST['max_projects']),(int)$_POST['id']]);
        audit((int)$u['id'],'admin.plan','plan #'.(int)$_POST['id']); flash('Plan updated (sample until owner sets real pricing).'); redirect('admin-plans'); }
    $b='<h1>Plans (SAMPLE pricing)</h1><p class="warn">No payment gateway connected.</p>';
    foreach(all('SELECT * FROM plans ORDER BY price_monthly') as $p)
        $b.='<form method="post" class="card">'.csrf_field().'<input type="hidden" name="id" value="'.(int)$p['id'].'">'
          .'<label>Name <input name="name" value="'.e($p['name']).'"></label>'
          .'<label>Price/month ('.e($p['currency']).') <input type="number" step="0.01" name="price_monthly" value="'.e($p['price_monthly']).'"></label>'
          .'<label>Max projects <input type="number" name="max_projects" value="'.(int)$p['max_projects'].'"></label>'
          .'<button class="btn">Save</button></form>';
    layout('Admin plans',$b); exit;
}
if($r==='admin-audit'){ require_admin();
    $b='<h1>Audit log</h1><div class="tablewrap"><table><tr><th>Time (UTC)</th><th>Actor</th><th>Action</th><th>Detail</th></tr>';
    foreach(all('SELECT a.*,u.email FROM audit_logs a LEFT JOIN users u ON u.id=a.actor_id ORDER BY a.id DESC LIMIT 200') as $a)
        $b.='<tr><td>'.e($a['created_at']).'</td><td>'.e($a['email']??'—').'</td><td>'.e($a['action']).'</td><td>'.e($a['detail']).'</td></tr>';
    layout('Audit log',$b.'</table></div>'); exit;
}
err_page(404,'Page not found.');
