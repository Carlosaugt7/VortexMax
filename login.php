<?php
require __DIR__.'/lib/bootstrap.php';start_session();$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
 csrf();rate_limit('admin_login',8,900);$u=trim((string)($_POST['username']??''));$pass=(string)($_POST['password']??'');
 $row=execute('SELECT id,password_hash FROM admins WHERE username=?',[$u])->fetch();
 if($row&&password_verify($pass,$row['password_hash'])){
  session_regenerate_id(true);$_SESSION['admin_id']=$row['id'];$_SESSION['auth_role']='admin';unset($_SESSION['reseller_id']);$_SESSION['auth_stamp']=hash('sha256',$row['password_hash']);$_SESSION['last_seen']=time();$_SESSION['csrf']=bin2hex(random_bytes(32));audit('admin_login','Administrador');header('Location: '.panel_path('/'));exit;
 }
 require_once __DIR__.'/lib/resellers.php';reseller_schema();
 $res=execute('SELECT id,password_hash,role,active,username FROM resellers WHERE username=?',[$u])->fetch();
 if($res&&$res['active']&&password_verify($pass,$res['password_hash'])){
  execute('UPDATE resellers SET last_login=? WHERE id=?',[time(),$res['id']]);
  session_regenerate_id(true);$_SESSION['admin_id']=0;$_SESSION['reseller_id']=(int)$res['id'];$_SESSION['auth_role']=(string)$res['role'];$_SESSION['auth_stamp']=hash('sha256',$res['password_hash']);$_SESSION['last_seen']=time();$_SESSION['csrf']=bin2hex(random_bytes(32));audit('reseller_login',$res['username']);header('Location: '.panel_path('/'));exit;
 }
 $error='Usuário ou senha inválidos.';
}
?><!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Entrar · VORTEX TV</title><link rel="icon" type="image/png" href="<?php echo h(panel_path('/assets/vortex-logo.png?v=vortex-20261124')); ?>"><link rel="stylesheet" href="<?php echo h(panel_path('/assets/admin.css?v=vortex-20261124')); ?>"></head><body class="login"><section class="login-card"><div class="brand"><img src="<?php echo h(panel_brand_logo()); ?>" alt="VORTEX TV"></div><p class="eyebrow">VORTEX TV</p><h1>Gerencie seu aplicativo.</h1><p class="muted">Aparência, suporte e servidores em um só lugar.</p><?php if($error)echo '<div class="notice">'.h($error).'</div>';?><form method="post"><?php echo csrf_field();?><label>Usuário<input name="username" autocomplete="username" required maxlength="100"></label><label>Senha<input type="password" name="password" autocomplete="current-password" required maxlength="256"></label><button>ENTRAR NO PAINEL</button></form><p class="muted">VORTEX TV · Acesso restrito</p></section></body></html>
