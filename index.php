<?php
require __DIR__.'/lib/bootstrap.php';
if(($_GET['page']??'')==='activate'){require __DIR__.'/lib/public_activation.php';exit;}
admin();
require __DIR__.'/lib/customization.php';customization_defaults();server_visibility_schema();
require_once __DIR__.'/lib/device_alias.php';device_alias_schema();
require_once __DIR__.'/lib/remote_activation.php';remote_activation_schema();
require_once __DIR__.'/lib/trials.php';trial_schema();
require_once __DIR__.'/lib/music.php';
require_once __DIR__.'/lib/manual_users.php';manual_schema();
require_once __DIR__.'/lib/server_profiles.php';profiles_schema();
require_once __DIR__.'/lib/resellers.php';reseller_schema();
$pages=['sports'=>'Futebol','music'=>'Música','dashboard'=>'Visão geral','profiles'=>'Perfis e servidores','users'=>'Clientes','finance'=>'Financeiro','resellers'=>'Revendas','backup'=>'Backup e Logs','connection'=>'Conexão do app','activations'=>'Ativações M3U','trials'=>'Teste automático','appearance'=>'Aparência','support'=>'Suporte','servers'=>'Servidores / DNS','profile'=>'Minha conta'];
$page=(string)($_GET['page']??'users');
if($page==='dashboard'){$page='users';$_GET['page']='users';}
if($page==='profiles'){$page='users';$_GET['page']='users';$_GET['accounts']='1';}
if(!isset($pages[$page])){http_response_code(404);exit('Esta área não faz parte deste painel.');}
$adminOnlyPages=['sports','music','servers','trials','appearance','support','connection','backup'];
if(in_array($page,$adminOnlyPages,true))require_admin_only();
if($page==='resellers')require_reseller_manager();
if($_SERVER['REQUEST_METHOD']==='POST'){
 csrf();$action=(string)($_POST['action']??'');$id=(int)($_POST['id']??0);
 $actions=['sports'=>['sports_save'],'music'=>['music_save'],'dashboard'=>[],'profiles'=>['profile_link','profile_toggle'],'users'=>['user_save','user_delete','client_create','client_renew','profile_link','profile_toggle'],'finance'=>['client_renew'],'resellers'=>['reseller_save','reseller_recharge'],'backup'=>[],'connection'=>[],'activations'=>['activation_save','activation_delete'],'trials'=>['trial_config','trial_delete'],'appearance'=>['settings_save','features_save','upload','asset_reset','intro_save'],'support'=>['support_save'],'servers'=>['server_save','server_delete','server_restore','server_probe'],'profile'=>['profile_save']];
 if(!in_array($action,$actions[$page],true)){http_response_code(400);exit('Operação inválida para esta página.');}
 try{
  if($action==='sports_save'){sports_save($_POST);
  }elseif($action==='music_save'){music_save($_POST);
  }elseif($action==='reseller_save'){reseller_create_or_update($id,$_POST);
  }elseif($action==='reseller_recharge'){reseller_recharge($id,(int)($_POST['amount']??0),trim((string)($_POST['note']??'')));
  }elseif($action==='client_create'){client_create_from_panel($_POST);
  }elseif($action==='client_renew'){client_renew($id,(int)($_POST['months']??1));
  }elseif($action==='profile_link'){
   require_admin_only();
   $owner=manual_user((int)($_POST['user_id']??0));$sid=(int)($_POST['server_id']??0);$provider=execute('SELECT * FROM servers WHERE id=? AND active=1',[$sid])->fetch();$login=trim((string)($_POST['provider_username']??''));$secret=(string)($_POST['provider_password']??'');
   if($provider&&trim((string)($_POST['m3u_url']??''))!==''){[$login,$secret]=profile_playlist_credentials((string)$_POST['m3u_url'],$provider['url']);}
   if(!$provider||$login===''||$secret===''||strlen($login)>120||strlen($secret)>200)throw new InvalidArgumentException('Selecione o servidor e informe usuário e senha. A validação será feita pelo aplicativo.');
   profile_store((int)$owner['id'],$sid,$login,$secret);audit('profile_linked',$owner['id'].':'.$sid);
  }elseif($action==='profile_toggle'){
   require_admin_only();
   $owner=manual_user((int)($_POST['user_id']??0));$sid=(int)($_POST['server_id']??0);execute('UPDATE user_servers SET enabled=1-enabled WHERE user_id=? AND server_id=?',[$owner['id'],$sid]);audit('profile_toggled',$owner['id'].':'.$sid);
  }elseif($action==='user_save'){manual_save($id,$_POST);
  }elseif($action==='user_delete'){manual_remove($id);

  }elseif($action==='intro_save'){
   setting_put('intro_enabled',isset($_POST['intro_enabled'])?'1':'0');audit('intro_updated');
  }elseif($action==='server_save'){

   $name=trim((string)($_POST['name']??''));$url=normalize_server((string)($_POST['url']??''));if($name===''||strlen($name)>120)throw new InvalidArgumentException('Informe um nome válido.');$existing=$id?execute('SELECT priority,active FROM servers WHERE id=?',[$id])->fetch():null;$priority=(int)($existing['priority']??10);$active=(int)($existing['active']??1);

   $avatar=profile_avatar_input($_POST,$_FILES['avatar_file']??null);
   if($id)server_update($id,$name,$url,$priority,$active);else execute('INSERT INTO servers(name,url,priority,active,created_at) VALUES(?,?,?,?,?)',[$name,$url,$priority,$active,time()]);profile_metadata($id?:((int)db()->lastInsertId()),['avatar'=>$avatar]);audit('server_saved',$name);


  }elseif($action==='server_probe'){
   $online=profile_probe($id);$_SESSION['notice']=$online?'O endereço respondeu à consulta. Valide também as credenciais da conta.':'O endereço não respondeu à consulta no prazo.';audit('server_probe',(string)$id);
  }elseif($action==='server_delete'){

   server_delete($id);audit('server_deleted',(string)$id);
  }elseif($action==='server_restore'){execute('UPDATE server_visibility SET archived=0 WHERE server_id=?',[$id]);audit('server_restored',(string)$id);

  }elseif($action==='profile_save'){
   rate_limit('profile_update',8,900);
   if(auth_is_admin()){
    $me=execute('SELECT * FROM admins WHERE id=?',[(int)$_SESSION['admin_id']])->fetch();
    if(!$me||!password_verify((string)($_POST['current_password']??''),$me['password_hash']))throw new InvalidArgumentException('Senha atual incorreta.');
    $username=trim((string)($_POST['username']??''));if(!preg_match('/^[A-Za-z0-9_.@-]{3,100}$/',$username))throw new InvalidArgumentException('O usuário deve ter de 3 a 100 caracteres: letras, números, ponto, @, hífen ou sublinhado.');
    $password=(string)($_POST['new_password']??'');$hash=$me['password_hash'];
    if($password!==''){if(strlen($password)<10||strlen($password)>72)throw new InvalidArgumentException('A nova senha deve ter de 10 a 72 caracteres.');if(!hash_equals($password,(string)($_POST['confirm_password']??'')))throw new InvalidArgumentException('A confirmação da senha não confere.');$hash=password_hash($password,PASSWORD_DEFAULT);}
    execute('UPDATE admins SET username=?,password_hash=? WHERE id=?',[$username,$hash,$me['id']]);session_regenerate_id(true);$_SESSION['auth_stamp']=hash('sha256',$hash);$_SESSION['csrf']=bin2hex(random_bytes(32));audit('admin_profile_updated','Administrador');
   }else{
    $me=auth_current_reseller();
    if(!$me||!password_verify((string)($_POST['current_password']??''),$me['password_hash']))throw new InvalidArgumentException('Senha atual incorreta.');
    $password=(string)($_POST['new_password']??'');$hash=$me['password_hash'];
    if($password!==''){if(strlen($password)<6||strlen($password)>72)throw new InvalidArgumentException('A nova senha deve ter de 6 a 72 caracteres.');if(!hash_equals($password,(string)($_POST['confirm_password']??'')))throw new InvalidArgumentException('A confirmação da senha não confere.');$hash=password_hash($password,PASSWORD_DEFAULT);}
    execute('UPDATE resellers SET password_hash=? WHERE id=?',[$hash,(int)$me['id']]);session_regenerate_id(true);$_SESSION['auth_stamp']=hash('sha256',$hash);$_SESSION['csrf']=bin2hex(random_bytes(32));audit('reseller_profile_updated',$me['username']);
   }
  }elseif($action==='support_save'){
   $phone=support_phone((string)($_POST['support_phone']??''));$name=trim((string)($_POST['support_name']??''));$text=trim((string)($_POST['support_text']??''));$telegram=ltrim(trim((string)($_POST['support_telegram_user']??'')),'@');
   if($name===''||mb_strlen($name)>120||mb_strlen($text)>2000)throw new InvalidArgumentException('Informe o nome do suporte (até 120 caracteres) e uma mensagem de até 2.000 caracteres.');
   if($telegram!==''&&!preg_match('/^[A-Za-z][A-Za-z0-9_]{4,31}$/',$telegram))throw new InvalidArgumentException('Informe somente o usuário do Telegram, sem URL.');
   db()->beginTransaction();try{foreach(['support_name'=>$name,'support_text'=>$text,'support_phone'=>$phone,'support_whatsapp'=>$phone!==''?'https://wa.me/'.$phone:'','support_qr'=>$phone!==''?'/api/support_qr.php?v='.hash('crc32b',$phone):'','support_link'=>'','support_telegram_user'=>$telegram,'support_telegram'=>$telegram!==''?'https://t.me/'.$telegram:''] as $k=>$v)setting_put($k,$v);audit('support_updated');db()->commit();}catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
  }elseif($action==='activation_save'){
   $friendly=remote_id((string)($_POST['friendly_id']??''));$label=trim((string)($_POST['label']??''));if(mb_strlen($label)>120)throw new InvalidArgumentException('Nome do cliente deve ter até 120 caracteres.');$url=remote_m3u_url((string)($_POST['m3u_url']??''));$active=1;$now=time();
   if($id){$old=execute('SELECT friendly_id FROM remote_activations WHERE id=?',[$id])->fetch();if(!$old)throw new InvalidArgumentException('Ativação não encontrada.');if($old['friendly_id']!==$friendly)throw new InvalidArgumentException('O ID do dispositivo não pode ser alterado. Exclua e crie outro registro.');execute('UPDATE remote_activations SET m3u_url=?,active=?,revision=revision+1,updated_at=? WHERE id=?',[$url,$active,$now,$id]);}
   else execute('INSERT INTO remote_activations(friendly_id,m3u_url,active,created_at,updated_at) VALUES(?,?,?,?,?)',[$friendly,$url,$active,$now,$now]);
   execute('UPDATE remote_activations SET label=? WHERE friendly_id=?',[$label,$friendly]);
   $dns=remote_m3u_origin($url);$configured=execute('SELECT id,active FROM servers WHERE url=?',[$dns])->fetch();if(!$configured)execute('INSERT INTO servers(name,url,priority,active,created_at) VALUES(?,?,?,?,?)',['Servidor de ativação remota',$dns,9999,1,time()]);
   server_visibility_schema();audit('activation_saved',$friendly);
  }elseif($action==='activation_delete'){
   db()->beginTransaction();try{$r=execute('SELECT friendly_id FROM remote_activations WHERE id=?',[$id])->fetch();if(!$r)throw new InvalidArgumentException('Ativação não encontrada.');execute('DELETE FROM remote_activations WHERE id=?',[$id]);execute('DELETE FROM remote_claims WHERE friendly_id=?',[$r['friendly_id']]);audit('activation_deleted',$r['friendly_id']);db()->commit();}catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
  }elseif($action==='trial_config'){
   trial_save_config($_POST);

  }elseif($action==='trial_delete'){
   $row=execute('SELECT * FROM free_trials WHERE rowid=?',[$id])->fetch();if(!$row)throw new InvalidArgumentException('Teste não encontrado.');db()->beginTransaction();try{execute('INSERT INTO free_trials_removed(friendly_id,snapshot,removed_at) VALUES(?,?,?)',[$row['friendly_id'],json_encode($row,JSON_UNESCAPED_UNICODE),time()]);execute('DELETE FROM free_trial_delivery WHERE friendly_id=?',[$row['friendly_id']]);execute('DELETE FROM free_trials WHERE rowid=?',[$id]);audit('free_trial_deleted',(string)$row['friendly_id']);db()->commit();}catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}

  }elseif($action==='features_save'){
   setting_put('live_enabled',isset($_POST['live_enabled'])?'1':'0');audit('live_visibility_updated');
  }elseif($action==='settings_save'){

   $allowed=['login_enter_text','login_trial_text','login_help_text','loading_title','loading_subtitle','loading_footer'];

   foreach($allowed as $key){if(!array_key_exists($key,$_POST))continue;$value=trim((string)$_POST[$key]);if(strlen($value)>2000)throw new InvalidArgumentException('Texto muito longo.');if(strpos($key,'color')!==false&&!preg_match('/^#[a-fA-F0-9]{6}$/',$value))throw new InvalidArgumentException('Cor inválida.');if(in_array($key,['logo','background','support_link','support_whatsapp','support_telegram','support_qr'])&&$value!==''&&!filter_var($value,FILTER_VALIDATE_URL))throw new InvalidArgumentException('Informe uma URL válida.');if(in_array($key,['logo','background','support_link','support_whatsapp','support_telegram','support_qr'])&&$value!==''&&!in_array(parse_url($value,PHP_URL_SCHEME),['https','http'],true))throw new InvalidArgumentException('Use uma URL HTTP ou HTTPS.');if($key==='refresh_hours')$value=(string)max(1,min(168,(int)$value));if($key==='maintenance')$value=$value==='1'?'1':'0';setting_put($key,$value);}audit('settings_updated',$page);

  }elseif($action==='upload'){

   $target=(string)($_POST['target']??'');if(!in_array($target,['logo','background'],true))throw new InvalidArgumentException('Destino inválido.');$file=$_FILES['image']??null;if(!$file||$file['error']!==UPLOAD_ERR_OK||$file['size']>5*1024*1024)throw new InvalidArgumentException('Envie imagem de até 5 MB.');$mime=(new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);$types=['image/png'=>'png','image/jpeg'=>'jpg','image/webp'=>'webp'];if(!isset($types[$mime])||!getimagesize($file['tmp_name']))throw new InvalidArgumentException('Use PNG, JPG ou WebP.');panel_storage_dir(ROOT.'/uploads','uploads',0755);$name=bin2hex(random_bytes(16)).'.'.$types[$mime];if(!move_uploaded_file($file['tmp_name'],ROOT.'/uploads/'.$name))throw new InvalidArgumentException('Falha no upload. Verifique a permissão da pasta uploads e o diretório temporário do PHP.');@chmod(ROOT.'/uploads/'.$name,0644);setting_put($target,'/uploads/'.$name);setting_put('custom_'.$target.'_enabled','1');setting_put($target.'_revision',bin2hex(random_bytes(8)));audit('asset_uploaded',$target);

  }elseif($action==='asset_reset'){
   $target=(string)($_POST['target']??'');if(!in_array($target,['logo','background'],true))throw new InvalidArgumentException('Destino inválido.');
   setting_put('custom_'.$target.'_enabled','0');setting_put($target.'_revision',bin2hex(random_bytes(8)));audit('asset_reset',$target);
  }else throw new InvalidArgumentException('Operação inválida.');
  if($action!=='server_probe')$_SESSION['notice']='Alterações salvas.';
 }catch(InvalidArgumentException $e){$_SESSION['notice']=$e->getMessage();}catch(PDOException $e){$_SESSION['notice']='Não foi possível salvar. Verifique os dados e tente novamente.';}
 header('Location: '.panel_path('/?page='.rawurlencode($page).(in_array($action,['profile_link','profile_toggle'],true)?'&accounts=1':'')));exit;
}
if($page==='connection'&&isset($_GET['download'])){if(!panel_https()){http_response_code(400);exit('Configure HTTPS antes de gerar a conexão.');}header('Content-Type: application/json');header('Content-Disposition: attachment; filename="connection.json"');header('Cache-Control: no-store');echo json_encode(['token'=>connection_token()],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES);exit;}
if($page==='backup'&&isset($_GET['download_db'])){
 require_admin_only();
 db()->exec('PRAGMA wal_checkpoint(TRUNCATE)');
 $dbFile=ROOT.'/private/maxplay.sqlite';
 if(!is_file($dbFile)){http_response_code(404);exit('Banco não encontrado.');}
 header('Content-Type: application/octet-stream');
 header('Content-Disposition: attachment; filename="vortex-backup-'.date('Ymd-His').'.sqlite"');
 header('Content-Length: '.filesize($dbFile));
 readfile($dbFile);exit;
}
if($page==='backup'&&isset($_GET['export_csv'])){
 require_admin_only();
 header('Content-Type: text/csv; charset=utf-8');
 header('Content-Disposition: attachment; filename="vortex-clientes-'.date('Ymd-His').'.csv"');
 echo "\xEF\xBB\xBF";
 $out=fopen('php://output','w');
 fputcsv($out,['Nome','Usuario','Servidor','Plano','Valor','WhatsApp','Vencimento','Status','Revenda'],';');
 $csvRows=execute('SELECT u.display_name,u.username,s.name AS server_name,cb.plan_name,cb.monthly_price,cb.whatsapp,cb.expires_at,u.blocked,u.status,r.username AS reseller_name FROM users u LEFT JOIN servers s ON s.id=u.server_id LEFT JOIN client_billing cb ON cb.user_id=u.id LEFT JOIN resellers r ON r.id=cb.reseller_id WHERE '.manual_visible_sql().' ORDER BY u.id DESC')->fetchAll();
 foreach($csvRows as $cr){
  fputcsv($out,[$cr['display_name'],$cr['username'],$cr['server_name']?:'',$cr['plan_name']?:'Mensal',number_format((float)($cr['monthly_price']??0),2,',','.'),$cr['whatsapp']?:'',(int)($cr['expires_at']??0)>0?date('d/m/Y',(int)$cr['expires_at']):'',$cr['blocked']?'Bloqueado':($cr['status']?:'Ativo'),$cr['reseller_name']?:'Admin'],';');
 }
 fclose($out);exit;
}
$s=settings();page_start($pages[$page]);
function action_form(string $action,int $id,string $label,string $class='quiet'):void{echo '<form method="post">'.csrf_field().'<input type="hidden" name="action" value="'.h($action).'"><input type="hidden" name="id" value="'.$id.'"><button class="'.h($class).'">'.h($label).'</button></form>';}
if($page==='sports'){require __DIR__.'/lib/sports_page.php';}elseif($page==='music'){require __DIR__.'/lib/music_page.php';}elseif($page==='resellers'){require __DIR__.'/lib/resellers_page.php';}elseif($page==='finance'){require __DIR__.'/lib/finance_page.php';}elseif($page==='backup'){require __DIR__.'/lib/backup_page.php';}elseif($page==='dashboard'){require __DIR__.'/lib/dashboard_page.php';}elseif($page==='profiles'){require __DIR__.'/lib/server_profiles_page.php';}elseif($page==='users'){require __DIR__.'/lib/manual_users_page.php';if(auth_is_admin()&&isset($_GET['accounts']))require __DIR__.'/lib/server_profiles_page.php';}elseif($page==='connection'){echo '<section class="panel"><h2>Conectar o VORTEX TV</h2><p>Endereço desta instalação: <code>'.h(rtrim(brand_asset_url('/'),'/')).'</code></p><p>Use o arquivo connection.json em app/src/main/assets/connection.json antes de compilar o aplicativo para este painel.</p>';if(panel_https()){
 $connectionCode=json_encode(['token'=>connection_token()],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES);
 echo '<div class="connection-actions"><button type="button" class="quiet" id="connection-toggle" aria-expanded="false" aria-controls="connection-code">Mostrar código</button><button type="button" id="connection-copy">Copiar código</button><a class="button quiet" href="'.h(panel_path('/?page=connection&download=1')).'">Baixar connection.json</a></div><textarea id="connection-code" class="connection-code" rows="6" readonly hidden spellcheck="false" aria-label="Código do arquivo connection.json">'.h($connectionCode).'</textarea><p id="connection-feedback" class="muted" role="status" aria-live="polite"></p>';
 }else echo '<p>Ative HTTPS no domínio para gerar o arquivo de conexão.</p>';echo '</section>';}elseif($page==='servers'){
 $edit=isset($_GET['edit'])?execute('SELECT * FROM servers WHERE id=?',[(int)$_GET['edit']])->fetch():null;

 echo '<section class="panel"><h2>'.($edit?'Editar servidor':'Adicionar servidor').'</h2><form method="post" enctype="multipart/form-data">'.csrf_field().'<input type="hidden" name="action" value="server_save"><input type="hidden" name="id" value="'.h($edit['id']??0).'"><div class="grid">';field('Nome','name',$edit['name']??'');field('DNS / URL','url',$edit['url']??'','url');profile_avatar_fields($edit?(int)$edit['id']:0);echo '</div><button>Salvar servidor</button></form></section><div class="table-wrap"><table><thead><tr><th>Imagem</th><th>Nome</th><th>DNS</th><th>Criado em</th><th>Ações</th></tr></thead><tbody>';

 foreach(execute('SELECT * FROM servers WHERE NOT EXISTS(SELECT 1 FROM server_visibility v WHERE v.server_id=servers.id AND (v.internal=1 OR v.archived=1)) ORDER BY priority,id')->fetchAll() as $r){$avatar=(string)(execute('SELECT avatar FROM server_profiles WHERE server_id=?',[(int)$r['id']])->fetchColumn()?:'');echo '<tr><td>'.($avatar!==''?'<img class="server-avatar-preview" style="width:56px;height:56px;margin:0" src="'.h(panel_local_asset_url($avatar)).'" alt="Imagem de '.h($r['name']).'" loading="lazy">':'Sem imagem').'</td><td>'.h($r['name']).'</td><td>'.h($r['url']).'</td><td>'.date('d/m/Y',$r['created_at']).'</td><td><a class="button quiet" href="'.h(panel_path('/?page=servers&edit=')).$r['id'].'">Editar</a>';action_form('server_probe',(int)$r['id'],'Testar conexão');echo '<a class="button danger" href="'.h(panel_path('/?page=servers&delete=')).$r['id'].'">Excluir</a></td></tr>';}echo '</tbody></table></div>';

 if(isset($_GET['delete'])){echo '<section class="panel"><h2>Confirmar exclusão do servidor #'.(int)$_GET['delete'].'</h2><p>A DNS será excluída. Os usuários e seu histórico serão mantidos sem vínculo com esse servidor.</p>';action_form('server_delete',(int)$_GET['delete'],'Excluir DNS','danger');echo '</section>';}

 echo '<section class="panel"><h2>Servidores removidos</h2><p class="muted">Restaurar mantém o servidor inativo até você ativá-lo.</p>';foreach(execute('SELECT s.id,s.name FROM servers s JOIN server_visibility v ON v.server_id=s.id WHERE v.archived=1 AND v.internal=0')->fetchAll() as $removed){echo '<p>'.h($removed['name']).'</p>';action_form('server_restore',(int)$removed['id'],'Restaurar');}echo '</section>';
}elseif($page==='activations'){
 $edit=isset($_GET['edit'])?execute('SELECT * FROM remote_activations WHERE id=?',[(int)$_GET['edit']])->fetch():null;
 echo '<section class="panel"><h2>'.($edit?'Editar ativação':'Criar ativação M3U').'</h2><p class="muted">Digite o ID mostrado na tela de login do aparelho. A lista será carregada automaticamente após o vínculo.</p><form method="post">'.csrf_field().'<input type="hidden" name="action" value="activation_save"><input type="hidden" name="id" value="'.(int)($edit['id']??0).'">';
 field('Nome do cliente','label',$edit['label']??'');
 field('ID do dispositivo (7 caracteres)','friendly_id',$edit['friendly_id']??'');
 echo '<label>URL da lista M3U<input type="url" name="m3u_url" value="'.h($edit['m3u_url']??'').'" required maxlength="2048" autocomplete="off"></label><button>Salvar ativação</button></form></section>';
 $rows=execute('SELECT id,friendly_id,label,m3u_url,active,revision,updated_at FROM remote_activations ORDER BY updated_at DESC LIMIT 300')->fetchAll();
 echo '<div class="table-wrap"><table><thead><tr><th>ID do dispositivo</th><th>Cliente</th><th>DNS da M3U</th><th>Status</th><th>Atualizado</th><th>Ações</th></tr></thead><tbody>';
 foreach($rows as $r){
  try{$dns=remote_m3u_origin((string)$r['m3u_url']);}catch(InvalidArgumentException $e){$dns='URL inválida';}
  echo '<tr><td><strong>'.h($r['friendly_id']).'</strong></td><td>'.h($r['label']).'</td><td>'.h($dns).'</td><td>'.($r['active']?'Ativo':'Desativado').'</td><td>'.date('d/m/Y H:i',(int)$r['updated_at']).'</td><td><a class="button quiet" href="'.h(('?page=activations&edit='.$r['id'])).'">Editar</a>';
  echo '<a class="button danger" href="'.h(panel_path('/?page=activations&delete=')).(int)$r['id'].'#confirm-delete">Excluir</a>';
  echo '</td></tr>';
 }
 echo '</tbody></table></div>';
 if(isset($_GET['delete'])){$remove=execute('SELECT friendly_id FROM remote_activations WHERE id=?',[(int)$_GET['delete']])->fetch();if($remove){echo '<section class="panel" id="confirm-delete"><h2>Excluir ativação '.h($remove['friendly_id']).'?</h2><p>A ativação e o vínculo de acesso remoto serão removidos definitivamente deste painel. O aplicativo perderá esse acesso na próxima verificação. A conta no provedor não será excluída.</p>';action_form('activation_delete',(int)$_GET['delete'],'Excluir DNS','danger');echo ' <a class="button quiet" href="'.h(panel_path('/?page=activations')).'">Cancelar</a></section>';}}
 if(!$rows)echo '<div class="empty">Nenhuma ativação cadastrada.</div>';
}elseif($page==='trials'){
 trial_sync_expirations();
 $trialRows=execute('SELECT rowid AS id,friendly_id,username,dns,status,expires_at,created_at,updated_at,request_count FROM free_trials ORDER BY created_at DESC LIMIT 500')->fetchAll();
 echo '<section class="panel"><p class="eyebrow">ATIVAÇÃO AUTOMÁTICA</p><h2>Gerar teste grátis</h2><p class="muted">Configure o chatbot Sigma e a DNS. O botão do aplicativo cria um teste por aparelho e abre o catálogo automaticamente. Repetir a solicitação recupera o mesmo teste enquanto ele estiver válido. Liberar novamente permite um novo teste e mantém o registro anterior no histórico.</p><form method="post">'.csrf_field().'<input type="hidden" name="action" value="trial_config">';field('URL do chatbot Sigma','trial_sigma_url',$s['trial_sigma_url']??'','url');trial_server_field($s);echo '<button>Salvar configuração</button></form><p class="muted">Endpoint do aplicativo: <code>'.h(brand_asset_url('/api/trial.php')).'</code></p></section>';
 echo '<section class="panel"><h2>Testes registrados ('.h(count($trialRows)).')</h2><div class="table-wrap"><table><thead><tr><th>ID do dispositivo</th><th>Usuário</th><th>Status</th><th>Validade</th><th>Solicitações</th><th>Criado</th><th>Ações</th></tr></thead><tbody>';foreach($trialRows as $r){echo '<tr><td><strong>'.h($r['friendly_id']).'</strong></td><td>'.h($r['username']).'</td><td>'.h(($r['status']==='active'&&$r['expires_at']>0&&$r['expires_at']<=time())?'Vencido':(['pending'=>'Preparando','active'=>'Ativo','error'=>'Falha — verificar integração'][$r['status']]??$r['status'])).'</td><td>'.($r['expires_at']?date('d/m/Y H:i',(int)$r['expires_at']):'—').'</td><td>'.(int)$r['request_count'].'</td><td>'.date('d/m/Y H:i',(int)$r['created_at']).'</td><td>';action_form('trial_delete',(int)$r['id'],'Liberar novamente','danger');echo '</td></tr>';}echo '</tbody></table></div>'.(!$trialRows?'<div class="empty">Nenhum teste solicitado ainda.</div>':'').'</section>';
}elseif($page==='profile'){
 $me=auth_is_admin()?execute('SELECT username FROM admins WHERE id=?',[(int)$_SESSION['admin_id']])->fetch():auth_current_reseller();
 echo '<section class="panel profile-card"><p class="eyebrow">ACESSO AO PAINEL</p><h2>Seu perfil</h2><p class="muted">Atualize sua senha. Deixe a nova senha vazia para manter a atual.</p><form method="post">'.csrf_field().'<input type="hidden" name="action" value="profile_save"><div class="grid">';
 if(auth_is_admin()){field('Usuário do administrador','username',$me['username']);}else{echo '<label>Login da revenda<input value="'.h($me['username']??'').'" disabled></label>';}
 echo '<label>Senha atual<input type="password" name="current_password" autocomplete="current-password" required maxlength="256"></label>';field('Nova senha','new_password','','password');field('Confirmar nova senha','confirm_password','','password');echo '</div><p class="muted">A senha atual é armazenada de forma protegida e não é exibida.</p><button>Salvar perfil</button></form></section>';
}elseif($page==='support'){
 echo '<div class="support-grid"><section class="panel"><p class="eyebrow">ATENDIMENTO NO APLICATIVO</p><h2>Seu canal de suporte</h2><form method="post">'.csrf_field().'<input type="hidden" name="action" value="support_save">';field('Nome do suporte','support_name',$s['support_name']??'Suporte VORTEX TV');
 echo '<label>WhatsApp · código do país + DDD + número<input type="tel" name="support_phone" id="support-phone" autocomplete="tel" placeholder="+55 (DDD) número" maxlength="24" value="'.h($s['support_phone']??'').'"></label><p class="muted">Digite somente o telefone. O contato e o QR code são gerados automaticamente.</p>';
 field('Usuário do Telegram (opcional, sem URL)','support_telegram_user',$s['support_telegram_user']??'');echo '<label>Mensagem de suporte<textarea name="support_text" rows="4" maxlength="2000">'.h($s['support_text']??'').'</textarea></label><button>Salvar suporte</button></form></section><section class="panel qr-card"><h2>QR code do WhatsApp</h2><div class="qr-preview"><img id="support-qr" data-qr-url="'.h(panel_path('/api/support_qr.php')).'" alt="QR code para abrir o WhatsApp do suporte" '.(empty($s['support_phone'])?'hidden':'src="'.h(panel_path('/api/support_qr.php?v='.time())).'"').'><p id="qr-empty" '.(!empty($s['support_phone'])?'hidden':'').'>Informe o telefone para gerar a prévia.</p></div><p class="muted">A câmera do celular abre uma conversa com o número informado.</p><p id="qr-status" class="muted" aria-live="polite">'.(!empty($s['support_phone'])?'Número salvo: +'.h($s['support_phone']):'Nenhum telefone cadastrado.').'</p></section></div>';

}elseif($page==='appearance'){
 echo '<section class="panel"><h2>Conteúdos do aplicativo</h2><form method="post">'.csrf_field().'<input type="hidden" name="action" value="features_save"><label><span><input type="checkbox" name="live_enabled" '.(($s['live_enabled']??'1')==='1'?'checked':'').'> Mostrar Ao vivo</span></label><p class="muted">Desative para ocultar canais no menu e na busca. Filmes e séries permanecem disponíveis. A alteração é aplicada ao abrir ou atualizar o aplicativo.</p><button>Salvar conteúdos</button></form></section>';

 echo '<p class="page-intro">A identidade do seu aplicativo, do primeiro acesso ao catálogo.</p><div class="asset-grid">';
 foreach(['logo'=>['Logotipo','PNG transparente recomendado. Aparece nas telas do aplicativo.'],'background'=>['Fundo do aplicativo','Imagem horizontal 16:9. Aplicada na tela inicial, no login, nos catálogos e nas configurações.']] as $key=>$copy){
  $custom=($s['custom_'.$key.'_enabled']??'0')==='1';
  $preview=$custom?($s[$key]??''):panel_path('/assets/'.($key==='logo'?'vortex-logo.png':'streaming-background.png'));
  echo '<section class="panel asset-card"><div class="section-heading"><h2>'.h($copy[0]).'</h2><span class="badge">'.($custom?'Personalizado':'Padrão VORTEX TV').'</span></div><div class="asset-preview '.h($key).'"><img data-preview="'.h($key).'" src="'.h($preview).'" alt="Prévia de '.h(strtolower($copy[0])).'"></div><p class="muted">'.h($copy[1]).'</p><form method="post" enctype="multipart/form-data">'.csrf_field().'<input type="hidden" name="action" value="upload"><input type="hidden" name="target" value="'.h($key).'"><label>Selecionar imagem<input data-asset="'.h($key).'" type="file" name="image" accept="image/png,image/jpeg,image/webp" required></label><p class="muted">PNG, JPG ou WebP · até 5 MB</p><button>Salvar imagem</button></form><form class="reset-form" method="post">'.csrf_field().'<input type="hidden" name="action" value="asset_reset"><input type="hidden" name="target" value="'.h($key).'"><button class="quiet">Restaurar padrão</button></form></section>';
 }
 echo '</div><section class="panel"><p class="eyebrow">ABERTURA DO APLICATIVO</p><h2>Vídeo de introdução</h2><form method="post">'.csrf_field().'<input type="hidden" name="action" value="intro_save"><label><span><input type="checkbox" name="intro_enabled" '.(($s['intro_enabled']??'1')==='1'?'checked':'').'> Ativar intro ao abrir o app</span></label><p class="muted">O vídeo original está incluído no aplicativo e funciona sem download. A opção é sincronizada ao abrir o app; sem conexão, vale a última opção salva.</p>';
 echo '<p><button>Salvar intro</button></p></form></section><section class="panel"><p class="eyebrow">MENSAGENS DO APLICATIVO</p><h2>Textos de entrada</h2><form method="post">'.csrf_field().'<input type="hidden" name="action" value="settings_save"><div class="grid">';
 foreach(['login_enter_text'=>['Botão de acesso','Entrar'],'login_help_text'=>['Link de ajuda','Fale com Suporte'],'login_trial_text'=>['Ação de teste grátis','Faça um Teste Grátis'],'loading_title'=>['Título do carregamento','Carregando seu catálogo'],'loading_subtitle'=>['Mensagem do carregamento','Preparando filmes, séries e recomendações para você...'],'loading_footer'=>['Rodapé do carregamento','Aguarde um instante']] as $key=>$field){field($field[0],$key,$s[$key]??$field[1]);}
 echo '</div><p class="muted">As alterações aparecem ao abrir ou atualizar o aplicativo. Campos vazios usam o texto padrão.</p><button>Salvar textos</button></form></section>';
}
page_end();
