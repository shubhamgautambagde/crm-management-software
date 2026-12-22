<?php
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));

function app_config(): array {
    static $cfg = null;
    if ($cfg !== null) return $cfg;
    $file = APP_ROOT . '/config.php';
    if (is_file($file)) {
        $cfg = require $file;
        $cfg['demo_mode'] = $cfg['demo_mode'] ?? false;
    } else {
        // Zero-config SQLite DEMO fallback (labeled in UI). Production = MySQL via installer/config.php.
        $cfg = [
            'app_name' => 'PipelineCRM',
            'db_driver' => 'sqlite',
            'db_path' => APP_ROOT . '/storage/demo.sqlite',
            'demo_mode' => true,
            'base_url' => '',
        ];
    }
    $cfg += ['app_name' => 'PipelineCRM', 'db_driver' => 'mysql', 'db_host' => '127.0.0.1',
        'db_port' => 3306, 'db_name' => '', 'db_user' => '', 'db_pass' => '', 'db_path' => APP_ROOT . '/storage/app.sqlite'];
    return $cfg;
}

function db(): PDO {
    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;
    $c = app_config();
    $opts = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
             PDO::ATTR_EMULATE_PREPARES => false];
    if (($c['db_driver'] ?? 'mysql') === 'sqlite') {
        $dir = dirname($c['db_path']);
        if (!is_dir($dir)) mkdir($dir, 0775, true);
        $pdo = new PDO('sqlite:' . $c['db_path'], null, null, $opts);
        $pdo->exec('PRAGMA foreign_keys = ON');
        create_schema_sqlite($pdo);
    } else {
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $c['db_host'], (int)$c['db_port'], $c['db_name']);
        $pdo = new PDO($dsn, $c['db_user'], $c['db_pass'], $opts);
    }
    return $pdo;
}

/** For tests: inject an in-memory PDO. */
function db_set(PDO $pdo): void { $GLOBALS['__test_pdo'] = $pdo; }
function pdo(): PDO { return $GLOBALS['__test_pdo'] ?? db(); }

function q(string $sql, array $params = []): PDOStatement {
    $st = pdo()->prepare($sql);
    $st->execute($params);
    return $st;
}
function one(string $sql, array $params = []): ?array { $r = q($sql, $params)->fetch(); return $r ?: null; }
function all(string $sql, array $params = []): array { return q($sql, $params)->fetchAll(); }
function now(): string { return gmdate('Y-m-d H:i:s'); }
function e($v): string { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }
function money($v, string $cur = 'INR'): string {
    $sym = ['INR' => '₹'][$cur] ?? ($cur . ' ');
    return $sym . number_format((float)$v, 2);
}
function redirect(string $url): never { header('Location: ' . $url); exit; }
function flash(string $msg, string $type = 'success'): void { $_SESSION['flash'][] = [$type, $msg]; }
function flashes(): array { $f = $_SESSION['flash'] ?? []; unset($_SESSION['flash']); return $f; }

function start_session(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true,
        'samesite' => 'Lax', 'secure' => $https]);
    session_start();
    if (isset($_SESSION['last_seen']) && time() - (int)$_SESSION['last_seen'] > 8 * 3600) {
        $_SESSION = []; session_regenerate_id(true);
    }
    $_SESSION['last_seen'] = time();
}
function csrf_token(): string {
    start_session();
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">'; }
function csrf_check(): void {
    start_session();
    $t = $_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!is_string($t) || empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $t)) {
        http_response_code(419); exit('CSRF token mismatch. Go back and retry.');
    }
}

function current_user(): ?array {
    start_session();
    if (empty($_SESSION['user_id'])) return null;
    static $u = false;
    if ($u === false) $u = one('SELECT * FROM users WHERE id = ?', [(int)$_SESSION['user_id']]);
    return $u ?: null;
}
/** Current workspace + role for logged-in user, or null. */
function current_workspace(): ?array {
    $u = current_user(); if (!$u) return null;
    start_session();
    $wid = (int)($_SESSION['workspace_id'] ?? 0);
    $sql = 'SELECT w.*, m.role FROM workspaces w JOIN workspace_members m ON m.workspace_id = w.id AND m.user_id = ?';
    $ws = $wid ? one($sql . ' WHERE w.id = ?', [$u['id'], $wid]) : null;
    if (!$ws) $ws = one($sql . ' ORDER BY w.id LIMIT 1', [$u['id']]);
    if ($ws) $_SESSION['workspace_id'] = (int)$ws['id'];
    return $ws;
}
function require_login(): array {
    $u = current_user();
    if (!$u) redirect('?r=login');
    $ws = current_workspace();
    if (!$ws) { flash('No workspace membership found. Contact your admin.', 'error'); redirect('?r=logout'); }
    return [$u, $ws];
}
function can_write(array $ws): bool { return in_array($ws['role'], ['owner', 'admin', 'member'], true); }
function is_admin(array $ws): bool { return in_array($ws['role'], ['owner', 'admin'], true); }
function require_write(array $ws): void {
    if (!can_write($ws)) { http_response_code(403); exit('Read-only (viewer) role: changes are not permitted.'); }
}
function require_admin(array $ws): void {
    if (!is_admin($ws)) { http_response_code(403); exit('Admin role required.'); }
}
function audit(int $wid, ?int $uid, string $action, string $etype = '', ?int $eid = null, string $details = ''): void {
    q('INSERT INTO audit_logs (workspace_id,user_id,action,entity_type,entity_id,details,created_at) VALUES (?,?,?,?,?,?,?)',
        [$wid, $uid, $action, $etype, $eid, mb_substr($details, 0, 500), now()]);
}
function notify(int $wid, int $uid, string $title, string $body = '', ?string $dedupe = null): void {
    try {
        q('INSERT INTO notifications (workspace_id,user_id,title,body,dedupe_key,created_at) VALUES (?,?,?,?,?,?)',
            [$wid, $uid, $title, $body, $dedupe, now()]);
    } catch (PDOException $ex) { /* dedupe_key unique: already notified */ }
}

/** Default pipeline + workspace creation. Returns workspace id. */
function create_workspace(PDO $pdo, int $ownerId, string $name, string $currency = 'INR', string $tz = 'Asia/Kolkata'): int {
    $st = $pdo->prepare('INSERT INTO workspaces (name,currency,timezone,plan,created_at) VALUES (?,?,?,?,?)');
    $st->execute([$name, $currency, $tz, 'free', now()]);
    $wid = (int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO workspace_members (workspace_id,user_id,role,created_at) VALUES (?,?,?,?)')
        ->execute([$wid, $ownerId, 'owner', now()]);
    $stages = [['New', 10, 0, 0], ['Qualified', 25, 0, 0], ['Proposal Sent', 50, 0, 0],
               ['Negotiation', 75, 0, 0], ['Won', 100, 1, 0], ['Lost', 0, 0, 1]];
    $ins = $pdo->prepare('INSERT INTO pipeline_stages (workspace_id,name,sort_order,probability,is_won,is_lost) VALUES (?,?,?,?,?,?)');
    foreach ($stages as $i => $s) $ins->execute([$wid, $s[0], $i + 1, $s[1], $s[2], $s[3]]);
    return $wid;
}

/**
 * Move a deal to a stage atomically: update deal + write history + audit in one transaction.
 * Returns [ok, error]. Enforces workspace scope (IDOR-safe).
 */
function move_deal_stage(PDO $pdo, int $wid, int $dealId, int $stageId, int $actorId, string $note = ''): array {
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('SELECT * FROM deals WHERE id=? AND workspace_id=?');
        $st->execute([$dealId, $wid]); $deal = $st->fetch(PDO::FETCH_ASSOC);
        if (!$deal) { $pdo->rollBack(); return [false, 'Deal not found in this workspace.']; }
        if (!empty($deal['archived_at'])) { $pdo->rollBack(); return [false, 'Archived deals cannot change stage. Restore it first.']; }
        $st = $pdo->prepare('SELECT * FROM pipeline_stages WHERE id=? AND workspace_id=?');
        $st->execute([$stageId, $wid]); $stage = $st->fetch(PDO::FETCH_ASSOC);
        if (!$stage) { $pdo->rollBack(); return [false, 'Stage not found in this workspace.']; }
        if ((int)$deal['stage_id'] === $stageId) { $pdo->rollBack(); return [true, 'Already in that stage.']; }
        $status = $stage['is_won'] ? 'won' : ($stage['is_lost'] ? 'lost' : 'open');
        $pdo->prepare('UPDATE deals SET stage_id=?, status=?, probability=?, updated_at=? WHERE id=? AND workspace_id=?')
            ->execute([$stageId, $status, (int)$stage['probability'], now(), $dealId, $wid]);
        $pdo->prepare('INSERT INTO deal_stage_history (workspace_id,deal_id,from_stage_id,to_stage_id,changed_by,note,created_at) VALUES (?,?,?,?,?,?,?)')
            ->execute([$wid, $dealId, $deal['stage_id'], $stageId, $actorId, mb_substr($note, 0, 300), now()]);
        $pdo->prepare('INSERT INTO audit_logs (workspace_id,user_id,action,entity_type,entity_id,details,created_at) VALUES (?,?,?,?,?,?,?)')
            ->execute([$wid, $actorId, 'deal.stage_changed', 'deal', $dealId, 'Moved to ' . $stage['name'], now()]);
        $pdo->commit();
        return [true, 'Deal moved to ' . $stage['name'] . '.'];
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return [false, 'Stage change failed and was rolled back.'];
    }
}

/** CSV formula-injection guard for exports. */
function csv_safe($v): string {
    $s = (string)($v ?? '');
    if ($s !== '' && str_contains("=+-@\t\r", $s[0])) $s = "'" . $s;
    return $s;
}
function valid_email(string $s): bool { return (bool)filter_var($s, FILTER_VALIDATE_EMAIL); }

/** Parse import CSV text into rows; flag duplicates against existing emails + within file. */
function parse_import_csv(string $text, array $existingEmails): array {
    $lines = preg_split('/\r\n|\r|\n/', trim($text)) ?: [];
    if (!$lines) return [[], 'Empty file.'];
    $header = array_map(fn($h) => strtolower(trim((string)$h)), str_getcsv(array_shift($lines)));
    foreach (['name'] as $req) if (!in_array($req, $header, true)) return [[], "Missing required column: $req (header row needed: name,email,phone,company,source)"];
    $existing = array_flip(array_map(fn($x) => strtolower(trim((string)$x)), $existingEmails));
    $seen = []; $rows = [];
    foreach ($lines as $line) {
        if (trim($line) === '') continue;
        if (count($rows) >= 500) break;
        $cols = str_getcsv($line);
        $row = [];
        foreach ($header as $i => $h) $row[$h] = trim((string)($cols[$i] ?? ''));
        $email = strtolower($row['email'] ?? '');
        $row['_status'] = 'new';
        if (($row['name'] ?? '') === '') $row['_status'] = 'invalid: name missing';
        elseif ($email !== '' && !valid_email($email)) $row['_status'] = 'invalid: bad email';
        elseif ($email !== '' && (isset($existing[$email]) || isset($seen[$email]))) $row['_status'] = 'duplicate';
        if ($email !== '') $seen[$email] = true;
        $rows[] = $row;
    }
    return [$rows, ''];
}

function plan_seat_limit(string $plan): int { return ['free' => 3, 'starter' => 10, 'growth' => 50][$plan] ?? 3; }

function create_schema_sqlite(PDO $pdo): void {
    $sql = [
    "CREATE TABLE IF NOT EXISTS users (id INTEGER PRIMARY KEY AUTOINCREMENT, name VARCHAR(120) NOT NULL, email VARCHAR(190) NOT NULL UNIQUE, password_hash VARCHAR(255) NOT NULL, created_at DATETIME NOT NULL)",
    "CREATE TABLE IF NOT EXISTS workspaces (id INTEGER PRIMARY KEY AUTOINCREMENT, name VARCHAR(160) NOT NULL, currency VARCHAR(3) NOT NULL DEFAULT 'INR', timezone VARCHAR(64) NOT NULL DEFAULT 'Asia/Kolkata', plan VARCHAR(30) NOT NULL DEFAULT 'free', created_at DATETIME NOT NULL)",
    "CREATE TABLE IF NOT EXISTS workspace_members (workspace_id INTEGER NOT NULL, user_id INTEGER NOT NULL, role VARCHAR(20) NOT NULL DEFAULT 'member', created_at DATETIME NOT NULL, PRIMARY KEY (workspace_id,user_id))",
    "CREATE TABLE IF NOT EXISTS pipeline_stages (id INTEGER PRIMARY KEY AUTOINCREMENT, workspace_id INTEGER NOT NULL, name VARCHAR(80) NOT NULL, sort_order INTEGER NOT NULL DEFAULT 0, probability INTEGER NOT NULL DEFAULT 0, is_won INTEGER NOT NULL DEFAULT 0, is_lost INTEGER NOT NULL DEFAULT 0)",
    "CREATE TABLE IF NOT EXISTS companies (id INTEGER PRIMARY KEY AUTOINCREMENT, workspace_id INTEGER NOT NULL, name VARCHAR(160) NOT NULL, industry VARCHAR(100), website VARCHAR(255), phone VARCHAR(40), city VARCHAR(100), owner_id INTEGER, notes TEXT, archived_at DATETIME, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL)",
    "CREATE TABLE IF NOT EXISTS contacts (id INTEGER PRIMARY KEY AUTOINCREMENT, workspace_id INTEGER NOT NULL, company_id INTEGER, name VARCHAR(160) NOT NULL, email VARCHAR(190), phone VARCHAR(40), job_title VARCHAR(100), owner_id INTEGER, tags VARCHAR(255), notes TEXT, archived_at DATETIME, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL)",
    "CREATE TABLE IF NOT EXISTS leads (id INTEGER PRIMARY KEY AUTOINCREMENT, workspace_id INTEGER NOT NULL, name VARCHAR(160) NOT NULL, email VARCHAR(190), phone VARCHAR(40), company_name VARCHAR(160), source VARCHAR(60), status VARCHAR(30) NOT NULL DEFAULT 'new', score INTEGER NOT NULL DEFAULT 0, owner_id INTEGER, notes TEXT, converted_contact_id INTEGER, archived_at DATETIME, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL)",
    "CREATE TABLE IF NOT EXISTS deals (id INTEGER PRIMARY KEY AUTOINCREMENT, workspace_id INTEGER NOT NULL, title VARCHAR(200) NOT NULL, contact_id INTEGER, company_id INTEGER, stage_id INTEGER NOT NULL, value DECIMAL(14,2) NOT NULL DEFAULT 0, currency VARCHAR(3) NOT NULL DEFAULT 'INR', probability INTEGER NOT NULL DEFAULT 10, expected_close DATE, owner_id INTEGER, status VARCHAR(20) NOT NULL DEFAULT 'open', archived_at DATETIME, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL)",
    "CREATE TABLE IF NOT EXISTS deal_stage_history (id INTEGER PRIMARY KEY AUTOINCREMENT, workspace_id INTEGER NOT NULL, deal_id INTEGER NOT NULL, from_stage_id INTEGER, to_stage_id INTEGER NOT NULL, changed_by INTEGER, note VARCHAR(300), created_at DATETIME NOT NULL)",
    "CREATE TABLE IF NOT EXISTS activities (id INTEGER PRIMARY KEY AUTOINCREMENT, workspace_id INTEGER NOT NULL, entity_type VARCHAR(30) NOT NULL, entity_id INTEGER NOT NULL, type VARCHAR(30) NOT NULL DEFAULT 'note', title VARCHAR(200) NOT NULL, body TEXT, due_at DATETIME, completed_at DATETIME, created_by INTEGER, created_at DATETIME NOT NULL)",
    "CREATE TABLE IF NOT EXISTS tasks (id INTEGER PRIMARY KEY AUTOINCREMENT, workspace_id INTEGER NOT NULL, title VARCHAR(200) NOT NULL, entity_type VARCHAR(30), entity_id INTEGER, assignee_id INTEGER, due_at DATETIME, priority VARCHAR(10) NOT NULL DEFAULT 'normal', status VARCHAR(20) NOT NULL DEFAULT 'open', completed_at DATETIME, created_by INTEGER, created_at DATETIME NOT NULL)",
    "CREATE TABLE IF NOT EXISTS audit_logs (id INTEGER PRIMARY KEY AUTOINCREMENT, workspace_id INTEGER NOT NULL, user_id INTEGER, action VARCHAR(80) NOT NULL, entity_type VARCHAR(30), entity_id INTEGER, details VARCHAR(500), created_at DATETIME NOT NULL)",
    "CREATE TABLE IF NOT EXISTS notifications (id INTEGER PRIMARY KEY AUTOINCREMENT, workspace_id INTEGER NOT NULL, user_id INTEGER NOT NULL, title VARCHAR(200) NOT NULL, body TEXT, is_read INTEGER NOT NULL DEFAULT 0, dedupe_key VARCHAR(120) UNIQUE, created_at DATETIME NOT NULL)",
    "CREATE TABLE IF NOT EXISTS password_resets (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL, token_hash VARCHAR(64) NOT NULL, expires_at DATETIME NOT NULL, used_at DATETIME, created_at DATETIME NOT NULL)",
    "CREATE TABLE IF NOT EXISTS login_attempts (id INTEGER PRIMARY KEY AUTOINCREMENT, email VARCHAR(190) NOT NULL, ip VARCHAR(45), success INTEGER NOT NULL DEFAULT 0, attempted_at DATETIME NOT NULL)",
    "CREATE INDEX IF NOT EXISTS idx_contacts_ws ON contacts(workspace_id, archived_at)",
    "CREATE INDEX IF NOT EXISTS idx_leads_ws ON leads(workspace_id, status)",
    "CREATE INDEX IF NOT EXISTS idx_deals_ws ON deals(workspace_id, stage_id, status)",
    "CREATE INDEX IF NOT EXISTS idx_tasks_ws ON tasks(workspace_id, status, due_at)",
    "CREATE INDEX IF NOT EXISTS idx_act_entity ON activities(workspace_id, entity_type, entity_id)",
    ];
    foreach ($sql as $s) $pdo->exec($s);
}
