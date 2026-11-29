<?php
require dirname(__DIR__).'/lib/bootstrap.php';
rate_limit('connection',120,60);
if(!connection_validate((string)($_SERVER['HTTP_X_APP_CONNECTION']??'')))json_response('Token de conexão inválido. Baixe connection.json novamente no painel.',false,403);
json_response(['connected'=>true,'panel_url'=>rtrim(brand_asset_url('/'),'/')]);
