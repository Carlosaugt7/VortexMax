<?php
declare(strict_types=1);

function remote_activation_schema():void {
    static $ready=false;if($ready)return;
    execute('CREATE TABLE IF NOT EXISTS remote_activations (id INTEGER PRIMARY KEY AUTOINCREMENT, friendly_id TEXT NOT NULL UNIQUE, label TEXT NOT NULL DEFAULT \'\', m3u_url TEXT NOT NULL, active INTEGER NOT NULL DEFAULT 1, revision INTEGER NOT NULL DEFAULT 1, created_at INTEGER NOT NULL, updated_at INTEGER NOT NULL)');
    execute('CREATE TABLE IF NOT EXISTS remote_claims (friendly_id TEXT PRIMARY KEY, device_id TEXT NOT NULL, token_hash TEXT NOT NULL, created_at INTEGER NOT NULL)');
    $columns=execute('PRAGMA table_info(remote_activations)')->fetchAll();
    if(!in_array('label',array_column($columns,'name'),true))execute("ALTER TABLE remote_activations ADD COLUMN label TEXT NOT NULL DEFAULT ''");
    $ready=true;
}

function remote_id(string $id):string {
    $id=strtoupper(trim($id));
    if(!preg_match('/^[A-Z0-9]{7}$/D',$id))throw new InvalidArgumentException('Informe o ID de 7 caracteres mostrado no aplicativo.');
    return $id;
}

function remote_m3u_url(string $url):string {
    $url=trim($url);
    if(strlen($url)>2048||!filter_var($url,FILTER_VALIDATE_URL))throw new InvalidArgumentException('Informe uma URL M3U válida.');
    $p=parse_url($url);
    if(!in_array(strtolower($p['scheme']??''),['http','https'],true)||empty($p['host'])||isset($p['user'])||isset($p['pass']))throw new InvalidArgumentException('Use uma URL M3U HTTP ou HTTPS sem credenciais na autoridade.');
    return $url;
}

function remote_url_host(array $parts):string {
    $host=strtolower((string)$parts['host']);
    if(strpos($host,':')!==false&&substr($host,0,1)!=='[')$host='['.$host.']';
    return $host;
}

/** Retorna apenas a DNS/origem da M3U: esquema + host + porta. */
function remote_m3u_origin(string $url):string {
    $p=parse_url(remote_m3u_url($url));
    $scheme=strtolower((string)$p['scheme']);
    $port=$p['port']??null;
    if(($scheme==='http'&&$port===80)||($scheme==='https'&&$port===443))$port=null;
    return $scheme.'://'.remote_url_host($p).($port?':'.$port:'');
}

/** Valida a nova DNS. Pode conter uma pasta-base, mas não query ou fragmento. */
function remote_dns_base(string $url):string {
    $url=trim($url);
    if($url===''||strlen($url)>1000||!filter_var($url,FILTER_VALIDATE_URL))throw new InvalidArgumentException('Informe uma nova DNS válida, por exemplo http://novo-dominio.com');
    $p=parse_url($url);
    if(!in_array(strtolower($p['scheme']??''),['http','https'],true)||empty($p['host'])||isset($p['user'])||isset($p['pass'])||isset($p['query'])||isset($p['fragment']))throw new InvalidArgumentException('A nova DNS deve usar HTTP/HTTPS e não pode conter usuário, senha, query ou fragmento.');
    $scheme=strtolower((string)$p['scheme']);
    $port=$p['port']??null;
    if(($scheme==='http'&&$port===80)||($scheme==='https'&&$port===443))$port=null;
    $path=rtrim((string)($p['path']??''),'/');
    return $scheme.'://'.remote_url_host($p).($port?':'.$port:'').$path;
}

/** Troca somente a DNS/base e mantém path, username, password, type, output e demais parâmetros da lista. */
function remote_replace_dns(string $m3uUrl,string $newDns):string {
    $old=parse_url(remote_m3u_url($m3uUrl));
    $newBase=remote_dns_base($newDns);
    $new=parse_url($newBase);
    $oldPath=(string)($old['path']??'');
    $basePath=rtrim((string)($new['path']??''),'/');
    $path=$basePath.($oldPath===''?'':('/'.ltrim($oldPath,'/')));
    if($path==='')$path='/';
    $scheme=strtolower((string)$new['scheme']);
    $port=$new['port']??null;
    if(($scheme==='http'&&$port===80)||($scheme==='https'&&$port===443))$port=null;
    $url=$scheme.'://'.remote_url_host($new).($port?':'.$port:'').$path;
    if(isset($old['query'])&&$old['query']!=='')$url.='?'.$old['query'];
    if(isset($old['fragment'])&&$old['fragment']!=='')$url.='#'.$old['fragment'];
    return remote_m3u_url($url);
}

function remote_dns_catalog():array {
    $catalog=[];
    foreach(execute('SELECT m3u_url,active FROM remote_activations')->fetchAll() as $row){
        try{$origin=remote_m3u_origin((string)$row['m3u_url']);}catch(InvalidArgumentException $e){continue;}
        if(!isset($catalog[$origin]))$catalog[$origin]=['dns'=>$origin,'total'=>0,'active'=>0];
        $catalog[$origin]['total']++;
        if(!empty($row['active']))$catalog[$origin]['active']++;
    }
    ksort($catalog,SORT_NATURAL|SORT_FLAG_CASE);
    return array_values($catalog);
}
