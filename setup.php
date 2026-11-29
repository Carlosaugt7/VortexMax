<?php
require __DIR__.'/lib/bootstrap.php';
panel_private_dir();
if(is_file(ROOT.'/private/installed.lock')){http_response_code(404);exit;}
$setup=is_file(ROOT.'/private/install.php')?require ROOT.'/private/install.php':null;
if(!is_file(ROOT.'/private/install.php')){
 $token=bin2hex(random_bytes(32));$file=@fopen(ROOT.'/private/install.php','x');
 if($file){$source="<?php return ['token'=>'".$token."'];\n";$written=fwrite($file,$source);fclose($file);@chmod(ROOT.'/private/install.php',0600);if($written!==strlen($source))throw new PanelStorageException('Não foi possível preparar a instalação. Verifique a escrita na pasta private.');}
 $setup=is_file(ROOT.'/private/install.php')?require ROOT.'/private/install.php':null;
}
if(!is_array($setup)||strlen((string)($setup['token']??''))<32){http_response_code(503);exit('Verifique private/install.php pelo gerenciador de arquivos. O token deve conter pelo menos 32 caracteres. Consulte INSTALACAO.txt.');}
if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){
?><!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Instalar painel VORTEX TV</title><link rel="stylesheet" href="<?php echo h(panel_path('/assets/admin.css?v=vortex-20261121')); ?>"></head><body class="login"><section class="login-card"><div class="brand"><img src="<?php echo h(panel_brand_logo()); ?>" alt="VORTEX TV"></div><h1>Instalar painel</h1><p>Crie o acesso administrativo desta instalação. Copie o token de private/install.php pelo gerenciador de arquivos da hospedagem.</p><form method="post"><label>Token da instalação<input type="password" name="token" required autocomplete="off"></label><label>Usuário<input name="username" required minlength="3" maxlength="100" autocomplete="username"></label><label>Senha<input type="password" name="password" required minlength="10" maxlength="72" autocomplete="new-password"></label><button>Instalar painel</button></form></section></body></html><?php exit;
}
if(!hash_equals((string)$setup['token'],(string)($_POST['token']??''))){http_response_code(403);exit('Token de instalação inválido.');}
$user=trim((string)($_POST['username']??$setup['username']??''));
$password=(string)($_POST['password']??'');
$hash=(string)($setup['password_hash']??'');
if(!preg_match('/^[A-Za-z0-9_.@-]{3,100}$/D',$user)||($hash===''&&(strlen($password)<10||strlen($password)>72))){http_response_code(422);exit('Informe usuário válido e senha de 10 a 72 caracteres.');}
if($password!=='')$hash=password_hash($password,PASSWORD_DEFAULT);
$lock=@fopen(ROOT.'/private/setup.guard','c');
if(!$lock||!flock($lock,LOCK_EX)){http_response_code(503);exit('Verifique a permissão de escrita em private.');}
try{
 if(is_file(ROOT.'/private/installed.lock')){http_response_code(404);exit;}
 db()->beginTransaction();
 try{
  $schema=@file_get_contents(ROOT.'/schema.sql');
  if($schema===false)throw new RuntimeException('Não foi possível ler o schema.sql do painel.');
  db()->exec($schema);
  if((int)execute('SELECT COUNT(*) FROM admins')->fetchColumn()>0)throw new RuntimeException('O painel já possui administrador. Preserve o banco existente.');
  execute('INSERT INTO admins(username,password_hash,created_at) VALUES(?,?,?)',[$user,$hash,time()]);
  $defaults=['app_name'=>'VORTEX TV','theme'=>'VORTEX TV','multiserver_enabled'=>'1','primary_color'=>'#0878f9','secondary_color'=>'#182233','focus_color'=>'#0878f9','footer'=>'SEU CONTEÚDO, SUA EXPERIÊNCIA','weather_city'=>'','logo'=>'','background'=>'','support_name'=>'Suporte VORTEX TV','support_whatsapp'=>'','support_telegram'=>'','support_text'=>'','support_link'=>'','support_qr'=>'','youtube_api_key'=>'','youtube_home_query'=>'MaxFusion','refresh_hours'=>'12','maintenance'=>'0'];
  foreach($defaults as $k=>$v)execute('INSERT INTO settings(name,value) VALUES(?,?)',[$k,$v]);
  audit('installation','Painel portátil 1.1.0');db()->commit();
 }catch(Throwable $error){if(db()->inTransaction())db()->rollBack();throw $error;}
 if(@file_put_contents(ROOT.'/private/installed.lock',date(DATE_ATOM),LOCK_EX)===false)throw new RuntimeException('Não foi possível gravar a trava de instalação. Verifique a permissão de private.');
 if(is_file(ROOT.'/private/install.php')&&!@unlink(ROOT.'/private/install.php'))throw new RuntimeException('Não foi possível remover private/install.php após a instalação. Remova-o manualmente antes de usar o painel.');
}finally{flock($lock,LOCK_UN);fclose($lock);}
json_response(['installed'=>true,'login_url'=>panel_path('/login.php')]);
