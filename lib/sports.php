<?php
function sports_defaults(): array {
    return [
        'sports_api_url' => 'https://xsender.painelmaster.lol/retornojogosmx.json',
        'sports_tomorrow_api_url' => 'https://apisportmax.painelmaster.lol/jogosamanha.json',
    ];
}

function sports_url($value): string {
    if (!is_string($value)) throw new InvalidArgumentException('Informe uma URL completa HTTP ou HTTPS para cada API de futebol.');
    $value = trim($value);
    if (strlen($value) > 2000 || !filter_var($value, FILTER_VALIDATE_URL)
        || !in_array(strtolower((string)parse_url($value, PHP_URL_SCHEME)), ['http', 'https'], true)
        || !parse_url($value, PHP_URL_HOST)) {
        throw new InvalidArgumentException('Informe uma URL completa HTTP ou HTTPS para cada API de futebol (até 2.000 caracteres).');
    }
    return $value;
}

// Supply defaults before the first admin save, including for existing installations.
function sports_config(array $settings): array {
    foreach (sports_defaults() as $key => $default) {
        try { $settings[$key] = sports_url($settings[$key] ?? $default); }
        catch (InvalidArgumentException $e) { $settings[$key] = $default; }
    }
    return $settings;
}

function sports_save(array $input): void {
    $values = [];
    foreach (sports_defaults() as $key => $default) $values[$key] = sports_url($input[$key] ?? null);
    db()->beginTransaction();
    try {
        foreach ($values as $key => $value) setting_put($key, $value);
        audit('sports_config_updated');
        db()->commit();
    } catch (Throwable $e) {
        if (db()->inTransaction()) db()->rollBack();
        throw $e;
    }
}
