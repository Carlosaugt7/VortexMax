<?php
echo '<section class="panel"><p class="eyebrow">VORTEX TV / FUTEBOL</p><h2>APIs de futebol</h2><p class="muted">Informe a URL completa do JSON de jogos de hoje e de amanhã. Esses endereços são enviados ao aplicativo quando ele atualiza as configurações.</p><form method="post">'.csrf_field().'<input type="hidden" name="action" value="sports_save"><div class="grid">';
foreach (['sports_api_url' => 'URL da API de jogos de hoje', 'sports_tomorrow_api_url' => 'URL da API de jogos de amanhã'] as $key => $label) {
    echo '<label>'.h($label).'<input type="url" name="'.h($key).'" value="'.h($s[$key]).'" required maxlength="2000" spellcheck="false"></label>';
}
echo '</div><button>Salvar futebol</button></form></section>';
