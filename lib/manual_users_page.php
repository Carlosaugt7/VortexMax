<?php
// Authenticated index.php owns CSRF and the layout.
echo '<section class="panel"><a class="button quiet" href="'.h(panel_path('/?page=users&accounts=1')).'">Gerenciar servidores dos usuários</a><p>Clientes de login manual e testes automáticos. A troca de DNS em Servidores atualiza o vínculo de todos os clientes desse servidor. Ativações M3U ficam na aba própria.</p></section>';
if(isset($_GET['edit'])){try{$u=manual_user((int)$_GET['edit']);
 echo '<section class="panel"><h2>Editar usuário</h2><form method="post">'.csrf_field().'<input type="hidden" name="action" value="user_save"><input type="hidden" name="id" value="'.(int)$u['id'].'"><div class="grid">';
 field('Nome do cliente','display_name',$u['display_name']);field('Usuário no provedor','username',$u['username']);field('Nova senha (deixe vazio para manter)','password','','password');
 echo '<label>Servidor<select name="server_id">';foreach(execute('SELECT id,name FROM servers WHERE active=1 ORDER BY name')->fetchAll() as $server)echo '<option value="'.(int)$server['id'].'" '.($server['id']==$u['server_id']?'selected':'').'>'.h($server['name']).'</option>';
 echo '</select></label></div><label><input type="checkbox" name="blocked" '.($u['blocked']?'checked':'').'> Bloquear acesso no aplicativo</label><p>Usuário e senha devem existir no provedor. Esta edição atualiza o acesso no app, sem alterar a conta no provedor.</p><button>Salvar usuário</button></form></section>';
 }catch(InvalidArgumentException $e){echo '<p>'.h($e->getMessage()).'</p>';}}
if(isset($_GET['delete'])){echo '<section class="panel"><h2>Excluir acesso deste usuário?</h2><p>O acesso será revogado no aplicativo na próxima verificação. A conta no provedor não será apagada.</p>';action_form('user_delete',(int)$_GET['delete'],'Excluir acesso','danger');echo '</section>';}
echo '<div class="table-wrap"><table><thead><tr><th>Nome</th><th>Usuário</th><th>Servidor</th><th>Status</th><th>Último acesso</th><th>Ações</th></tr></thead><tbody>';
foreach(execute('SELECT u.*,s.name AS server_name FROM users u LEFT JOIN servers s ON s.id=u.server_id WHERE '.manual_visible_sql().' ORDER BY u.last_seen DESC LIMIT 500')->fetchAll() as $u){
 echo '<tr><td>'.h($u['display_name']).'</td><td>'.h($u['username']).'</td><td>'.h($u['server_name']??'Sem servidor').'</td><td>'.h($u['blocked']?'Bloqueado':$u['status']).'</td><td>'.date('d/m/Y H:i',(int)$u['last_seen']).'</td><td><a class="button quiet" href="'.h(panel_path('/?page=users&edit='.(int)$u['id'])).'">Editar</a> <a class="button danger" href="'.h(panel_path('/?page=users&delete='.(int)$u['id'])).'">Excluir</a></td></tr>';
}
echo '</tbody></table></div>';

