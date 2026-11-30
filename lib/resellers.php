<?php
declare(strict_types=1);

/**
 * Reseller hierarchy, credit packages, client billing/expirations and auto-blocking.
 */
function reseller_schema(): void {
    static $ready = false;
    if ($ready) return;

    execute("CREATE TABLE IF NOT EXISTS resellers(
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        username TEXT NOT NULL UNIQUE,
        password_hash TEXT NOT NULL,
        display_name TEXT NOT NULL DEFAULT '',
        role TEXT NOT NULL DEFAULT 'reseller',
        parent_id INTEGER,
        plan_tier TEXT NOT NULL DEFAULT 'Iniciante',
        credits INTEGER NOT NULL DEFAULT 0,
        active INTEGER NOT NULL DEFAULT 1,
        whatsapp TEXT NOT NULL DEFAULT '',
        created_at INTEGER NOT NULL,
        last_login INTEGER NOT NULL DEFAULT 0,
        FOREIGN KEY(parent_id) REFERENCES resellers(id)
    )");

    execute("CREATE TABLE IF NOT EXISTS credit_logs(
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        reseller_id INTEGER NOT NULL,
        actor_label TEXT NOT NULL,
        kind TEXT NOT NULL,
        amount INTEGER NOT NULL,
        balance_after INTEGER NOT NULL,
        note TEXT NOT NULL DEFAULT '',
        created_at INTEGER NOT NULL,
        FOREIGN KEY(reseller_id) REFERENCES resellers(id)
    )");

    execute("CREATE TABLE IF NOT EXISTS client_billing(
        user_id INTEGER PRIMARY KEY,
        reseller_id INTEGER,
        plan_name TEXT NOT NULL DEFAULT 'Mensal',
        monthly_price REAL NOT NULL DEFAULT 0,
        whatsapp TEXT NOT NULL DEFAULT '',
        expires_at INTEGER NOT NULL DEFAULT 0,
        auto_block INTEGER NOT NULL DEFAULT 1,
        notes TEXT NOT NULL DEFAULT '',
        updated_at INTEGER NOT NULL,
        FOREIGN KEY(user_id) REFERENCES users(id)
    )");

    execute("CREATE INDEX IF NOT EXISTS idx_resellers_parent ON resellers(parent_id)");
    execute("CREATE INDEX IF NOT EXISTS idx_billing_reseller ON client_billing(reseller_id)");
    execute("CREATE INDEX IF NOT EXISTS idx_billing_expires ON client_billing(expires_at)");
    $ready = true;
}

/** Official credit packages table. */
function reseller_packages(): array {
    return [
        'iniciante'     => ['label' => 'Iniciante',     'credits' => 10,   'role' => 'reseller'],
        'bronze'        => ['label' => 'Bronze',        'credits' => 20,   'role' => 'reseller'],
        'prata'         => ['label' => 'Prata',         'credits' => 50,   'role' => 'reseller'],
        'ouro'          => ['label' => 'Ouro',          'credits' => 100,  'role' => 'reseller'],
        'master_bronze' => ['label' => 'Master Bronze', 'credits' => 250,  'role' => 'master'],
        'master_prata'  => ['label' => 'Master Prata',  'credits' => 500,  'role' => 'master'],
        'master_ouro'   => ['label' => 'Master Ouro',   'credits' => 1000, 'role' => 'master'],
    ];
}

function auth_role(): string {
    return (string)($_SESSION['auth_role'] ?? 'admin');
}

function auth_is_admin(): bool {
    return auth_role() === 'admin';
}

function auth_is_master(): bool {
    return auth_role() === 'master';
}

function auth_reseller_id(): ?int {
    return isset($_SESSION['reseller_id']) ? (int)$_SESSION['reseller_id'] : null;
}

function auth_current_reseller(): ?array {
    $rid = auth_reseller_id();
    if ($rid === null) return null;
    reseller_schema();
    $row = execute('SELECT * FROM resellers WHERE id=?', [$rid])->fetch();
    return $row ?: null;
}

function auth_actor_label(): string {
    if (auth_is_admin()) return 'Admin';
    $r = auth_current_reseller();
    return $r ? ($r['display_name'] ?: $r['username']) : 'Revenda';
}

function require_admin_only(): void {
    if (!auth_is_admin()) {
        http_response_code(403);
        exit('Acesso restrito ao administrador principal.');
    }
}

function require_reseller_manager(): void {
    if (!auth_is_admin() && !auth_is_master()) {
        http_response_code(403);
        exit('Apenas Administrador ou Revenda Master podem gerenciar revendas.');
    }
}

/** Returns IDs of resellers visible to current user (self + direct sub-resellers for Master). */
function visible_reseller_ids(): array {
    reseller_schema();
    if (auth_is_admin()) {
        return array_map('intval', execute('SELECT id FROM resellers')->fetchAll(PDO::FETCH_COLUMN));
    }
    $rid = auth_reseller_id();
    if ($rid === null) return [];
    if (auth_is_master()) {
        $subs = array_map('intval', execute('SELECT id FROM resellers WHERE parent_id=?', [$rid])->fetchAll(PDO::FETCH_COLUMN));
        return array_values(array_unique(array_merge([$rid], $subs)));
    }
    return [$rid];
}

/** SQL condition to restrict `users` (aliased `u`) + `client_billing` (aliased `cb`) by ownership. */
function client_scope_sql(string $billingAlias = 'cb'): string {
    if (auth_is_admin()) return '1=1';
    $ids = visible_reseller_ids();
    if (!$ids) return '0=1';
    return $billingAlias . '.reseller_id IN (' . implode(',', $ids) . ')';
}

function can_manage_client(int $userId): bool {
    if (auth_is_admin()) return true;
    reseller_schema();
    $owner = execute('SELECT reseller_id FROM client_billing WHERE user_id=?', [$userId])->fetchColumn();
    if ($owner === false || $owner === null) return false;
    return in_array((int)$owner, visible_reseller_ids(), true);
}

function reseller_can_manage(int $targetId): bool {
    if (auth_is_admin()) return true;
    if (!auth_is_master()) return false;
    $row = execute('SELECT parent_id FROM resellers WHERE id=?', [$targetId])->fetch();
    return $row && (int)$row['parent_id'] === auth_reseller_id();
}

function record_credit_log(int $resellerId, string $kind, int $amount, int $balanceAfter, string $note = ''): void {
    execute(
        'INSERT INTO credit_logs(reseller_id, actor_label, kind, amount, balance_after, note, created_at) VALUES(?,?,?,?,?,?,?)',
        [$resellerId, auth_actor_label(), $kind, $amount, $balanceAfter, mb_substr($note, 0, 200), time()]
    );
}

/** Adjusts credits inside an active transaction, enforcing non-negative balance. */
function reseller_adjust_credits(int $resellerId, int $delta, string $kind, string $note = ''): int {
    $row = execute('SELECT credits, username FROM resellers WHERE id=?', [$resellerId])->fetch();
    if (!$row) throw new InvalidArgumentException('Revenda não encontrada.');
    $next = (int)$row['credits'] + $delta;
    if ($next < 0) {
        throw new InvalidArgumentException('Saldo de créditos insuficiente (' . (int)$row['credits'] . ' disponíveis).');
    }
    execute('UPDATE resellers SET credits=? WHERE id=?', [$next, $resellerId]);
    record_credit_log($resellerId, $kind, $delta, $next, $note);
    return $next;
}

function reseller_create_or_update(int $id, array $input): void {
    require_reseller_manager();
    reseller_schema();

    $username = trim((string)($input['username'] ?? ''));
    $name = trim((string)($input['display_name'] ?? ''));
    $whatsapp = preg_replace('/\D+/', '', (string)($input['whatsapp'] ?? ''));
    $password = (string)($input['password'] ?? '');
    $active = isset($input['active']) ? 1 : 0;

    if (!preg_match('/^[A-Za-z0-9_.@-]{3,100}$/', $username)) {
        throw new InvalidArgumentException('Usuário da revenda deve ter de 3 a 100 caracteres válidos.');
    }
    if (mb_strlen($name) > 120) throw new InvalidArgumentException('Nome muito longo.');

    $packages = reseller_packages();
    $pkgKey = (string)($input['package_key'] ?? 'iniciante');
    if (!isset($packages[$pkgKey])) throw new InvalidArgumentException('Pacote inválido.');
    $pkg = $packages[$pkgKey];

    // Masters can only create/manage standard sub-resellers; Admin can create both.
    $role = auth_is_admin() ? $pkg['role'] : 'reseller';
    $planLabel = $pkg['label'];

    db()->beginTransaction();
    try {
        if ($id > 0) {
            if (!reseller_can_manage($id)) throw new InvalidArgumentException('Sem permissão para editar esta revenda.');
            $existing = execute('SELECT * FROM resellers WHERE id=?', [$id])->fetch();
            if (!$existing) throw new InvalidArgumentException('Revenda não encontrada.');
            $hash = $existing['password_hash'];
            if ($password !== '') {
                if (strlen($password) < 6 || strlen($password) > 72) throw new InvalidArgumentException('A senha deve ter de 6 a 72 caracteres.');
                $hash = password_hash($password, PASSWORD_DEFAULT);
            }
            execute(
                'UPDATE resellers SET username=?, password_hash=?, display_name=?, role=?, plan_tier=?, whatsapp=?, active=? WHERE id=?',
                [$username, $hash, $name, auth_is_admin() ? $role : $existing['role'], $planLabel, $whatsapp, $active, $id]
            );
            audit('reseller_updated', $username);
        } else {
            if (strlen($password) < 6 || strlen($password) > 72) throw new InvalidArgumentException('Informe uma senha de 6 a 72 caracteres.');
            if (execute('SELECT 1 FROM admins WHERE username=? UNION ALL SELECT 1 FROM resellers WHERE username=?', [$username, $username])->fetchColumn()) {
                throw new InvalidArgumentException('Já existe um usuário/revenda com este login.');
            }
            $initialCredits = isset($input['custom_credits']) && $input['custom_credits'] !== ''
                ? max(0, (int)$input['custom_credits'])
                : (int)$pkg['credits'];

            if (auth_is_master()) {
                if ($initialCredits > 0) {
                    reseller_adjust_credits((int)auth_reseller_id(), -$initialCredits, 'transfer_out', 'Abertura de sub-revenda ' . $username);
                }
                $parentId = auth_reseller_id();
            } else {
                $parentId = null;
            }

            $hash = password_hash($password, PASSWORD_DEFAULT);
            execute(
                'INSERT INTO resellers(username, password_hash, display_name, role, parent_id, plan_tier, credits, active, whatsapp, created_at) VALUES(?,?,?,?,?,?,?,?,?,?)',
                [$username, $hash, $name, $role, $parentId, $planLabel, $initialCredits, 1, $whatsapp, time()]
            );
            $newId = (int)db()->lastInsertId();
            if ($initialCredits > 0) {
                record_credit_log($newId, 'package_credit', $initialCredits, $initialCredits, 'Pacote ' . $planLabel);
            }
            audit('reseller_created', $username . ' (' . $planLabel . ')');
        }
        db()->commit();
    } catch (Throwable $e) {
        if (db()->inTransaction()) db()->rollBack();
        throw $e;
    }
}

function reseller_recharge(int $targetId, int $amount, string $note = ''): void {
    require_reseller_manager();
    reseller_schema();
    if ($amount <= 0 || $amount > 100000) throw new InvalidArgumentException('Informe uma quantidade válida de créditos.');
    if (!reseller_can_manage($targetId)) throw new InvalidArgumentException('Sem permissão para recarregar esta revenda.');

    db()->beginTransaction();
    try {
        $target = execute('SELECT username FROM resellers WHERE id=?', [$targetId])->fetch();
        if (!$target) throw new InvalidArgumentException('Revenda não encontrada.');
        if (auth_is_master()) {
            reseller_adjust_credits((int)auth_reseller_id(), -$amount, 'transfer_out', 'Recarga para ' . $target['username']);
        }
        reseller_adjust_credits($targetId, $amount, 'recharge_in', $note !== '' ? $note : 'Recarga de créditos');
        audit('reseller_recharged', $target['username'] . ' +' . $amount);
        db()->commit();
    } catch (Throwable $e) {
        if (db()->inTransaction()) db()->rollBack();
        throw $e;
    }
}

/** Creates a new client user directly from the panel, consuming 1 credit per month for resellers. */
function client_create_from_panel(array $input): void {
    reseller_schema();
    require_once __DIR__ . '/manual_users.php';
    manual_schema();
    require_once __DIR__ . '/server_profiles.php';
    profiles_schema();

    $name = trim((string)($input['display_name'] ?? ''));
    $username = trim((string)($input['username'] ?? ''));
    $pass = (string)($input['password'] ?? '');
    $server = (int)($input['server_id'] ?? 0);
    $months = max(1, min(24, (int)($input['months'] ?? 1)));
    $planName = trim((string)($input['plan_name'] ?? 'Mensal'));
    $price = max(0.0, (float)str_replace(',', '.', (string)($input['monthly_price'] ?? '0')));
    $whatsapp = preg_replace('/\D+/', '', (string)($input['whatsapp'] ?? ''));
    $autoBlock = isset($input['auto_block']) ? 1 : 0;

    if ($username === '' || strlen($username) > 120 || mb_strlen($name) > 120 || $pass === '' || strlen($pass) > 200) {
        throw new InvalidArgumentException('Informe nome, usuário e senha válidos.');
    }
    if (!execute('SELECT id FROM servers WHERE id=? AND active=1', [$server])->fetchColumn()) {
        throw new InvalidArgumentException('Selecione um servidor ativo.');
    }
    if (execute('SELECT 1 FROM users WHERE username=? AND server_id=?', [$username, $server])->fetchColumn()) {
        throw new InvalidArgumentException('Este usuário já está cadastrado neste servidor.');
    }

    $now = time();
    $expiresAt = $now + ($months * 30 * 86400);
    $ownerResellerId = auth_is_admin()
        ? (($input['reseller_id'] ?? '') !== '' ? (int)$input['reseller_id'] : null)
        : auth_reseller_id();

    db()->beginTransaction();
    try {
        if (!auth_is_admin()) {
            reseller_adjust_credits((int)auth_reseller_id(), -$months, 'client_create', 'Novo cliente ' . $username . ' (' . $months . 'm)');
        }
        execute(
            'INSERT INTO users(username, server_id, display_name, status, expiration, first_seen, last_seen, blocked) VALUES(?,?,?,?,?,?,?,0)',
            [$username, $server, $name, 'Ativo', (string)$expiresAt, $now, $now]
        );
        $uid = (int)db()->lastInsertId();
        $payload = trial_seal(['password' => $pass], 'manual:' . $uid);
        execute('INSERT INTO manual_access(user_id, removed, password_payload) VALUES(?,0,?)', [$uid, $payload]);
        execute('DELETE FROM manual_revoked WHERE username=? AND server_id=?', [$username, $server]);
        profile_store($uid, $server, $username, $pass);

        execute(
            'INSERT INTO client_billing(user_id, reseller_id, plan_name, monthly_price, whatsapp, expires_at, auto_block, updated_at) VALUES(?,?,?,?,?,?,?,?)',
            [$uid, $ownerResellerId, $planName !== '' ? $planName : 'Mensal', $price, $whatsapp, $expiresAt, $autoBlock, $now]
        );
        audit('client_created', $username . ' (' . $months . 'm)');
        db()->commit();
    } catch (Throwable $e) {
        if (db()->inTransaction()) db()->rollBack();
        throw $e;
    }
}

/** Renews an existing client by N months (30 days each), deducting N credits if reseller. */
function client_renew(int $userId, int $months): void {
    reseller_schema();
    if (!can_manage_client($userId)) throw new InvalidArgumentException('Sem permissão para renovar este cliente.');
    $months = max(1, min(24, $months));
    $now = time();

    db()->beginTransaction();
    try {
        $u = execute('SELECT username FROM users WHERE id=?', [$userId])->fetch();
        if (!$u) throw new InvalidArgumentException('Cliente não encontrado.');
        $bill = execute('SELECT * FROM client_billing WHERE user_id=?', [$userId])->fetch();
        $base = ($bill && (int)$bill['expires_at'] > $now) ? (int)$bill['expires_at'] : $now;
        $newExp = $base + ($months * 30 * 86400);

        if (!auth_is_admin()) {
            reseller_adjust_credits((int)auth_reseller_id(), -$months, 'client_renew', 'Renovação ' . $u['username'] . ' (+' . $months . 'm)');
        }

        if ($bill) {
            execute('UPDATE client_billing SET expires_at=?, updated_at=? WHERE user_id=?', [$newExp, $now, $userId]);
        } else {
            execute(
                'INSERT INTO client_billing(user_id, reseller_id, plan_name, monthly_price, whatsapp, expires_at, auto_block, updated_at) VALUES(?,?,?,?,?,?,1,?)',
                [$userId, auth_reseller_id(), 'Mensal', 0, '', $newExp, $now]
            );
        }
        execute('UPDATE users SET blocked=0, expiration=?, status=? WHERE id=?', [(string)$newExp, 'Ativo', $userId]);
        audit('client_renewed', $u['username'] . ' +' . $months . 'm');
        db()->commit();
    } catch (Throwable $e) {
        if (db()->inTransaction()) db()->rollBack();
        throw $e;
    }
}

/** Automatically blocks expired clients that have auto_block enabled. */
function reseller_sync_expirations(): void {
    reseller_schema();
    $now = time();
    execute(
        "UPDATE users SET blocked=1, status='Vencido'
         WHERE blocked=0 AND id IN (
            SELECT user_id FROM client_billing WHERE auto_block=1 AND expires_at>0 AND expires_at<=?
         )",
        [$now]
    );
}

function client_whatsapp_link(string $phone, string $clientName, string $username, int $expiresAt, float $price): string {
    $digits = preg_replace('/\D+/', '', $phone);
    if ($digits === '') return '';
    if (strlen($digits) <= 11 && strpos($digits, '55') !== 0) $digits = '55' . $digits;
    $expStr = $expiresAt > 0 ? date('d/m/Y', $expiresAt) : 'a confirmar';
    $valStr = $price > 0 ? ' · Valor: R$ ' . number_format($price, 2, ',', '.') : '';
    $msg = "Olá {$clientName}! Passando para lembrar sobre seu acesso VORTEX ({$username}) com vencimento em {$expStr}{$valStr}. Deseja renovar?";
    return 'https://wa.me/' . $digits . '?text=' . rawurlencode($msg);
}
