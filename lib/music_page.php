<?php
$music=music_public_config($s);
echo '<section class="panel"><p class="eyebrow">VORTEX TV / MÚSICA</p><h2>Música no aplicativo</h2><p>Busque músicas, organize favoritos e escute no aplicativo.</p><form method="post">'.csrf_field().'<input type="hidden" name="action" value="music_save">';
echo '<label><input type="checkbox" name="music_enabled" '.($music['music_enabled']==='1'?'checked':'').'> Exibir Música no aplicativo</label><p><button type="submit">Salvar</button></p></form></section>';
