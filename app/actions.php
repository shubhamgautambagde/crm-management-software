<?php
declare(strict_types=1);

function post_str(string $k, int $max = 500): string { return mb_substr(trim((string)($_POST[$k] ?? '')), 0, $max); }
function post_id(string $k): ?int { $v = (int)($_POST[$k] ?? 0); return $v > 0 ? $v : null; }
function back(string $fallback = '?r=dashboard'): never {
    $ref = $_SERVER['HTTP_REFERER'] ?? '';
    // Only same-path referers, to avoid open redirect.
    if ($ref && parse_url($ref, PHP_URL_HOST) === ($_SERVER['HTTP_HOST'] ?? '')) redirect($ref);
    redirect($fallback);
}
function seed_sample_data(int $wid, int $uid): void {
    // Fictional sample data, clearly labeled. Only on explicit user action.
    $stage = one('SELECT id FROM pipeline_stages WHERE workspace_id=? ORDER BY sort_order LIMIT 1', [$wid]);
    $stage2 = one('SELECT id FROM pipeline_stages WHERE workspace_id=? ORDER BY sort_order LIMIT 1 OFFSET 2', [$wid]);
    q('INSERT INTO companies (workspace_id,name,industry,city,owner_id,created_at,updated_at) VALUES (?,?,?,?,?,?,?)',
        [$wid, 'Sample Traders Pvt Ltd (sample)', 'Retail', 'Nagpur', $uid, now(), now()]);
    $compId = (int)pdo()->lastInsertId();
    q('INSERT INTO contacts (workspace_id,company_id,name,email,phone,job_title,owner_id,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?)',
        [$wid, $compId, 'Sample Contact (fictional)', 'sample.contact@example.com', '', 'Manager', $uid, now(), now()]);
    $contactId = (int)pdo()->lastInsertId();
    q("INSERT INTO leads (workspace_id,name,email,company_name,source,status,score,owner_id,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?)",
        [$wid, 'Sample Lead (fictional)', 'sample.lead@example.com', 'Sample Co', 'website', 'new', 40, $uid, now(), now()]);
    if ($stage) {
        q('INSERT INTO deals (workspace_id,title,contact_id,company_id,stage_id,value,currency,probability,owner_id,status,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
            [$wid, 'Sample deal — delete me', $contactId, $compId, $stage2['id'] ?? $stage['id'], 50000, 'INR', 50, $uid, 'open', now(), now()]);
        $dealId = (int)pdo()->lastInsertId();
        q('INSERT INTO deal_stage_history (workspace_id,deal_id,from_stage_id,to_stage_id,changed_by,note,created_at) VALUES (?,?,?,?,?,?,?)',
            [$wid, $dealId, null, $stage2['id'] ?? $stage['id'], $uid, 'Sample deal created', now()]);
        q('INSERT INTO tasks (workspace_id,title,entity_type,entity_id,assignee_id,due_at,priority,status,created_by,created_at) VALUES (?,?,?,?,?,?,?,?,?,?)',
            [$wid, 'Sample follow-up call', 'deal', $dealId, $uid, gmdate('Y-m-d H:i:s', time() + 86400), 'normal', 'open', $uid, now()]);
    }
    audit($wid, $uid, 'sample_data.seeded');
}

function handle_action(string $r): bool {
    // ---- Public auth actions ----
    if ($r === 'register' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $name = post_str('name', 120); $email = strtolower(post_str('email', 190));
        $pass = (string)($_POST['password'] ?? ''); $wsName = post_str('workspace', 160);
        $seed = !empty($_POST['seed_sample']);
        if ($name === '' || !valid_email($email) || strlen($pass) < 8 || $wsName === '') {
            flash('Name, valid email, workspace name and a password of 8+ characters are required.', 'error'); redirect('?r=register');
        }
        if (one('SELECT id FROM users WHERE email=?', [$email])) { flash('An account with that email already exists. Log in instead.', 'error'); redirect('?r=register'); }
        pdo()->beginTransaction();
        try {
            q('INSERT INTO users (name,email,password_hash,created_at) VALUES (?,?,?,?)',
                [$name, $email, password_hash($pass, PASSWORD_DEFAULT), now()]);
            $uid = (int)pdo()->lastInsertId();
            $wid = create_workspace(pdo(), $uid, $wsName, post_str('currency', 3) ?: 'INR');
            pdo()->commit();
        } catch (Throwable $ex) { if (pdo()->inTransaction()) pdo()->rollBack(); throw $ex; }
        start_session(); session_regenerate_id(true);
        $_SESSION['user_id'] = $uid; $_SESSION['workspace_id'] = $wid;
        if ($seed) seed_sample_data($wid, $uid);
        flash('Workspace created. Welcome!');
        redirect('?r=dashboard');
    }
    if ($r === 'login' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $email = strtolower(post_str('email', 190)); $pass = (string)($_POST['password'] ?? '');
        $recent = (int)(one('SELECT COUNT(*) c FROM login_attempts WHERE email=? AND success=0 AND attempted_at > ?',
            [$email, gmdate('Y-m-d H:i:s', time() - 900)])['c'] ?? 0);
        if ($recent >= 10) { flash('Too many failed attempts. Try again in 15 minutes.', 'error'); redirect('?r=login'); }
        $u = one('SELECT * FROM users WHERE email=?', [$email]);
        $ok = $u && password_verify($pass, $u['password_hash']);
        q('INSERT INTO login_attempts (email,ip,success,attempted_at) VALUES (?,?,?,?)',
            [$email, $_SERVER['REMOTE_ADDR'] ?? '', $ok ? 1 : 0, now()]);
        if (!$ok) { flash('Invalid email or password.', 'error'); redirect('?r=login'); }
        if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT))
            q('UPDATE users SET password_hash=? WHERE id=?', [password_hash($pass, PASSWORD_DEFAULT), $u['id']]);
        start_session(); session_regenerate_id(true);
        $_SESSION['user_id'] = (int)$u['id']; unset($_SESSION['workspace_id']);
        redirect('?r=dashboard');
    }
    if ($r === 'logout') {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') csrf_check();
        start_session(); $_SESSION = []; session_destroy();
        redirect('?r=home');
    }
    if ($r === 'forgot' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $email = strtolower(post_str('email', 190));
        $u = valid_email($email) ? one('SELECT * FROM users WHERE email=?', [$email]) : null;
        if ($u) {
            $token = bin2hex(random_bytes(32));
            q('INSERT INTO password_resets (user_id,token_hash,expires_at,created_at) VALUES (?,?,?,?)',
                [$u['id'], hash('sha256', $token), gmdate('Y-m-d H:i:s', time() + 3600), now()]);
            if (!empty(app_config()['demo_mode'])) {
                // Email is NOT connected; in demo only, show the link so the flow can be tested.
                flash('DEMO ONLY (email not connected): reset link ?r=reset&token=' . $token, 'error');
            }
        }
        flash('If that email exists, a reset link has been created. Note: email sending is not connected in this build — see README to configure SMTP/provider.');
        redirect('?r=forgot');
    }
    if ($r === 'reset' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $token = post_str('token', 100); $pass = (string)($_POST['password'] ?? '');
        $row = one('SELECT * FROM password_resets WHERE token_hash=? AND used_at IS NULL AND expires_at > ?',
            [hash('sha256', $token), now()]);
        if (!$row || strlen($pass) < 8) { flash('Invalid/expired token, or password under 8 characters.', 'error'); redirect('?r=forgot'); }
        q('UPDATE users SET password_hash=? WHERE id=?', [password_hash($pass, PASSWORD_DEFAULT), $row['user_id']]);
        q('UPDATE password_resets SET used_at=? WHERE id=?', [now(), $row['id']]);
        flash('Password reset. Log in with the new password.');
        redirect('?r=login');
    }

    // ---- Export (GET, auth + workspace scoped, formula-injection safe) ----
    if ($r === 'export') {
        [$u, $ws] = require_login();
        $type = $_GET['type'] ?? 'contacts';
        $map = [
            'contacts' => ['SELECT c.name,c.email,c.phone,c.job_title,co.name company,c.tags,c.created_at FROM contacts c LEFT JOIN companies co ON co.id=c.company_id WHERE c.workspace_id=? AND c.archived_at IS NULL ORDER BY c.name', 'contacts.csv'],
            'leads' => ['SELECT name,email,phone,company_name,source,status,score,created_at FROM leads WHERE workspace_id=? AND archived_at IS NULL ORDER BY created_at DESC', 'leads.csv'],
            'deals' => ['SELECT d.title,d.value,d.currency,d.status,d.probability,d.expected_close,s.name stage,d.created_at FROM deals d JOIN pipeline_stages s ON s.id=d.stage_id WHERE d.workspace_id=? AND d.archived_at IS NULL ORDER BY d.created_at DESC', 'deals.csv'],
            'companies' => ['SELECT name,industry,website,phone,city,created_at FROM companies WHERE workspace_id=? AND archived_at IS NULL ORDER BY name', 'companies.csv'],
        ];
        if (!isset($map[$type])) { http_response_code(404); exit('Unknown export.'); }
        [$sql, $file] = $map[$type];
        $rows = all($sql, [$ws['id']]);
        audit((int)$ws['id'], (int)$u['id'], 'export.' . $type);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $file . '"');
        $out = fopen('php://output', 'w');
        if ($rows) {
            fputcsv($out, array_keys($rows[0]));
            foreach ($rows as $row) fputcsv($out, array_map('csv_safe', array_values($row)));
        } else fputcsv($out, ['(no rows)']);
        fclose($out); exit;
    }

    // ---- JSON API: kanban drag move ----
    if ($r === 'api/move-deal' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        [$u, $ws] = require_login(); require_write($ws);
        [$ok, $msg] = move_deal_stage(pdo(), (int)$ws['id'], (int)($_POST['deal_id'] ?? 0), (int)($_POST['stage_id'] ?? 0), (int)$u['id']);
        header('Content-Type: application/json');
        http_response_code($ok ? 200 : 422);
        echo json_encode(['ok' => $ok, 'message' => $msg]); exit;
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') return false;
    csrf_check();
    [$u, $ws] = require_login();
    $wid = (int)$ws['id']; $uid = (int)$u['id'];

    // Profile / workspace switching allowed for any role.
    if ($r === 'switch-workspace') {
        $target = post_id('workspace_id');
        if ($target && one('SELECT 1 x FROM workspace_members WHERE workspace_id=? AND user_id=?', [$target, $uid]))
            $_SESSION['workspace_id'] = $target;
        redirect('?r=dashboard');
    }
    if ($r === 'profile-save') {
        $name = post_str('name', 120);
        if ($name !== '') q('UPDATE users SET name=? WHERE id=?', [$name, $uid]);
        $new = (string)($_POST['new_password'] ?? '');
        if ($new !== '') {
            $cur = (string)($_POST['current_password'] ?? '');
            if (!password_verify($cur, $u['password_hash']) || strlen($new) < 8) {
                flash('Current password wrong, or new password under 8 characters.', 'error'); back('?r=settings');
            }
            q('UPDATE users SET password_hash=? WHERE id=?', [password_hash($new, PASSWORD_DEFAULT), $uid]);
            session_regenerate_id(true);
        }
        flash('Profile saved.'); back('?r=settings');
    }
    if ($r === 'notifications-read') {
        q('UPDATE notifications SET is_read=1 WHERE user_id=?', [$uid]);
        back('?r=notifications');
    }

    require_write($ws); // viewer role stops here

    switch ($r) {
    case 'company-save': {
        $id = post_id('id'); $name = post_str('name', 160);
        if ($name === '') { flash('Company name is required.', 'error'); back('?r=companies'); }
        $vals = [$name, post_str('industry', 100), post_str('website', 255), post_str('phone', 40),
                 post_str('city', 100), post_id('owner_id'), post_str('notes', 2000)];
        if ($id) {
            q('UPDATE companies SET name=?,industry=?,website=?,phone=?,city=?,owner_id=?,notes=?,updated_at=? WHERE id=? AND workspace_id=?',
                [...$vals, now(), $id, $wid]);
            audit($wid, $uid, 'company.updated', 'company', $id, $name);
        } else {
            q('INSERT INTO companies (workspace_id,name,industry,website,phone,city,owner_id,notes,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?)',
                [$wid, ...$vals, now(), now()]);
            $id = (int)pdo()->lastInsertId(); audit($wid, $uid, 'company.created', 'company', $id, $name);
        }
        flash('Company saved.'); redirect('?r=company&id=' . $id);
    }
    case 'contact-save': {
        $id = post_id('id'); $name = post_str('name', 160); $email = strtolower(post_str('email', 190));
        if ($name === '' || ($email !== '' && !valid_email($email))) { flash('Name required; email must be valid if given.', 'error'); back('?r=contacts'); }
        $companyId = post_id('company_id');
        if ($companyId && !one('SELECT id FROM companies WHERE id=? AND workspace_id=?', [$companyId, $wid])) $companyId = null;
        $vals = [$companyId, $name, $email ?: null, post_str('phone', 40), post_str('job_title', 100),
                 post_id('owner_id'), post_str('tags', 255), post_str('notes', 2000)];
        if ($id) {
            q('UPDATE contacts SET company_id=?,name=?,email=?,phone=?,job_title=?,owner_id=?,tags=?,notes=?,updated_at=? WHERE id=? AND workspace_id=?',
                [...$vals, now(), $id, $wid]);
            audit($wid, $uid, 'contact.updated', 'contact', $id, $name);
        } else {
            q('INSERT INTO contacts (workspace_id,company_id,name,email,phone,job_title,owner_id,tags,notes,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
                [$wid, ...$vals, now(), now()]);
            $id = (int)pdo()->lastInsertId(); audit($wid, $uid, 'contact.created', 'contact', $id, $name);
        }
        flash('Contact saved.'); redirect('?r=contact&id=' . $id);
    }
    case 'lead-save': {
        $id = post_id('id'); $name = post_str('name', 160); $email = strtolower(post_str('email', 190));
        $status = in_array($_POST['status'] ?? '', ['new','contacted','qualified','unqualified','converted'], true) ? $_POST['status'] : 'new';
        if ($name === '' || ($email !== '' && !valid_email($email))) { flash('Name required; email must be valid if given.', 'error'); back('?r=leads'); }
        $vals = [$name, $email ?: null, post_str('phone', 40), post_str('company_name', 160), post_str('source', 60),
                 $status, max(0, min(100, (int)($_POST['score'] ?? 0))), post_id('owner_id'), post_str('notes', 2000)];
        if ($id) {
            q('UPDATE leads SET name=?,email=?,phone=?,company_name=?,source=?,status=?,score=?,owner_id=?,notes=?,updated_at=? WHERE id=? AND workspace_id=?',
                [...$vals, now(), $id, $wid]);
            audit($wid, $uid, 'lead.updated', 'lead', $id, $name);
        } else {
            q('INSERT INTO leads (workspace_id,name,email,phone,company_name,source,status,score,owner_id,notes,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
                [$wid, ...$vals, now(), now()]);
            $id = (int)pdo()->lastInsertId(); audit($wid, $uid, 'lead.created', 'lead', $id, $name);
        }
        flash('Lead saved.'); redirect('?r=lead&id=' . $id);
    }
    case 'lead-convert': {
        $id = post_id('id');
        $lead = $id ? one('SELECT * FROM leads WHERE id=? AND workspace_id=?', [$id, $wid]) : null;
        if (!$lead) { flash('Lead not found.', 'error'); redirect('?r=leads'); }
        if ($lead['converted_contact_id']) { flash('Lead already converted.', 'error'); redirect('?r=lead&id=' . $id); }
        pdo()->beginTransaction();
        try {
            $companyId = null;
            if (!empty($lead['company_name'])) {
                q('INSERT INTO companies (workspace_id,name,owner_id,created_at,updated_at) VALUES (?,?,?,?,?)',
                    [$wid, $lead['company_name'], $lead['owner_id'], now(), now()]);
                $companyId = (int)pdo()->lastInsertId();
            }
            q('INSERT INTO contacts (workspace_id,company_id,name,email,phone,owner_id,notes,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?)',
                [$wid, $companyId, $lead['name'], $lead['email'], $lead['phone'], $lead['owner_id'], $lead['notes'], now(), now()]);
            $contactId = (int)pdo()->lastInsertId();
            $stage = one('SELECT * FROM pipeline_stages WHERE workspace_id=? ORDER BY sort_order LIMIT 1', [$wid]);
            $dealId = null;
            if ($stage && !empty($_POST['create_deal'])) {
                q('INSERT INTO deals (workspace_id,title,contact_id,company_id,stage_id,value,currency,probability,owner_id,status,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
                    [$wid, $lead['name'] . ' — new deal', $contactId, $companyId, $stage['id'],
                     max(0, (float)($_POST['deal_value'] ?? 0)), $ws['currency'], (int)$stage['probability'],
                     $lead['owner_id'] ?: $uid, 'open', now(), now()]);
                $dealId = (int)pdo()->lastInsertId();
                q('INSERT INTO deal_stage_history (workspace_id,deal_id,from_stage_id,to_stage_id,changed_by,note,created_at) VALUES (?,?,?,?,?,?,?)',
                    [$wid, $dealId, null, $stage['id'], $uid, 'Created from converted lead', now()]);
            }
            q("UPDATE leads SET status='converted', converted_contact_id=?, updated_at=? WHERE id=? AND workspace_id=?",
                [$contactId, now(), $id, $wid]);
            pdo()->commit();
        } catch (Throwable $ex) { if (pdo()->inTransaction()) pdo()->rollBack(); throw $ex; }
        audit($wid, $uid, 'lead.converted', 'lead', $id, 'Contact #' . $contactId);
        flash('Lead converted to contact' . ($dealId ? ' and deal created' : '') . '. History retained on the lead.');
        redirect($dealId ? '?r=deal&id=' . $dealId : '?r=contact&id=' . $contactId);
    }
    case 'deal-save': {
        $id = post_id('id'); $title = post_str('title', 200);
        $stageId = post_id('stage_id');
        $stage = $stageId ? one('SELECT * FROM pipeline_stages WHERE id=? AND workspace_id=?', [$stageId, $wid]) : null;
        if ($title === '' || !$stage) { flash('Deal title and a valid pipeline stage are required.', 'error'); back('?r=deals'); }
        $contactId = post_id('contact_id'); $companyId = post_id('company_id');
        if ($contactId && !one('SELECT id FROM contacts WHERE id=? AND workspace_id=?', [$contactId, $wid])) $contactId = null;
        if ($companyId && !one('SELECT id FROM companies WHERE id=? AND workspace_id=?', [$companyId, $wid])) $companyId = null;
        $value = max(0, (float)($_POST['value'] ?? 0));
        $close = post_str('expected_close', 10) ?: null;
        if ($close && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $close)) $close = null;
        if ($id) {
            $deal = one('SELECT * FROM deals WHERE id=? AND workspace_id=?', [$id, $wid]);
            if (!$deal) { flash('Deal not found.', 'error'); redirect('?r=deals'); }
            q('UPDATE deals SET title=?,contact_id=?,company_id=?,value=?,expected_close=?,owner_id=?,updated_at=? WHERE id=? AND workspace_id=?',
                [$title, $contactId, $companyId, $value, $close, post_id('owner_id'), now(), $id, $wid]);
            if ((int)$deal['stage_id'] !== (int)$stageId) {
                [$ok, $msg] = move_deal_stage(pdo(), $wid, $id, (int)$stageId, $uid, 'Changed in deal editor');
                flash($msg, $ok ? 'success' : 'error');
            }
            audit($wid, $uid, 'deal.updated', 'deal', $id, $title);
        } else {
            $status = $stage['is_won'] ? 'won' : ($stage['is_lost'] ? 'lost' : 'open');
            q('INSERT INTO deals (workspace_id,title,contact_id,company_id,stage_id,value,currency,probability,expected_close,owner_id,status,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)',
                [$wid, $title, $contactId, $companyId, $stageId, $value, $ws['currency'], (int)$stage['probability'],
                 $close, post_id('owner_id') ?: $uid, $status, now(), now()]);
            $id = (int)pdo()->lastInsertId();
            q('INSERT INTO deal_stage_history (workspace_id,deal_id,from_stage_id,to_stage_id,changed_by,note,created_at) VALUES (?,?,?,?,?,?,?)',
                [$wid, $id, null, $stageId, $uid, 'Deal created', now()]);
            audit($wid, $uid, 'deal.created', 'deal', $id, $title);
        }
        flash('Deal saved.'); redirect('?r=deal&id=' . $id);
    }
    case 'deal-move': {
        [$ok, $msg] = move_deal_stage(pdo(), $wid, (int)post_id('deal_id'), (int)post_id('stage_id'), $uid, post_str('note', 300));
        flash($msg, $ok ? 'success' : 'error'); back('?r=pipeline');
    }
    case 'archive': case 'restore': {
        $type = $_POST['entity_type'] ?? ''; $id = post_id('id');
        $tables = ['contact' => 'contacts', 'company' => 'companies', 'lead' => 'leads', 'deal' => 'deals'];
        if (!isset($tables[$type]) || !$id) { flash('Invalid record.', 'error'); back(); }
        $row = one("SELECT * FROM {$tables[$type]} WHERE id=? AND workspace_id=?", [$id, $wid]);
        if (!$row) { flash('Record not found in this workspace.', 'error'); back(); }
        if (!is_admin($ws) && (int)($row['owner_id'] ?? 0) !== $uid) {
            http_response_code(403); exit('Only the record owner or an admin can archive/restore it.');
        }
        $val = $r === 'archive' ? now() : null;
        q("UPDATE {$tables[$type]} SET archived_at=?, updated_at=? WHERE id=? AND workspace_id=?", [$val, now(), $id, $wid]);
        audit($wid, $uid, $type . '.' . ($r === 'archive' ? 'archived' : 'restored'), $type, $id);
        flash(ucfirst($type) . ($r === 'archive' ? ' archived (history retained).' : ' restored.'));
        back('?r=' . $type . '&id=' . $id);
    }
    case 'activity-add': {
        $etype = in_array($_POST['entity_type'] ?? '', ['contact','company','lead','deal'], true) ? $_POST['entity_type'] : '';
        $eid = post_id('entity_id'); $type = in_array($_POST['type'] ?? '', ['note','call','meeting','email'], true) ? $_POST['type'] : 'note';
        $title = post_str('title', 200);
        if (!$etype || !$eid || $title === '') { flash('Activity needs a record and title.', 'error'); back(); }
        $due = post_str('due_at', 30);
        $due = $due ? str_replace('T', ' ', $due) . (strlen($due) === 16 ? ':00' : '') : null;
        q('INSERT INTO activities (workspace_id,entity_type,entity_id,type,title,body,due_at,created_by,created_at) VALUES (?,?,?,?,?,?,?,?,?)',
            [$wid, $etype, $eid, $type, $title, post_str('body', 4000), $due, $uid, now()]);
        audit($wid, $uid, 'activity.' . $type, $etype, $eid, $title);
        flash(ucfirst($type) . ' logged.'); back('?r=' . $etype . '&id=' . $eid);
    }
    case 'task-add': {
        $title = post_str('title', 200);
        if ($title === '') { flash('Task title required.', 'error'); back('?r=tasks'); }
        $etype = in_array($_POST['entity_type'] ?? '', ['contact','company','lead','deal'], true) ? $_POST['entity_type'] : null;
        $due = post_str('due_at', 30);
        $due = $due ? str_replace('T', ' ', $due) . (strlen($due) === 16 ? ':00' : '') : null;
        $assignee = post_id('assignee_id') ?: $uid;
        if (!one('SELECT 1 x FROM workspace_members WHERE workspace_id=? AND user_id=?', [$wid, $assignee])) $assignee = $uid;
        q('INSERT INTO tasks (workspace_id,title,entity_type,entity_id,assignee_id,due_at,priority,status,created_by,created_at) VALUES (?,?,?,?,?,?,?,?,?,?)',
            [$wid, $title, $etype, $etype ? post_id('entity_id') : null, $assignee, $due,
             in_array($_POST['priority'] ?? '', ['low','normal','high'], true) ? $_POST['priority'] : 'normal',
             'open', $uid, now()]);
        $tid = (int)pdo()->lastInsertId();
        if ($assignee !== $uid) notify($wid, $assignee, 'New task assigned: ' . $title, $due ? 'Due ' . $due . ' UTC' : '');
        audit($wid, $uid, 'task.created', 'task', $tid, $title);
        flash('Task / reminder created.'); back('?r=tasks');
    }
    case 'task-done': case 'task-reopen': {
        $id = post_id('id');
        $t = $id ? one('SELECT * FROM tasks WHERE id=? AND workspace_id=?', [$id, $wid]) : null;
        if (!$t) { flash('Task not found.', 'error'); back('?r=tasks'); }
        if ($r === 'task-done')
            q("UPDATE tasks SET status='done', completed_at=? WHERE id=? AND workspace_id=?", [now(), $id, $wid]);
        else
            q("UPDATE tasks SET status='open', completed_at=NULL WHERE id=? AND workspace_id=?", [$id, $wid]);
        audit($wid, $uid, 'task.' . ($r === 'task-done' ? 'completed' : 'reopened'), 'task', $id, $t['title']);
        flash('Task updated.'); back('?r=tasks');
    }
    case 'import-preview': {
        $target = in_array($_POST['target'] ?? '', ['leads', 'contacts'], true) ? $_POST['target'] : 'leads';
        if (empty($_FILES['csv']) || $_FILES['csv']['error'] !== UPLOAD_ERR_OK) { flash('Choose a CSV file to upload.', 'error'); redirect('?r=import'); }
        if ($_FILES['csv']['size'] > 2 * 1024 * 1024) { flash('CSV too large (max 2 MB).', 'error'); redirect('?r=import'); }
        $ext = strtolower(pathinfo($_FILES['csv']['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['csv', 'txt'], true)) { flash('Only .csv files are accepted.', 'error'); redirect('?r=import'); }
        $text = (string)file_get_contents($_FILES['csv']['tmp_name']);
        $existing = array_column(all("SELECT email FROM $target WHERE workspace_id=? AND email IS NOT NULL", [$wid]), 'email');
        [$rows, $err] = parse_import_csv($text, $existing);
        if ($err) { flash($err, 'error'); redirect('?r=import'); }
        $_SESSION['import'] = ['target' => $target, 'rows' => $rows];
        redirect('?r=import&preview=1');
    }
    case 'import-confirm': {
        $imp = $_SESSION['import'] ?? null;
        if (!$imp) { flash('No import preview pending. Upload again.', 'error'); redirect('?r=import'); }
        $target = $imp['target']; $added = 0; $skipped = 0;
        pdo()->beginTransaction();
        try {
            foreach ($imp['rows'] as $row) {
                if (($row['_status'] ?? '') !== 'new') { $skipped++; continue; }
                $email = strtolower(trim($row['email'] ?? '')) ?: null;
                // Re-check duplicate at confirm time (race-safe enough with workspace scope).
                if ($email && one("SELECT id FROM $target WHERE workspace_id=? AND LOWER(email)=?", [$wid, $email])) { $skipped++; continue; }
                if ($target === 'leads')
                    q('INSERT INTO leads (workspace_id,name,email,phone,company_name,source,status,owner_id,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?)',
                        [$wid, $row['name'], $email, $row['phone'] ?? '', $row['company'] ?? ($row['company_name'] ?? ''),
                         $row['source'] ?? 'import', 'new', $uid, now(), now()]);
                else
                    q('INSERT INTO contacts (workspace_id,name,email,phone,owner_id,created_at,updated_at) VALUES (?,?,?,?,?,?,?)',
                        [$wid, $row['name'], $email, $row['phone'] ?? '', $uid, now(), now()]);
                $added++;
            }
            pdo()->commit();
        } catch (Throwable $ex) { if (pdo()->inTransaction()) pdo()->rollBack(); throw $ex; }
        unset($_SESSION['import']);
        audit($wid, $uid, 'import.' . $target, '', null, "$added added, $skipped skipped (duplicate/invalid)");
        flash("Import complete: $added added, $skipped skipped (duplicates/invalid reviewed in preview).");
        redirect('?r=' . $target);
    }
    case 'stage-save': {
        require_admin($ws);
        $id = post_id('id'); $name = post_str('name', 80);
        if ($name === '') { flash('Stage name required.', 'error'); back('?r=settings'); }
        $vals = [$name, (int)($_POST['sort_order'] ?? 0), max(0, min(100, (int)($_POST['probability'] ?? 0))),
                 !empty($_POST['is_won']) ? 1 : 0, !empty($_POST['is_lost']) ? 1 : 0];
        if ($id) q('UPDATE pipeline_stages SET name=?,sort_order=?,probability=?,is_won=?,is_lost=? WHERE id=? AND workspace_id=?', [...$vals, $id, $wid]);
        else q('INSERT INTO pipeline_stages (workspace_id,name,sort_order,probability,is_won,is_lost) VALUES (?,?,?,?,?,?)', [$wid, ...$vals]);
        audit($wid, $uid, 'pipeline.stage_saved', 'stage', $id, $name);
        flash('Pipeline stage saved.'); back('?r=settings');
    }
    case 'stage-delete': {
        require_admin($ws);
        $id = post_id('id');
        $used = $id ? (int)(one('SELECT COUNT(*) c FROM deals WHERE stage_id=? AND workspace_id=?', [$id, $wid])['c'] ?? 0) : 0;
        if ($used > 0) { flash("Cannot delete: $used deal(s) use this stage. Move them first.", 'error'); back('?r=settings'); }
        q('DELETE FROM pipeline_stages WHERE id=? AND workspace_id=?', [$id, $wid]);
        audit($wid, $uid, 'pipeline.stage_deleted', 'stage', $id);
        flash('Stage deleted.'); back('?r=settings');
    }
    case 'workspace-save': {
        require_admin($ws);
        $name = post_str('name', 160); $cur = strtoupper(post_str('currency', 3));
        $tz = post_str('timezone', 64);
        if (!in_array($tz, timezone_identifiers_list(), true)) $tz = 'Asia/Kolkata';
        if ($name === '' || !preg_match('/^[A-Z]{3}$/', $cur)) { flash('Workspace name and 3-letter currency required.', 'error'); back('?r=settings'); }
        q('UPDATE workspaces SET name=?,currency=?,timezone=? WHERE id=?', [$name, $cur, $tz, $wid]);
        audit($wid, $uid, 'workspace.updated');
        flash('Workspace settings saved.'); back('?r=settings');
    }
    case 'team-add': {
        require_admin($ws);
        $name = post_str('name', 120); $email = strtolower(post_str('email', 190));
        $role = in_array($_POST['role'] ?? '', ['admin','member','viewer'], true) ? $_POST['role'] : 'member';
        $seats = (int)(one('SELECT COUNT(*) c FROM workspace_members WHERE workspace_id=?', [$wid])['c'] ?? 0);
        if ($seats >= plan_seat_limit($ws['plan'])) {
            flash('Seat limit reached for the "' . $ws['plan'] . '" plan (sample limit ' . plan_seat_limit($ws['plan'])
                . '). Payment gateway is not connected, so upgrades cannot be purchased here yet — see README.', 'error');
            back('?r=team');
        }
        if (!valid_email($email)) { flash('Valid email required.', 'error'); back('?r=team'); }
        $existing = one('SELECT * FROM users WHERE email=?', [$email]);
        if ($existing) {
            if (one('SELECT 1 x FROM workspace_members WHERE workspace_id=? AND user_id=?', [$wid, $existing['id']])) {
                flash('That user is already a member.', 'error'); back('?r=team');
            }
            q('INSERT INTO workspace_members (workspace_id,user_id,role,created_at) VALUES (?,?,?,?)', [$wid, $existing['id'], $role, now()]);
            flash('Existing user added to workspace. (Email invitation sending is not connected — tell them directly.)');
        } else {
            $pass = (string)($_POST['password'] ?? '');
            if ($name === '' || strlen($pass) < 8) { flash('New member needs a name and a temporary password (8+ chars) set by you, since email invites are not connected.', 'error'); back('?r=team'); }
            q('INSERT INTO users (name,email,password_hash,created_at) VALUES (?,?,?,?)',
                [$name, $email, password_hash($pass, PASSWORD_DEFAULT), now()]);
            $newId = (int)pdo()->lastInsertId();
            q('INSERT INTO workspace_members (workspace_id,user_id,role,created_at) VALUES (?,?,?,?)', [$wid, $newId, $role, now()]);
            flash('Member account created. Share the temporary password with them securely; they can change it in Settings.');
        }
        audit($wid, $uid, 'team.member_added', 'user', null, $email . ' as ' . $role);
        back('?r=team');
    }
    case 'team-role': {
        require_admin($ws);
        $target = post_id('user_id');
        $role = in_array($_POST['role'] ?? '', ['admin','member','viewer'], true) ? $_POST['role'] : 'member';
        $m = $target ? one('SELECT * FROM workspace_members WHERE workspace_id=? AND user_id=?', [$wid, $target]) : null;
        if (!$m || $m['role'] === 'owner') { flash('Cannot change the owner role here.', 'error'); back('?r=team'); }
        q('UPDATE workspace_members SET role=? WHERE workspace_id=? AND user_id=?', [$role, $wid, $target]);
        audit($wid, $uid, 'team.role_changed', 'user', $target, $role);
        flash('Role updated.'); back('?r=team');
    }
    case 'team-remove': {
        require_admin($ws);
        $target = post_id('user_id');
        $m = $target ? one('SELECT * FROM workspace_members WHERE workspace_id=? AND user_id=?', [$wid, $target]) : null;
        if (!$m || $m['role'] === 'owner' || $target === $uid) { flash('Cannot remove the owner or yourself.', 'error'); back('?r=team'); }
        q('DELETE FROM workspace_members WHERE workspace_id=? AND user_id=?', [$wid, $target]);
        audit($wid, $uid, 'team.member_removed', 'user', $target);
        flash('Member removed from workspace (their account and record history remain).'); back('?r=team');
    }
    case 'seed-sample': {
        require_admin($ws);
        seed_sample_data($wid, $uid);
        flash('Fictional sample data added (labeled "sample"). Delete/archive it anytime.');
        back('?r=dashboard');
    }
    }
    return false;
}
