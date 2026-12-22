<?php
declare(strict_types=1);
// CLI tests: php tests/run.php   (in-memory SQLite; no config/DB files touched)
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0; $fail = 0;
function check(string $name, bool $cond): void {
    global $pass, $fail;
    if ($cond) { $pass++; echo "PASS  $name\n"; }
    else { $fail++; echo "FAIL  $name\n"; }
}

$pdo = new PDO('sqlite::memory:', null, null,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
create_schema_sqlite($pdo);
db_set($pdo);

// Users + two isolated workspaces
$mkUser = function (string $name, string $email) use ($pdo): int {
    $pdo->prepare('INSERT INTO users (name,email,password_hash,created_at) VALUES (?,?,?,?)')
        ->execute([$name, $email, password_hash('secret-pass', PASSWORD_DEFAULT), now()]);
    return (int)$pdo->lastInsertId();
};
$alice = $mkUser('Alice', 'alice@example.com');
$bob = $mkUser('Bob', 'bob@example.com');
$wsA = create_workspace($pdo, $alice, 'Workspace A');
$wsB = create_workspace($pdo, $bob, 'Workspace B');
check('workspace creates 6 default stages', (int)one('SELECT COUNT(*) c FROM pipeline_stages WHERE workspace_id=?', [$wsA])['c'] === 6);
check('owner role assigned', one('SELECT role FROM workspace_members WHERE workspace_id=? AND user_id=?', [$wsA, $alice])['role'] === 'owner');
check('password_hash verifies', password_verify('secret-pass', one('SELECT password_hash FROM users WHERE id=?', [$alice])['password_hash']));
check('wrong password rejected', !password_verify('nope', one('SELECT password_hash FROM users WHERE id=?', [$alice])['password_hash']));

$stagesA = all('SELECT * FROM pipeline_stages WHERE workspace_id=? ORDER BY sort_order', [$wsA]);
$stagesB = all('SELECT * FROM pipeline_stages WHERE workspace_id=? ORDER BY sort_order', [$wsB]);

// Deal + atomic stage move with history/audit
q('INSERT INTO deals (workspace_id,title,stage_id,value,currency,probability,owner_id,status,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?)',
    [$wsA, 'Test deal', $stagesA[0]['id'], 10000, 'INR', 10, $alice, 'open', now(), now()]);
$dealId = (int)$pdo->lastInsertId();
[$ok, $msg] = move_deal_stage($pdo, $wsA, $dealId, (int)$stagesA[2]['id'], $alice, 'Proposal sent');
check('stage move succeeds', $ok);
$d = one('SELECT * FROM deals WHERE id=?', [$dealId]);
check('deal stage+probability updated', (int)$d['stage_id'] === (int)$stagesA[2]['id'] && (int)$d['probability'] === 50);
check('stage history written', (int)one('SELECT COUNT(*) c FROM deal_stage_history WHERE deal_id=?', [$dealId])['c'] === 1);
check('audit written', (int)one("SELECT COUNT(*) c FROM audit_logs WHERE action='deal.stage_changed' AND entity_id=?", [$dealId])['c'] === 1);

// Cross-tenant negative tests (IDOR)
[$ok2] = move_deal_stage($pdo, $wsB, $dealId, (int)$stagesB[1]['id'], $bob);
check('cross-workspace deal move blocked', !$ok2);
[$ok3] = move_deal_stage($pdo, $wsA, $dealId, (int)$stagesB[1]['id'], $alice);
check('foreign stage id blocked', !$ok3);
check('deal unchanged after blocked moves', (int)one('SELECT stage_id FROM deals WHERE id=?', [$dealId])['stage_id'] === (int)$stagesA[2]['id']);

// Close won, archive, blocked move, restore
$wonStage = $stagesA[4];
[$ok4] = move_deal_stage($pdo, $wsA, $dealId, (int)$wonStage['id'], $alice);
check('move to Won closes deal', $ok4 && one('SELECT status FROM deals WHERE id=?', [$dealId])['status'] === 'won');
q('UPDATE deals SET archived_at=? WHERE id=?', [now(), $dealId]);
[$ok5, $msg5] = move_deal_stage($pdo, $wsA, $dealId, (int)$stagesA[0]['id'], $alice);
check('archived deal cannot move stage', !$ok5 && str_contains($msg5, 'Archived'));
q('UPDATE deals SET archived_at=NULL WHERE id=?', [$dealId]);
[$ok6] = move_deal_stage($pdo, $wsA, $dealId, (int)$stagesA[1]['id'], $alice);
check('restored deal can move again', $ok6);
check('full history retained (3 moves)', (int)one('SELECT COUNT(*) c FROM deal_stage_history WHERE deal_id=?', [$dealId])['c'] === 3);

// Import parsing + duplicate review
$csv = "name,email,phone,company,source\nNew Person,new@example.com,111,Co,website\nDup Existing,dup@example.com,222,Co,ads\nDup In File,new@example.com,333,Co,ads\n,noname@example.com,,, \nBad Email,not-an-email,,,";
[$rows, $err] = parse_import_csv($csv, ['dup@example.com']);
check('import parses without error', $err === '' && count($rows) === 5);
check('import: new row flagged new', $rows[0]['_status'] === 'new');
check('import: existing email = duplicate', $rows[1]['_status'] === 'duplicate');
check('import: repeated in file = duplicate', $rows[2]['_status'] === 'duplicate');
check('import: missing name invalid', str_starts_with($rows[3]['_status'], 'invalid'));
check('import: bad email invalid', str_starts_with($rows[4]['_status'], 'invalid'));
[, $err2] = parse_import_csv("email,phone\na@b.com,1", []);
check('import: missing name column rejected', $err2 !== '');

// CSV formula injection
check('csv_safe prefixes =', csv_safe('=SUM(A1:A2)') === "'=SUM(A1:A2)");
check('csv_safe prefixes @', csv_safe('@cmd') === "'@cmd");
check('csv_safe leaves normal text', csv_safe('Acme Ltd') === 'Acme Ltd');

// Scoped search: same name in both workspaces, query scoped to A returns only A's
q('INSERT INTO contacts (workspace_id,name,email,created_at,updated_at) VALUES (?,?,?,?,?)', [$wsA, 'Shared Name', 'a@example.com', now(), now()]);
q('INSERT INTO contacts (workspace_id,name,email,created_at,updated_at) VALUES (?,?,?,?,?)', [$wsB, 'Shared Name', 'b@example.com', now(), now()]);
$found = all('SELECT * FROM contacts WHERE workspace_id=? AND name LIKE ?', [$wsA, '%Shared%']);
check('scoped search returns only own workspace rows', count($found) === 1 && $found[0]['email'] === 'a@example.com');

// Overdue reminder query + notification dedupe
q('INSERT INTO tasks (workspace_id,title,assignee_id,due_at,status,created_by,created_at) VALUES (?,?,?,?,?,?,?)',
    [$wsA, 'Overdue follow-up', $alice, gmdate('Y-m-d H:i:s', time() - 3600), 'open', $alice, now()]);
$over = all("SELECT * FROM tasks WHERE workspace_id=? AND status='open' AND due_at < ?", [$wsA, now()]);
check('overdue task detected', count($over) === 1);
notify($wsA, $alice, 'Overdue', '', 'overdue-1-2026-01-01');
notify($wsA, $alice, 'Overdue again', '', 'overdue-1-2026-01-01');
check('notification dedupe prevents duplicates',
    (int)one("SELECT COUNT(*) c FROM notifications WHERE dedupe_key='overdue-1-2026-01-01'")['c'] === 1);

// Plan seat limits (sample)
check('free plan seat limit = 3', plan_seat_limit('free') === 3);
check('unknown plan falls back to 3', plan_seat_limit('whatever') === 3);

// Escaping + money
check('e() escapes HTML', e('<script>x</script>') === '&lt;script&gt;x&lt;/script&gt;');
check('money formats INR', money(1234.5, 'INR') === '₹1,234.50');

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
