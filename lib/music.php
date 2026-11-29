<?php
function music_public_config(array $settings): array {
    $enabled=($settings['music_enabled']??'0')==='1';
    foreach(array_keys($settings) as $key)if(strpos($key,'music_')===0)unset($settings[$key]);
    return array_merge($settings,['music_enabled'=>$enabled?'1':'0','music_mode'=>'native']);
}
function music_save(array $input): void {
    db()->beginTransaction();
    try{setting_put('music_enabled',isset($input['music_enabled'])?'1':'0');audit('music_config_updated');db()->commit();}
    catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
}
