<?php
require_reseller_manager();
$packages = reseller_packages();
$edit = isset($_GET['edit']) ? execute('SELECT * FROM resellers WHERE id=?', [(int)$_GET['edit']])->fetch() : null;
if ($edit && !reseller_can_manage((int)$edit['id'])) $edit = null;

if (auth_is_master()) {
    $me = auth_current_reseller();
    echo '<section class="panel"><p class="eyebrow">REVENDA MASTER</p><h2>Seu saldo: ' . (int)($me['credits'] ?? 0) . ' créditos</h2><p class="muted">Como Revenda Master, você pode abrir sub-revendas transferindo créditos do seu saldo. Sub-revendas atendem apenas clientes finais.</p></section>';
}

echo '<section class="panel"><h2>' . ($edit ? 'Editar revenda' : (auth_is_admin() ? 'Nova revenda / Revenda Master' : 'Nova sub-revenda')) . '</h2>';
echo '<form method="post">' . csrf_field() . '<input type="hidden" name="action" value="reseller_save"><input type="hidden" name="id" value="' . (int)($edit['id'] ?? 0) . '"><div class="grid">';
field('Nome / Empresa', 'display_name', $edit['display_name'] ?? '');
field('Login de acesso', 'username', $edit['username'] ?? '');
field($edit ? 'Nova senha (vazio mantém)' : 'Senha (mín. 6 caracteres)', 'password', '', 'password');
field('WhatsApp (DDD + número)', 'whatsapp', $edit['whatsapp'] ?? '');
echo '<label>Pacote / Cota<select name="package_key">';
foreach ($packages as $k => $pkg) {
    if (!auth_is_admin() && $pkg['role'] === 'master') continue;
    $sel = (($edit['plan_tier'] ?? 'Iniciante') === $pkg['label']) ? 'selected' : '';
    $tag = $pkg['role'] === 'master' ? 'Revenda Master' : 'Revenda';
    echo '<option value="' . h($k) . '" ' . $sel . '>' . h($pkg['label']) . ' — ' . (int)$pkg['credits'] . ' créditos (' . $tag . ')</option>';
}
echo '</select></label>';
if (!$edit) {
    echo '<label>Créditos iniciais (opcional, substitui o pacote)<input type="number" name="custom_credits" min="0" max="100000" placeholder="Padrão do pacote"></label>';
}
echo '</div>';
if ($edit) {
    echo '<label><input type="checkbox" name="active" ' . (($edit['active'] ?? 1) ? 'checked' : '') . '> Revenda ativa</label>';
}
echo '<p><button>' . ($edit ? 'Salvar revenda' : 'Criar revenda') . '</button></p></form></section>';

if (isset($_GET['recharge'])) {
    $rid = (int)$_GET['recharge'];
    if (reseller_can_manage($rid)) {
        $target = execute('SELECT id, username, display_name, credits FROM resellers WHERE id=?', [$rid])->fetch();
        if ($target) {
            echo '<section class="panel"><h2>Recarregar créditos: ' . h($target['display_name'] ?: $target['username']) . '</h2>';
            echo '<p class="muted">Saldo atual: <strong>' . (int)$target['credits'] . ' créditos</strong></p>';
            echo '<form method="post">' . csrf_field() . '<input type="hidden" name="action" value="reseller_recharge"><input type="hidden" name="id" value="' . (int)$target['id'] . '"><div class="grid">';
            echo '<label>Quantidade de créditos<input type="number" name="amount" min="1" max="100000" value="10" required></label>';
            field('Observação', 'note', 'Recarga de créditos');
            echo '</div><button>Adicionar créditos</button> <a class="button quiet" href="' . h(panel_path('/?page=resellers')) . '">Cancelar</a></form></section>';
        }
    }
}

$sql = auth_is_admin()
    ? 'SELECT r.*, p.username AS parent_name, (SELECT COUNT(*) FROM client_billing cb WHERE cb.reseller_id=r.id) AS total_clients FROM resellers r LEFT JOIN resellers p ON p.id=r.parent_id ORDER BY r.role DESC, r.id DESC'
    : 'SELECT r.*, p.username AS parent_name, (SELECT COUNT(*) FROM client_billing cb WHERE cb.reseller_id=r.id) AS total_clients FROM resellers r LEFT JOIN resellers p ON p.id=r.parent_id WHERE r.parent_id=' . (int)auth_reseller_id() . ' ORDER BY r.id DESC';
$rows = execute($sql)->fetchAll();

echo '<section class="panel"><h2>Revendas cadastradas (' . count($rows) . ')</h2><div class="table-wrap"><table><thead><tr><th>Nome</th><th>Login</th><th>Modo</th><th>Pacote</th><th>Créditos</th><th>Clientes</th><th>Superior</th><th>Status</th><th>Ações</th></tr></thead><tbody>';
foreach ($rows as $r) {
    $roleLabel = $r['role'] === 'master' ? 'Revenda Master' : 'Revenda';
    echo '<tr>';
    echo '<td>' . h($r['display_name'] ?: '—') . '</td>';
    echo '<td><strong>' . h($r['username']) . '</strong></td>';
    echo '<td>' . h($roleLabel) . '</td>';
    echo '<td>' . h($r['plan_tier']) . '</td>';
    echo '<td><strong>' . (int)$r['credits'] . '</strong></td>';
    echo '<td>' . (int)$r['total_clients'] . '</td>';
    echo '<td>' . h($r['parent_name'] ?: 'Admin') . '</td>';
    echo '<td>' . ($r['active'] ? 'Ativa' : 'Bloqueada') . '</td>';
    echo '<td><a class="button quiet" href="' . h(panel_path('/?page=resellers&recharge=' . (int)$r['id'])) . '">+ Créditos</a> <a class="button quiet" href="' . h(panel_path('/?page=resellers&edit=' . (int)$r['id'])) . '">Editar</a></td>';
    echo '</tr>';
}
echo '</tbody></table></div>' . (!$rows ? '<div class="empty">Nenhuma revenda cadastrada.</div>' : '') . '</section>';

echo '<section class="panel"><h2>Tabela de Pacotes (Cotas)</h2><div class="table-wrap"><table><thead><tr><th>Modo</th><th>Créditos</th><th>Tipo permitido</th></tr></thead><tbody>';
foreach ($packages as $pkg) {
    echo '<tr><td><strong>' . h($pkg['label']) . '</strong></td><td>' . number_format((int)$pkg['credits'], 0, ',', '.') . '</td><td>' . ($pkg['role'] === 'master' ? 'Revenda Master (abre sub-revendas)' : 'Revenda (cliente final)') . '</td></tr>';
}
echo '</tbody></table></div></section>';

$logSql = auth_is_admin()
    ? 'SELECT c.*, r.username FROM credit_logs c JOIN resellers r ON r.id=c.reseller_id ORDER BY c.id DESC LIMIT 40'
    : 'SELECT c.*, r.username FROM credit_logs c JOIN resellers r ON r.id=c.reseller_id WHERE c.reseller_id IN (' . implode(',', visible_reseller_ids() ?: [0]) . ') ORDER BY c.id DESC LIMIT 40';
$logs = execute($logSql)->fetchAll();
if ($logs) {
    echo '<section class="panel"><h2>Últimas movimentações de créditos</h2><div class="table-wrap"><table><thead><tr><th>Revenda</th><th>Operação</th><th>Qtd</th><th>Saldo após</th><th>Detalhe</th><th>Por</th><th>Data</th></tr></thead><tbody>';
    foreach ($logs as $l) {
        $sign = (int)$l['amount'] > 0 ? '+' . (int)$l['amount'] : (string)(int)$l['amount'];
        echo '<tr><td>' . h($l['username']) . '</td><td>' . h($l['kind']) . '</td><td><strong>' . h($sign) . '</strong></td><td>' . (int)$l['balance_after'] . '</td><td>' . h($l['note']) . '</td><td>' . h($l['actor_label']) . '</td><td>' . date('d/m/Y H:i', (int)$l['created_at']) . '</td></tr>';
    }
    echo '</tbody></table></div></section>';
}
