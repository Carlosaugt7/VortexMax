<?php
require dirname(__DIR__).'/lib/bootstrap.php';
require ROOT.'/lib/device_alias.php';
require ROOT.'/lib/remote_activation.php';
require ROOT.'/lib/server_profiles.php';profiles_schema();
$data=post_json();rate_limit('free_trial',60,3600);trial_schema();device_alias_schema();remote_activation_schema();
try{$friendly=remote_id((string)($data['friendly_device_id']??''));}catch(InvalidArgumentException $e){json_response($e->getMessage(),false,422);}
$device=(string)($data['device_id']??'');
if(!preg_match('/^[a-zA-Z0-9-]{16,80}$/D',$device))json_response('Identificação interna inválida.',false,422);
$old=execute('SELECT * FROM free_trials WHERE friendly_id=?',[$friendly])->fetch();
if($old){execute('UPDATE free_trials SET request_count=request_count+1,updated_at=? WHERE friendly_id=?',[time(),$friendly]);try{json_response(trial_repeat($old,$device));}catch(RuntimeException $e){json_response($e->getMessage(),false,409);}}
$bound=device_alias($device);
if($bound!==''&&$bound!==$friendly)json_response('ID do dispositivo não confere.',false,403);
$other=execute('SELECT device_id FROM device_aliases WHERE friendly_id=?',[$friendly])->fetchColumn();
if($other!==false&&!hash_equals((string)$other,$device))json_response('ID vinculado a outro dispositivo.',false,403);
if(execute('SELECT 1 FROM remote_activations WHERE friendly_id=? AND active=1',[$friendly])->fetchColumn())json_response('Este dispositivo já possui uma ativação.',false,409);
$s=settings();$sigma=(string)($s['trial_sigma_url']??'');$selected=trial_configured_server();$dns=(string)($selected['url']??'');
if($sigma===''||$dns==='')json_response('O teste grátis está indisponível no momento. Fale com o suporte.',false,503);
try{$sigma=trial_parse_url($sigma,true);$dns=trial_parse_url($dns,false);}catch(InvalidArgumentException $e){json_response('O teste grátis está indisponível no momento. Fale com o suporte.',false,503);}
try{
 db()->beginTransaction();save_device_alias($device,$friendly);
 execute('INSERT INTO free_trials(friendly_id,device_id,created_at,updated_at) VALUES(?,?,?,?)',[$friendly,$device,time(),time()]);
 db()->commit();
}catch(Throwable $e){if(db()->inTransaction())db()->rollBack();json_response('Teste já solicitado para este ID.',false,409);}
try{
 trial_delivery_key(); // Fail before requesting a provider account if recovery cannot be persisted.
 $trial=trial_call_sigma($sigma,$friendly);
 // Provider authentication and expiration validation happen in the native app.
 $expires=$trial['expires_at'];
 $delivery=['m3u_url'=>trial_m3u_url($dns,$trial['username'],$trial['password']),'username'=>$trial['username'],'expires_at'=>$expires];
 $sealed=trial_seal($delivery,$friendly);
 db()->beginTransaction();
 execute('INSERT INTO free_trial_delivery(friendly_id,payload) VALUES(?,?)',[$friendly,$sealed]);
 execute('UPDATE free_trials SET username=?,dns=?,status=?,expires_at=?,updated_at=? WHERE friendly_id=?',[$trial['username'],$dns,'active',$expires,time(),$friendly]);
 trial_register_user($friendly,$delivery);
 audit('free_trial_created',$friendly);db()->commit();
 json_response($delivery);
}catch(Throwable $e){
 if(db()->inTransaction())db()->rollBack();
 audit('free_trial_failed',$friendly);
 // Record a bounded reason without provider URLs, raw replies or credentials.
 $reason=$e->getMessage();$diagnostic='delivery_or_reply';
 if(preg_match('/HTTP ([0-9]{3})/',$reason,$match))$diagnostic='provider_http_'.$match[1];
 elseif(strpos($reason,'não respondeu')!==false)$diagnostic='provider_no_response';
 elseif(strpos($reason,'cURL')!==false)$diagnostic='curl_unavailable';
 elseif(strpos($reason,'JSON válido')!==false)$diagnostic='provider_invalid_json';
 elseif(strpos($reason,'não enviou usuário')!==false)$diagnostic='provider_missing_credentials';
 elseif(strpos($reason,'inativo ou bloqueado')!==false)$diagnostic='provider_inactive';
 elseif(strpos($reason,'Servidor do teste')!==false)$diagnostic='trial_dns_unavailable';
 elseif(strpos($reason,'chave')!==false||strpos($reason,'Armazenamento')!==false)$diagnostic='private_storage';
 audit('free_trial_failure_reason',$friendly.':'.$diagnostic);
 execute('UPDATE free_trials SET status=?,updated_at=? WHERE friendly_id=?',['error',time(),$friendly]);
 json_response('Não foi possível liberar seu teste agora. Fale com o suporte para verificar a disponibilidade.',false,502);
}
