<?php
declare(strict_types=1);

function page_head(string $title, bool $noindex = false): void {
    $cfg = app_config();
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8">';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<title>' . e($title) . ' · ' . e($cfg['app_name']) . '</title>';
    echo '<meta name="description" content="Track leads, deals and follow-ups from first contact to close.">';
    if ($noindex) echo '<meta name="robots" content="noindex,nofollow">';
    echo '<link rel="stylesheet" href="assets/css/app.css">';
    echo '<meta name="csrf-token" content="' . e(csrf_token()) . '">';
    echo '</head><body>';
}
function page_foot(): void { echo '<script src="assets/js/app.js" defer></script></body></html>'; }
function demo_banner(): void {
    if (!empty(app_config()['demo_mode']))
        echo '<div class="demo-banner">DEMO MODE (SQLite) — sample environment only. Production uses MySQL via the installer. Email / WhatsApp / payments are <strong>not connected</strong>.</div>';
}
function flash_html(): void {
    foreach (flashes() as [$t, $m]) echo '<div class="alert ' . e($t) . '" role="status">' . e($m) . '</div>';
}
function public_layout(string $title, callable $body): void {
    page_head($title);
    $cfg = app_config(); $u = current_user();
    echo '<header class="topbar"><a class="brand" href="?r=home">' . e($cfg['app_name']) . '</a><nav>';
    echo '<a href="?r=home">Home</a><a href="?r=pricing">Pricing</a><a href="?r=faq">FAQ</a><a href="?r=contact">Help</a>';
    if ($u) echo '<a class="btn small" href="?r=dashboard">Open CRM</a>';
    else echo '<a href="?r=login">Log in</a><a class="btn small" href="?r=register">Start free</a>';
    echo '</nav></header>';
    demo_banner();
    echo '<main class="wrap">'; flash_html(); $body(); echo '</main>';
    echo '<footer class="footer"><a href="?r=privacy">Privacy</a> · <a href="?r=terms">Terms</a> · '
       . e($cfg['app_name']) . ' — configure branding, currency and pricing in workspace settings.</footer>';
    page_foot();
}
function app_layout(string $title, array $u, array $ws, callable $body): void {
    page_head($title, true);
    $r = $_GET['r'] ?? 'dashboard';
    $unread = (int)(one('SELECT COUNT(*) c FROM notifications WHERE user_id=? AND is_read=0', [$u['id']])['c'] ?? 0);
    $overdue = (int)(one("SELECT COUNT(*) c FROM tasks WHERE workspace_id=? AND status='open' AND due_at IS NOT NULL AND due_at < ?",
        [$ws['id'], now()])['c'] ?? 0);
    $nav = [
        'dashboard' => 'Dashboard', 'pipeline' => 'Pipeline board', 'deals' => 'Deals',
        'leads' => 'Leads', 'contacts' => 'Contacts', 'companies' => 'Companies',
        'tasks' => 'Tasks & reminders' . ($overdue ? " ($overdue overdue)" : ''),
        'analytics' => 'Analytics', 'import' => 'Import / Export',
        'notifications' => 'Notifications' . ($unread ? " ($unread)" : ''),
        'team' => 'Team', 'settings' => 'Settings',
    ];
    if (is_admin($ws)) $nav['admin'] = 'Admin & audit';
    echo '<div class="shell"><aside class="side">';
    echo '<a class="brand" href="?r=dashboard">' . e(app_config()['app_name']) . '</a>';
    echo '<div class="ws-name">' . e($ws['name']) . '<br><span class="muted">' . e($u['name']) . ' · ' . e($ws['role']) . ' · plan: ' . e($ws['plan']) . '</span></div>';
    echo '<nav aria-label="CRM">';
    foreach ($nav as $k => $label)
        echo '<a class="' . ($r === $k ? 'active' : '') . '" href="?r=' . $k . '">' . e($label) . '</a>';
    echo '</nav>';
    echo '<form method="post" action="?r=logout" class="logout">' . csrf_field() . '<button class="btn ghost">Log out</button></form>';
    echo '</aside><div class="main">';
    demo_banner();
    echo '<main class="wrap wide"><h1>' . e($title) . '</h1>';
    flash_html();
    $body();
    echo '</main></div></div>';
    page_foot();
}
function field(string $label, string $name, $value = '', string $type = 'text', array $attrs = []): void {
    $a = '';
    foreach ($attrs as $k => $v) $a .= ' ' . e($k) . '="' . e($v) . '"';
    echo '<label class="fld"><span>' . e($label) . '</span><input type="' . e($type) . '" name="' . e($name)
       . '" value="' . e($value) . '"' . $a . '></label>';
}
function textarea_field(string $label, string $name, $value = ''): void {
    echo '<label class="fld"><span>' . e($label) . '</span><textarea name="' . e($name) . '" rows="3">' . e($value) . '</textarea></label>';
}
function select_field(string $label, string $name, array $options, $selected = null): void {
    echo '<label class="fld"><span>' . e($label) . '</span><select name="' . e($name) . '">';
    foreach ($options as $val => $lab)
        echo '<option value="' . e($val) . '"' . ((string)$val === (string)$selected ? ' selected' : '') . '>' . e($lab) . '</option>';
    echo '</select></label>';
}
function members_options(int $wid, bool $withNone = true): array {
    $o = $withNone ? ['' => '— Unassigned —'] : [];
    foreach (all('SELECT u.id,u.name FROM workspace_members m JOIN users u ON u.id=m.user_id WHERE m.workspace_id=? ORDER BY u.name', [$wid]) as $m)
        $o[$m['id']] = $m['name'];
    return $o;
}
function pagination_html(int $page, int $pages, array $keep): void {
    if ($pages < 2) return;
    echo '<nav class="pager" aria-label="Pages">';
    for ($i = 1; $i <= $pages; $i++) {
        $keep['page'] = $i;
        echo '<a class="' . ($i === $page ? 'active' : '') . '" href="?' . e(http_build_query($keep)) . '">' . $i . '</a>';
    }
    echo '</nav>';
}
/** Returns [rows, page, pages] for a COUNT + SELECT pair. $sql must contain ORDER BY; LIMIT appended. */
function paginate(string $countSql, string $sql, array $params, int $per = 20): array {
    $total = (int)(one($countSql, $params)['c'] ?? 0);
    $pages = max(1, (int)ceil($total / $per));
    $page = min($pages, max(1, (int)($_GET['page'] ?? 1)));
    $rows = all($sql . ' LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per), $params);
    return [$rows, $page, $pages, $total];
}
function search_form(array $keep, string $placeholder, array $extraSelects = []): void {
    echo '<form method="get" class="filters" role="search">';
    foreach ($keep as $k => $v) echo '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">';
    echo '<input type="search" name="q" value="' . e($_GET['q'] ?? '') . '" placeholder="' . e($placeholder) . '" aria-label="Search">';
    foreach ($extraSelects as $name => $opts) {
        echo '<select name="' . e($name) . '" aria-label="' . e($name) . '">';
        foreach ($opts as $val => $lab)
            echo '<option value="' . e($val) . '"' . ((string)($_GET[$name] ?? '') === (string)$val ? ' selected' : '') . '>' . e($lab) . '</option>';
        echo '</select>';
    }
    echo '<button class="btn small">Filter</button></form>';
}
function entity_link(string $type, int $id, string $label): string {
    $map = ['contact' => 'contact', 'company' => 'company', 'lead' => 'lead', 'deal' => 'deal'];
    return isset($map[$type]) ? '<a href="?r=' . $map[$type] . '&id=' . $id . '">' . e($label) . '</a>' : e($label);
}
function activities_html(int $wid, string $etype, int $eid, array $ws): void {
    $acts = all('SELECT a.*, u.name author FROM activities a LEFT JOIN users u ON u.id=a.created_by
                 WHERE a.workspace_id=? AND a.entity_type=? AND a.entity_id=? ORDER BY a.created_at DESC LIMIT 50',
        [$wid, $etype, $eid]);
    echo '<section class="card"><h2>Notes, calls & meetings</h2>';
    if (!$acts) echo '<p class="muted">No activity yet. Add the first note or schedule a meeting below.</p>';
    foreach ($acts as $a) {
        echo '<div class="activity"><strong>' . e(ucfirst($a['type'])) . ': ' . e($a['title']) . '</strong> '
           . '<span class="muted">' . e($a['author'] ?? '') . ' · ' . e($a['created_at']) . ' UTC'
           . ($a['due_at'] ? ' · scheduled ' . e($a['due_at']) . ' UTC' : '') . '</span>';
        if ($a['body']) echo '<p>' . nl2br(e($a['body'])) . '</p>';
        echo '</div>';
    }
    if (can_write($ws)) {
        echo '<form method="post" action="?r=activity-add" class="grid2">' . csrf_field()
           . '<input type="hidden" name="entity_type" value="' . e($etype) . '"><input type="hidden" name="entity_id" value="' . $eid . '">';
        select_field('Type', 'type', ['note' => 'Note', 'call' => 'Call', 'meeting' => 'Meeting', 'email' => 'Email (logged manually — sending not connected)']);
        field('Title', 'title', '', 'text', ['required' => 'required', 'maxlength' => '200']);
        field('Scheduled at (for meetings, UTC)', 'due_at', '', 'datetime-local');
        textarea_field('Details', 'body');
        echo '<button class="btn">Add activity</button></form>';
    }
    echo '</section>';
}
function tasks_html(int $wid, string $etype, int $eid, array $ws): void {
    $tasks = all('SELECT t.*, u.name assignee FROM tasks t LEFT JOIN users u ON u.id=t.assignee_id
                  WHERE t.workspace_id=? AND t.entity_type=? AND t.entity_id=? ORDER BY t.status, t.due_at LIMIT 50',
        [$wid, $etype, $eid]);
    echo '<section class="card"><h2>Tasks & reminders</h2>';
    if (!$tasks) echo '<p class="muted">No tasks for this record.</p>';
    foreach ($tasks as $t) {
        $over = $t['status'] === 'open' && $t['due_at'] && $t['due_at'] < now();
        echo '<div class="activity">' . ($t['status'] === 'done' ? '✅ ' : ($over ? '🔴 ' : '⏰ '))
           . '<strong>' . e($t['title']) . '</strong> <span class="muted">' . e($t['assignee'] ?? 'Unassigned')
           . ($t['due_at'] ? ' · due ' . e($t['due_at']) . ' UTC' : '') . ($over ? ' · OVERDUE' : '') . '</span>';
        if (can_write($ws) && $t['status'] === 'open')
            echo ' <form method="post" action="?r=task-done" class="inline">' . csrf_field()
               . '<input type="hidden" name="id" value="' . (int)$t['id'] . '"><button class="btn small ghost">Mark done</button></form>';
        echo '</div>';
    }
    if (can_write($ws)) {
        echo '<form method="post" action="?r=task-add" class="grid2">' . csrf_field()
           . '<input type="hidden" name="entity_type" value="' . e($etype) . '"><input type="hidden" name="entity_id" value="' . $eid . '">';
        field('Task title', 'title', '', 'text', ['required' => 'required', 'maxlength' => '200']);
        select_field('Assignee', 'assignee_id', members_options($wid));
        field('Due at (UTC)', 'due_at', '', 'datetime-local');
        select_field('Priority', 'priority', ['low' => 'Low', 'normal' => 'Normal', 'high' => 'High'], 'normal');
        echo '<button class="btn">Add task / reminder</button></form>';
    }
    echo '</section>';
}
