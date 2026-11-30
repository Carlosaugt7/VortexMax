<?php
reseller_sync_expirations();
$now = time();
$soon = $now + 3 * 86400;
$scope = client_scope_sql('cb');
$filter = (string)($_GET['filter'] ?? 'all');

$rows = execute(
    "SELECT u.id, u.display_name, u.username, u.blocked, s.name AS server_name,
            cb.plan_name, cb.monthly_price, cb.whatsapp, cb.expires_at, cb.auto_block,
            r.username AS reseller_name
     FROM users u
     LEFT JOIN servers s ON s.id = u.server_id
     LEFT JOIN client_billing cb ON cb.user_id = u.id
     LEFT JOIN resellers r ON r.id = cb.reseller_id
     WHERE " . manual_visible_sql() . " AND " . $scope . "
     ORDER BY COALESCE(cb.expires_at, 9999999999) ASC, u.last_seen DESC LIMIT 500"
)->fetchAll();

$activeCnt = 0; $expiringCnt = 0; $expiredCnt = 0; $monthlyTotal = 0.0;
foreach ($rows as $row) {
    $exp = (int)($row['expires_at'] ?? 0);
    if ($exp > 0 && $exp <= $now) {
        $expiredCnt++;
    } elseif ($exp > $now && $exp <= $soon) {
        $expiringCnt++;
        $activeCnt++;
        $monthlyTotal += (float)($row['monthly_price'] ?? 0);
    } elseif (!$row['blocked']) {
        $activeCnt++;
        $monthlyTotal += (float)($row['monthly_price'] ?? 0);
    }
}

echo '<section class="grid dashboard-metrics">';
echo '<article class="panel"><p>Clientes ativos</p><h2>' . $activeCnt . '</h2></article>';
echo '<article class="panel"><p>Vencendo em 3 dias</p><h2>' . $expiringCnt . '</h2></article>';
echo '<article class="panel"><p>Vencidos</p><h2>' . $expiredCnt . '</h2></article>';
echo '<article class="panel"><p>Previsão mensal</p><h2>R$ ' . number_format($monthlyTotal, 2, ',', '.') . '</h2></article>';
echo '</section>';

echo '<section class="panel"><div class="connection-actions">';
foreach (['all' => 'Todos', 'expiring' => 'Vencendo (3 dias)', 'expired' => 'Vencidos', 'active' => 'Ativos'] as $k => $lbl) {
    $cls = $filter === $k ? 'button' : 'button quiet';
    echo '<a class="' . $cls . '" href="' . h(panel_path('/?page=finance&filter=' . $k)) . '">' . h($lbl) . '</a>';
}
echo '</div></section>';

echo '<div class="table-wrap"><table><thead><tr><th>Cliente</th><th>Usuário</th><th>Plano</th><th>Valor</th><th>Vencimento</th><th>Status</th><th>Revenda</th><th>Ações</th></tr></thead><tbody>';
foreach ($rows as $r) {
    $exp = (int)($r['expires_at'] ?? 0);
    $isExpired = $exp > 0 && $exp <= $now;
    $isExpiring = $exp > $now && $exp <= $soon;

    if ($filter === 'expired' && !$isExpired) continue;
    if ($filter === 'expiring' && !$isExpiring) continue;
    if ($filter === 'active' && ($isExpired || $r['blocked'])) continue;

    $statusText = $r['blocked'] ? 'Bloqueado' : ($isExpired ? 'Vencido' : ($isExpiring ? 'Vence em breve' : 'Ativo'));
    $wa = client_whatsapp_link((string)($r['whatsapp'] ?? ''), (string)($r['display_name'] ?: $r['username']), (string)$r['username'], $exp, (float)($r['monthly_price'] ?? 0));

    echo '<tr>';
    echo '<td>' . h($r['display_name'] ?: '—') . '</td>';
    echo '<td><strong>' . h($r['username']) . '</strong></td>';
    echo '<td>' . h($r['plan_name'] ?: 'Mensal') . '</td>';
    echo '<td>' . ($r['monthly_price'] > 0 ? 'R$ ' . number_format((float)$r['monthly_price'], 2, ',', '.') : '—') . '</td>';
    echo '<td>' . ($exp > 0 ? date('d/m/Y', $exp) : 'Sem data') . '</td>';
    echo '<td>' . h($statusText) . '</td>';
    echo '<td>' . h($r['reseller_name'] ?: 'Admin') . '</td>';
    echo '<td>';
    echo '<form method="post" style="display:inline">' . csrf_field() . '<input type="hidden" name="action" value="client_renew"><input type="hidden" name="id" value="' . (int)$r['id'] . '"><input type="hidden" name="months" value="1"><button class="quiet">+1 mês</button></form> ';
    if ($wa !== '') {
        echo '<a class="button quiet" target="_blank" rel="noopener" href="' . h($wa) . '">WhatsApp</a> ';
    }
    echo '<a class="button quiet" href="' . h(panel_path('/?page=users&edit=' . (int)$r['id'])) . '">Editar</a>';
    echo '</td></tr>';
}
echo '</tbody></table></div>';
