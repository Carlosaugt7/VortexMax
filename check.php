<?php
// Deliberately excludes paths, credentials and phpinfo(). Once installed: admin only.
require __DIR__.'/lib/bootstrap.php';
if(is_file(ROOT.'/private/installed.lock'))admin();
$checks=panel_requirements();
foreach(['private','uploads'] as $folder){$path=ROOT.'/'.$folder;$checks['Escrita em '.$folder]=is_dir($path)?is_writable($path):is_writable(ROOT);}
$checks['Sessões locais do painel']=is_dir(ROOT.'/private/sessions')?is_writable(ROOT.'/private/sessions'):is_writable(ROOT.'/private');
$checks['Upload de 5 MB']=panel_ini_bytes((string)ini_get('upload_max_filesize'))>=5*1024*1024;
$post=panel_ini_bytes((string)ini_get('post_max_size'));
$checks['POST de pelo menos 6 MB']=$post===0||$post>=6*1024*1024;
$temp=ini_get('upload_tmp_dir')?:sys_get_temp_dir();
$checks['Pasta temporária de upload']=is_dir($temp)&&is_writable($temp);
header('Content-Type: text/html; charset=utf-8');
?><!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Verificação do painel</title><link rel="stylesheet" href="<?php echo h(panel_path('/assets/admin.css?v=vortex-20261121')); ?>"></head><body class="login"><section class="login-card"><h1>Verificação do painel</h1><p>PHP <?php echo h(PHP_VERSION); ?></p><?php foreach($checks as $label=>$ok)echo '<p>'.($ok?'✓ ':'✕ ').h($label).'</p>'; ?><p class="muted">PHP 7.4–8.1 são versões antigas: utilize uma versão PHP ainda mantida. No Nginx, aplique as regras de proteção do pacote antes de instalar.</p></section></body></html>
