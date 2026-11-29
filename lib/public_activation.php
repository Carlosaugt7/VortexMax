<?php
// Public device activation, separate from the administrative login.
require_once __DIR__.'/remote_activation.php';
start_session();
header('Cache-Control: no-store, private');
header('Referrer-Policy: no-referrer');
$friendly='';$error='';$notice='';$record=null;$unlocked=false;
try {
    $friendly=remote_id((string)($_GET['id']??$_POST['friendly_id']??''));
    $unlocked=(int)($_SESSION['activation_access'][$friendly]??0)>time();
    if(($_SERVER['REQUEST_METHOD']??'GET')==='POST') {
        csrf();
        $action=(string)($_POST['action']??'');
        if($action==='unlock') {
            rate_limit('activation_pin',10,300);
            if(!hash_equals('9999',(string)($_POST['pin']??'')))throw new InvalidArgumentException('Código incorreto. Tente novamente.');
            session_regenerate_id(true);
            $_SESSION['activation_access']=[$friendly=>time()+900];
            $unlocked=true;
        } elseif($action==='save') {
            if(!$unlocked)throw new InvalidArgumentException('Digite o código de acesso para continuar.');
            rate_limit('public_activation_save',20,300);
            $label=trim((string)($_POST['label']??''));
            if($label===''||mb_strlen($label)>120)throw new InvalidArgumentException('Informe um nome com até 120 caracteres.');
            $url=remote_m3u_url((string)($_POST['m3u_url']??''));
            remote_activation_schema();
            execute('INSERT INTO remote_activations(friendly_id,label,m3u_url,active,created_at,updated_at) VALUES(?,?,?,1,?,?) ON CONFLICT(friendly_id) DO UPDATE SET label=excluded.label,m3u_url=excluded.m3u_url,active=1,revision=remote_activations.revision+1,updated_at=excluded.updated_at',[$friendly,$label,$url,time(),time()]);
            audit('public_activation_saved',$friendly);
            $notice='Lista salva. Volte ao aplicativo para continuar.';
        } else throw new InvalidArgumentException('Operação inválida.');
    }
    // Never read or render saved playlist credentials before the PIN gate.
    if($unlocked){remote_activation_schema();$record=execute('SELECT label,m3u_url FROM remote_activations WHERE friendly_id=?',[$friendly])->fetch()?:null;}
} catch(InvalidArgumentException $e) {$error=$e->getMessage();}
?><!doctype html>
<html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Ativar aparelho · VORTEX TV</title><link rel="icon" href="<?=h(panel_path('/assets/vortex-logo.png'))?>"><link rel="stylesheet" href="<?=h(panel_path('/assets/admin.css?v=vortex-20261121'))?>"><link rel="stylesheet" href="<?=h(panel_path('/assets/activation.css?v=vortex-20261121'))?>"></head>
<body class="activation-page"><main class="activation-card"><img class="activation-logo" src="<?=h(panel_brand_logo())?>" alt="VORTEX TV"><h1><?=$unlocked?'Configurar lista M3U':'Acessar ativação'?></h1>
<?php if($error!==''): ?><p class="notice" role="alert"><?=h($error)?></p><?php endif; ?>
<?php if($notice!==''): ?><p class="notice" role="status"><?=h($notice)?></p><?php endif; ?>
<?php if($friendly!==''): ?><p>ID do aparelho: <strong><?=h($friendly)?></strong></p>
<form method="post" autocomplete="off"><?=csrf_field()?><input type="hidden" name="friendly_id" value="<?=h($friendly)?>">
<?php if(!$unlocked): ?><p>Digite o código de acesso para configurar este aparelho.</p><input type="hidden" name="action" value="unlock"><label>Código de acesso<input type="password" name="pin" inputmode="numeric" pattern="[0-9]{4}" maxlength="4" required autocomplete="off" autofocus></label><button>Continuar</button>
<?php else: ?><input type="hidden" name="action" value="save"><label>Nome do cliente<input name="label" maxlength="120" required value="<?=h($record['label']??'')?>"></label><label>URL da lista M3U<input type="url" name="m3u_url" maxlength="2048" required spellcheck="false" value="<?=h($record['m3u_url']??'')?>" placeholder="https://servidor.exemplo/get.php?..."></label><p>Ao abrir novamente pelo QR Code, informe o código de acesso para consultar ou alterar a lista.</p><button>Salvar lista M3U</button><?php endif; ?></form>
<?php else: ?><p>Abra esta página pelo QR Code exibido no aplicativo.</p><?php endif; ?>
</main></body></html>
