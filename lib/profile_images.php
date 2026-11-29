<?php
/** Portable server portraits. Never store executable files or user-supplied filenames. */
function profile_avatar_value(string $value):string {
 $value=trim($value);
 if($value==='' || (preg_match('~^/uploads/[a-f0-9]{32}\.(?:png|jpg|webp)$~D',$value)&&is_file(ROOT.$value)))return $value;
 $parts=parse_url($value);
 if(!filter_var($value,FILTER_VALIDATE_URL)||!$parts||!in_array(strtolower($parts['scheme']??''),['http','https'],true)||isset($parts['user'])||isset($parts['pass']))throw new InvalidArgumentException('Use uma imagem PNG, JPG ou WebP, ou informe uma URL HTTP/HTTPS sem credenciais.');
 return $value;
}
function profile_avatar_input(array $input,?array $file):string {
 if($file&&($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE){
  if($file['error']!==UPLOAD_ERR_OK||($file['size']??0)>2*1024*1024||!is_uploaded_file($file['tmp_name']))throw new InvalidArgumentException('Envie uma imagem de até 2 MB.');
  $types=['image/png'=>'png','image/jpeg'=>'jpg','image/webp'=>'webp'];$mime=(new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);$size=@getimagesize($file['tmp_name']);
  if(!isset($types[$mime])||!$size||$size[0]>4096||$size[1]>4096)throw new InvalidArgumentException('Use PNG, JPG ou WebP com até 4096 × 4096 pixels.');
  panel_storage_dir(ROOT.'/uploads','uploads',0755);$path='/uploads/'.bin2hex(random_bytes(16)).'.'.$types[$mime];
  if(!move_uploaded_file($file['tmp_name'],ROOT.$path))throw new RuntimeException('Não foi possível salvar a imagem. Verifique a pasta uploads.');
  @chmod(ROOT.$path,0644);return $path;
 }
 return isset($input['avatar_remove'])?'':profile_avatar_value((string)($input['avatar']??''));
}
function profile_avatar_fields(int $server):void {
 $avatar=$server?(string)(execute('SELECT avatar FROM server_profiles WHERE server_id=?',[$server])->fetchColumn()?:''):'';
 echo '<div class="profile-image-field"><label>Imagem do servidor<input type="file" name="avatar_file" data-server-image accept="image/png,image/jpeg,image/webp"></label><p>PNG, JPG ou WebP · até 2 MB. Aparece no lugar da inicial em Quem está assistindo?</p>';
 echo '<div class="server-avatar-frame"><img class="server-avatar-preview" data-server-preview '.($avatar!==''?'src="'.h(panel_local_asset_url($avatar)).'"':'hidden').' alt=""><span data-server-empty '.($avatar!==''?'hidden':'').'>Sem imagem</span></div><p data-server-image-status aria-live="polite">'.($avatar!==''?'Imagem atual do servidor':'Escolha uma imagem para visualizar.').'</p>';
 if($avatar!=='')echo '<label><input type="checkbox" name="avatar_remove"> Remover imagem atual</label>';
 echo '</div>';
 // Uploaded paths are internal values, not editable URLs. Preserve them when only the DNS changes.
 if(strpos($avatar,'/uploads/')===0)echo '<input type="hidden" name="avatar" value="'.h($avatar).'">';
 else field('Ou use a URL da imagem','avatar',$avatar,'url');
}
function profile_playlist_credentials(string $link,string $server):array {
 $parts=parse_url(trim($link));$query=[];parse_str($parts['query']??'',$query);
 if(!$parts||!in_array(strtolower($parts['scheme']??''),['http','https'],true)||isset($parts['user'])||isset($parts['pass'])||!preg_match('~/get\.php$~D',$parts['path']??'')||!is_string($query['username']??null)||!is_string($query['password']??null)||$query['username']===''||$query['password']==='')throw new InvalidArgumentException('Informe uma lista get.php com usuário e senha válidos.');
 $origin=$parts['scheme'].'://'.$parts['host'].(isset($parts['port'])?':'.$parts['port']:'').preg_replace('~/get\.php$~','',$parts['path']);
 if(normalize_server($origin)!==normalize_server($server))throw new InvalidArgumentException('A DNS da lista não corresponde ao servidor selecionado.');
 return [$query['username'],$query['password']];
}
