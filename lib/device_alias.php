<?php
// Public labels are separate from authenticated internal device identities.
function device_alias_schema():void {
 execute('CREATE TABLE IF NOT EXISTS device_aliases (device_id VARCHAR(80) PRIMARY KEY, friendly_id VARCHAR(7) NOT NULL UNIQUE)');
}
function device_alias(string $id):string {
 return (string)(execute('SELECT friendly_id FROM device_aliases WHERE device_id=?',[$id])->fetchColumn()?:'');
}
function save_device_alias(string $id,string $friendly):void {
 if($friendly==='')return; // Older clients retain their existing registration.
 $saved=device_alias($id);
 if($saved===$friendly)return;
 if($saved!=='')throw new InvalidArgumentException('A identificação deste dispositivo já foi definida.');
 if(execute('SELECT device_id FROM device_aliases WHERE friendly_id=?',[$friendly])->fetchColumn())throw new InvalidArgumentException('Identificação já vinculada a outro dispositivo.');
 execute('INSERT INTO device_aliases(device_id,friendly_id) VALUES(?,?)',[$id,$friendly]);
}
