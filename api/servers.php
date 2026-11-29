<?php
require dirname(__DIR__).'/lib/bootstrap.php';
require_once ROOT.'/lib/server_profiles.php';
server_visibility_schema();profiles_schema();rate_limit('servers',180,60);
$rows=execute("SELECT s.id,s.name,s.url,s.priority,COALESCE(p.avatar,'') avatar FROM servers s LEFT JOIN server_profiles p ON p.server_id=s.id WHERE s.active=1 AND NOT EXISTS(SELECT 1 FROM server_visibility v WHERE v.server_id=s.id AND (v.internal=1 OR v.archived=1)) ORDER BY s.priority,s.id")->fetchAll();
foreach($rows as &$row)$row['avatar']=panel_local_asset_url($row['avatar']);unset($row);
json_response($rows);
