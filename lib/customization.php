<?php
// Admin customization, with public values kept compatible with the Android app.
function setting_put(string $key,string $value):void {
 execute('INSERT INTO settings(name,value) VALUES(?,?) ON CONFLICT(name) DO UPDATE SET value=excluded.value',[$key,$value]);
}
function support_phone(string $value):string {
 $value=trim($value);if($value==='')return '';
 if(!preg_match('/^\+?[0-9 ()\-]+$/',$value))throw new InvalidArgumentException('Use somente o telefone, com código do país e DDD.');
 $digits=preg_replace('/\D/','',$value);
 if(!preg_match('/^[1-9][0-9]{9,14}$/',$digits))throw new InvalidArgumentException('Informe de 10 a 15 dígitos, incluindo código do país e DDD.');
 return $digits;
}
function customization_defaults():void {
 $s=settings();
 if(!isset($s['intro_enabled']))setting_put('intro_enabled','1');
 foreach(['logo'=>'app-logo.png','background'=>'app-background.png'] as $key=>$asset){if(empty($s[$key])&&is_file(ROOT.'/assets/'.$asset))setting_put($key,'/assets/'.$asset);}
 if(!isset($s['support_phone'])){
  $phone='';if(preg_match('~^https?://(?:www\.)?wa\.me/([0-9]{10,15})~',$s['support_whatsapp']??'',$m))$phone=$m[1];
  setting_put('support_phone',$phone);
 }
 if(!isset($s['support_telegram_user'])){setting_put('support_telegram_user',preg_match('~^https?://t\.me/([a-zA-Z0-9_]+)~',$s['support_telegram']??'',$m)?$m[1]:'');}
}
function nav_icon(string $name):string {
 $paths=[
 'sports'=>'<circle cx="12" cy="12" r="9"/><path d="m12 7 5 4-2 6H9l-2-6 5-4ZM12 3v4M3 10l4 1M17 11l4-1M9 17l-2 3M15 17l2 3"/>',
 'music'=>'<path d="M9 18V5l12-2v13M9 9l12-2"/><ellipse cx="6" cy="18" rx="3" ry="3"/><ellipse cx="18" cy="16" rx="3" ry="3"/>',
 'trials'=>'<rect x="3" y="8" width="18" height="4" rx="1"/><path d="M5 12v9h14v-9M12 8v13M12 8H8a3 3 0 1 1 3-3l1 3Zm0 0h4a3 3 0 1 0-3-3l-1 3Z"/>',
 'dashboard'=>'<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
 'servers'=>'<rect x="3" y="3" width="18" height="7" rx="2"/><rect x="3" y="14" width="18" height="7" rx="2"/><path d="M7 6h.01M7 17h.01M12 6h5M12 17h5"/>',
 'users'=>'<circle cx="9" cy="8" r="3"/><path d="M3 21v-3a6 6 0 0 1 12 0v3M16 5a3 3 0 0 1 0 6M18 14a5 5 0 0 1 3 5v2"/>',
 'devices'=>'<rect x="2" y="3" width="20" height="14" rx="2"/><path d="M8 21h8M12 17v4"/>',
 'settings'=>'<circle cx="12" cy="12" r="4"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3M5 5l2 2M17 17l2 2M5 19l2-2M17 7l2-2"/>',
 'appearance'=>'<path d="M12 3a9 9 0 1 0 0 18h1a2 2 0 0 0 0-4h-1a2 2 0 0 1 0-4h5a4 4 0 0 0 4-4c0-3-4-6-9-6Z"/><path d="M7 9h.01M11 6h.01M16 7h.01M6 14h.01"/>',
 'support'=>'<path d="M4 13v-2a8 8 0 0 1 16 0v6a4 4 0 0 1-4 4h-4"/><rect x="2" y="11" width="4" height="7" rx="2"/><rect x="18" y="11" width="4" height="7" rx="2"/>',
 'profile'=>'<circle cx="12" cy="8" r="4"/><path d="M4 22v-3a8 8 0 0 1 16 0v3"/>',
 'logs'=>'<rect x="4" y="2" width="16" height="20" rx="2"/><path d="M8 7h8M8 12h8M8 17h5"/>',
 'resellers'=>'<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>',
 'finance'=>'<line x1="12" y1="2" x2="12" y2="22"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/>',
 'backup'=>'<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/>'
 ];
 return '<svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">'.($paths[$name]??$paths['settings']).'</svg>';
}
