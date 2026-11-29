<?php
require __DIR__.'/../lib/bootstrap.php';
require ROOT.'/lib/customization.php';
require ROOT.'/lib/vendor/qrcode.php';
// Only an authenticated administrator may preview an unsaved phone number.
if(isset($_GET['phone'])){admin();try{$phone=support_phone((string)$_GET['phone']);}catch(InvalidArgumentException $e){http_response_code(400);exit;}}
else{$phone=settings()['support_phone']??'';}
if(!preg_match('/^[1-9][0-9]{9,14}$/',$phone)){http_response_code(404);exit;}
$qr=QRCode::getMinimumQRCode('https://wa.me/'.$phone,QR_ERROR_CORRECT_LEVEL_M);
// Lossless PNG from the matrix; works without the hosting provider's GD extension.
$scale=8;$quiet=4;$modules=$qr->getModuleCount();$size=($modules+$quiet*2)*$scale;$raw='';
for($y=0;$y<$size;$y++){$raw.="\x00";$my=intdiv($y,$scale)-$quiet;for($x=0;$x<$size;$x++){$mx=intdiv($x,$scale)-$quiet;$dark=$mx>=0&&$my>=0&&$mx<$modules&&$my<$modules&&$qr->isDark($my,$mx);$raw.=$dark?"\x00":"\xff";}}
function png_chunk(string $type,string $data):string{return pack('N',strlen($data)).$type.$data.pack('N',crc32($type.$data));}
header('Content-Type: image/png');header('Cache-Control: no-store');
echo "\x89PNG\r\n\x1a\n".png_chunk('IHDR',pack('NNCCCCC',$size,$size,8,0,0,0,0)).png_chunk('IDAT',gzcompress($raw,9)).png_chunk('IEND','');
