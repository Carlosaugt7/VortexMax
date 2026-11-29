<?php
declare(strict_types=1);
function server_visibility_schema(): void {
 execute('CREATE TABLE IF NOT EXISTS server_visibility(server_id INTEGER PRIMARY KEY, internal INTEGER NOT NULL DEFAULT 0, archived INTEGER NOT NULL DEFAULT 0, FOREIGN KEY(server_id) REFERENCES servers(id) ON DELETE CASCADE)');
 // Legacy M3U-only records are implementation details, not manually configured DNS entries.
 execute("INSERT INTO server_visibility(server_id,internal) SELECT id,1 FROM servers WHERE name='Servidor de ativação remota' AND NOT EXISTS(SELECT 1 FROM server_visibility v WHERE v.server_id=servers.id)");
}
function server_archive(int $id): void {
 if(!execute('SELECT id FROM servers WHERE id=?',[$id])->fetch())throw new InvalidArgumentException('Servidor não encontrado.');
 db()->beginTransaction();try{
  execute('UPDATE servers SET active=0 WHERE id=?',[$id]);
  if(execute('SELECT server_id FROM server_visibility WHERE server_id=?',[$id])->fetch())execute('UPDATE server_visibility SET archived=1 WHERE server_id=?',[$id]);
  else execute('INSERT INTO server_visibility(server_id,archived) VALUES(?,1)',[$id]);
  db()->commit();
 }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
}
/** Detach users on deletion without deleting accounts or their device history. */
function server_nullable_users(): void {
 $columns=execute('PRAGMA table_info(users)')->fetchAll();$needs=false;
 foreach($columns as $column)if($column['name']==='server_id')$needs=(bool)$column['notnull'];
 if(!$needs)return;
 $schema=(string)execute("SELECT sql FROM sqlite_master WHERE type='table' AND name='users'")->fetchColumn();
 $indexes=execute("SELECT sql FROM sqlite_master WHERE tbl_name='users' AND type IN ('index','trigger') AND sql IS NOT NULL")->fetchAll();
 $schema=preg_replace('/server_id INTEGER NOT NULL/i','server_id INTEGER',$schema);
 $schema=preg_replace('/CREATE TABLE(?: IF NOT EXISTS)?\s+users\s*\(/i','CREATE TABLE users_nullable (',$schema);
 $names=implode(',',array_map(fn($c)=>'"'.str_replace('"','""',$c['name']).'"',$columns));
 db()->exec('PRAGMA foreign_keys=OFF');db()->beginTransaction();
 try{db()->exec($schema);db()->exec('INSERT INTO users_nullable('.$names.') SELECT '.$names.' FROM users');db()->exec('DROP TABLE users');db()->exec('ALTER TABLE users_nullable RENAME TO users');foreach($indexes as $index)db()->exec($index['sql']);if(execute('PRAGMA foreign_key_check')->fetch())throw new RuntimeException('Falha na integridade dos usuários.');db()->commit();}catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}finally{db()->exec('PRAGMA foreign_keys=ON');}
}
function server_delete(int $id):void {
 require_once __DIR__.'/customization.php';
 require_once __DIR__.'/server_profiles.php';profiles_schema();server_visibility_schema();
 $server=execute('SELECT id,url FROM servers WHERE id=?',[$id])->fetch();
 if(!$server)throw new InvalidArgumentException('Servidor inexistente.');
 server_nullable_users();db()->beginTransaction();
 try{
  execute('UPDATE users SET server_id=NULL WHERE server_id=?',[$id]);
  execute('DELETE FROM user_servers WHERE server_id=?',[$id]);
  execute('DELETE FROM server_profiles WHERE server_id=?',[$id]);
  execute('DELETE FROM server_visibility WHERE server_id=?',[$id]);
  execute('DELETE FROM servers WHERE id=?',[$id]);
  $settings=settings();
  if((int)($settings['trial_server_id']??0)===$id||($settings['trial_dns']??'')===$server['url']){
   setting_put('trial_server_id','');setting_put('trial_dns','');
  }
  db()->commit();
 }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
}
function server_update(int $id,string $name,string $url,int $priority,int $active):void {
 require_once __DIR__.'/remote_activation.php';remote_activation_schema();
 $old=execute('SELECT url FROM servers WHERE id=?',[$id])->fetch();if(!$old)throw new InvalidArgumentException('Servidor não encontrado.');
 db()->beginTransaction();try{
  execute('UPDATE servers SET name=?,url=?,priority=?,active=? WHERE id=?',[$name,$url,$priority,$active,$id]);
  if($old['url']!==$url){$prefix=rtrim($old['url'],'/');foreach(execute('SELECT id,m3u_url FROM remote_activations')->fetchAll() as $row){$current=$row['m3u_url'];if(strpos($current,$prefix.'/')===0||strpos($current,$prefix.'?')===0){$changed=rtrim($url,'/').substr($current,strlen($prefix));execute('UPDATE remote_activations SET m3u_url=?,revision=revision+1,updated_at=? WHERE id=?',[$changed,time(),$row['id']]);}}}
  db()->commit();
 }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
}
