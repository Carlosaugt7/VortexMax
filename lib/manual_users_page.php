<?php
reseller_sync_expirations();
$servers = execute('SELECT id,name FROM servers WHERE active=1 ORDER BY name')->fetchAll();

echo '<section class="panel"><div class="connection-actions">';
if (auth_is_admin()) {
    echo '<a class="button quiet" href="' . h(panel_path('/?page=users&accounts=1')) . '">Gerenciar servidores dos usuários</a> ';
}
echo '<a class="button quiet" href="' . h(panel_path('/?page=finance')) . '">Ver vencimentos / Financeiro</a>';
echo '</div><p class="muted">' . (auth_is_admin() ? 'Crie novos clientes, controle vencimentos e gerencie o acesso no aplicativo.' : 'Cada mês ativado ou renovado consome 1 crédito do seu saldo.') . '</p></section>';

if (isset($_GET['edit'])) {
    try {
        $u = manual_user((int)$_GET['edit']);
        $bill = execute('SELECT * FROM client_billing WHERE user_id=?', [(int)$u['id']])->fetch();
        $expDate = ($bill && (int)$bill['expires_at'] > 0) ? date('Y-m-d', (int)$bill['expires_at']) : '';
        echo '<section class="panel"><h2>Editar cliente</h2><form method="post">' . csrf_field() . '<input type="hidden" name="action" value="user_save"><input type="hidden" name="id" value="' . (int)$u['id'] . '"><div class="grid">';
        field('Nome do cliente', 'display_name', $u['display_name']);
        field('Usuário no provedor', 'username', $u['username']);
        field('Nova senha (deixe vazio para manter)', 'password', '', 'password');
        echo '<label>Servidor<select name="server_id">';
        foreach ($servers as $server) {
            echo '<option value="' . (int)$server['id'] . '" ' . ($server['id'] == $u['server_id'] ? 'selected' : '') . '>' . h($server['name']) . '</option>';
        }
        echo '</select></label>';
        field('Plano', 'plan_name', $bill['plan_name'] ?? 'Mensal');
        field('Valor mensal (R$)', 'monthly_price', $bill ? (string)$bill['monthly_price'] : '0');
        field('WhatsApp (DDD + número)', 'whatsapp', $bill['whatsapp'] ?? '');
        echo '<label>Vencimento<input type="date" name="expires_date" value="' . h($expDate) . '"></label>';
        echo '</div>';
        echo '<label><input type="checkbox" name="auto_block" ' . (($bill['auto_block'] ?? 1) ? 'checked' : '') . '> Bloquear automaticamente ao vencer</label> ';
        echo '<label><input type="checkbox" name="blocked" ' . ($u['blocked'] ? 'checked' : '') . '> Bloqueado manualmente no app</label>';
        echo '<p><button>Salvar cliente</button></p></form></section>';
    } catch (InvalidArgumentException $e) {
        echo '<p>' . h($e->getMessage()) . '</p>';
    }
} else {
    echo '<section class="panel"><h2>Novo cliente</h2><form method="post">' . csrf_field() . '<input type="hidden" name="action" value="client_create"><div class="grid">';
    field('Nome do cliente', 'display_name', '');
    field('Usuário no provedor', 'username', '');
    field('Senha no provedor', 'password', '', 'password');
    echo '<label>Servidor<select name="server_id">';
    foreach ($servers as $server) {
        echo '<option value="' . (int)$server['id'] . '">' . h($server['name']) . '</option>';
    }
    echo '</select></label>';
    field('Plano', 'plan_name', 'Mensal');
    field('Valor mensal (R$)', 'monthly_price', '35.00');
    field('WhatsApp (DDD + número)', 'whatsapp', '');
    echo '<label>Meses (1 crédito/mês)<select name="months"><option value="1">1 mês (30 dias · 1 crédito)</option><option value="3">3 meses (90 dias · 3 créditos)</option><option value="6">6 meses (180 dias · 6 créditos)</option><option value="12">12 meses (360 dias · 12 créditos)</option></select></label>';
    echo '</div><label><input type="checkbox" name="auto_block" checked> Bloquear automaticamente ao vencer</label><p><button>Cadastrar cliente</button></p></form></section>';
}

if (isset($_GET['delete'])) {
    echo '<section class="panel"><h2>Excluir acesso deste cliente?</h2><p>O acesso será revogado no aplicativo na próxima verificação. A conta no provedor não será apagada.</p>';
    action_form('user_delete', (int)$_GET['delete'], 'Excluir acesso', 'danger');
    echo '</section>';
}

$scope = client_scope_sql('cb');
$rows = execute(
    "SELECT u.*, s.name AS server_name, cb.plan_name, cb.monthly_price, cb.whatsapp, cb.expires_at, r.username AS reseller_name
     FROM users u
     LEFT JOIN servers s ON s.id=u.server_id
     LEFT JOIN client_billing cb ON cb.user_id=u.id
     LEFT JOIN resellers r ON r.id=cb.reseller_id
     WHERE " . manual_visible_sql() . " AND " . $scope . "
     ORDER BY u.last_seen DESC LIMIT 500"
)->fetchAll();

echo '<div class="table-wrap"><table><thead><tr><th>Nome</th><th>Usuário</th><th>Servidor</th><th>Vencimento</th><th>Status</th><th>Revenda</th><th>Ações</th></tr></thead><tbody>';
foreach ($rows as $u) {
    $exp = (int)($u['expires_at'] ?? 0);
    $wa = client_whatsapp_link((string)($u['whatsapp'] ?? ''), (string)($u['display_name'] ?: $u['username']), (string)$u['username'], $exp, (float)($u['monthly_price'] ?? 0));
    echo '<tr>';
    echo '<td>' . h($u['display_name'] ?: '—') . '</td>';
    echo '<td><strong>' . h($u['username']) . '</strong></td>';
    echo '<td>' . h($u['server_name'] ?? 'Sem servidor') . '</td>';
    echo '<td>' . ($exp > 0 ? date('d/m/Y', $exp) : '—') . '</td>';
    echo '<td>' . h($u['blocked'] ? 'Bloqueado' : ($u['status'] ?: 'Ativo')) . '</td>';
    echo '<td>' . h($u['reseller_name'] ?: 'Admin') . '</td>';
    echo '<td>';
    echo '<form method="post" style="display:inline">' . csrf_field() . '<input type="hidden" name="action" value="client_renew"><input type="hidden" name="id" value="' . (int)$u['id'] . '"><input type="hidden" name="months" value="1"><button class="quiet">+1m</button></form> ';
    if ($wa !== '') echo '<a class="button quiet" target="_blank" rel="noopener" href="' . h($wa) . '">WhatsApp</a> ';
    echo '<a class="button quiet" href="' . h(panel_path('/?page=users&edit=' . (int)$u['id'])) . '">Editar</a> ';
    echo '<a class="button danger" href="' . h(panel_path('/?page=users&delete=' . (int)$u['id'])) . '">Excluir</a>';
    echo '</td></tr>';
}
echo '</tbody></table></div>';
