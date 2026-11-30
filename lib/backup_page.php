<?php
require_admin_only();
reseller_schema();

echo '<section class="panel"><p class="eyebrow">SEGURANÇA E RELATÓRIOS</p><h2>Backup e Exportação</h2>';
echo '<p class="muted">Faça o download completo do banco SQLite (clientes, servidores, revendas, ativações e configurações) ou exporte a lista de clientes e vencimentos para Excel/CSV.</p>';
echo '<div class="connection-actions">';
echo '<a class="button" href="' . h(panel_path('/?page=backup&download_db=1')) . '">Baixar backup SQLite (.sqlite)</a> ';
echo '<a class="button quiet" href="' . h(panel_path('/?page=backup&export_csv=1')) . '">Exportar clientes (CSV)</a>';
echo '</div></section>';

$logs = execute('SELECT event, subject, created_at FROM logs ORDER BY id DESC LIMIT 60')->fetchAll();
echo '<section class="panel"><h2>Logs recentes do sistema</h2><div class="table-wrap"><table><thead><tr><th>Evento</th><th>Detalhe</th><th>Data</th></tr></thead><tbody>';
foreach ($logs as $l) {
    echo '<tr><td><strong>' . h($l['event']) . '</strong></td><td>' . h($l['subject']) . '</td><td>' . date('d/m/Y H:i', (int)$l['created_at']) . '</td></tr>';
}
echo '</tbody></table></div></section>';
