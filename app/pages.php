<?php
declare(strict_types=1);

function page_home(): void {
    public_layout('CRM for sales teams', function () { ?>
    <section class="hero">
      <h1>Track leads, deals and follow-ups — first contact to close.</h1>
      <p>Contacts, companies, a configurable pipeline, tasks & reminders, CSV import with duplicate review, and pipeline analytics. Built for sales teams and agencies.</p>
      <p><a class="btn" href="?r=register">Create your workspace</a> <a class="btn ghost" href="?r=pricing">See sample pricing</a></p>
      <p class="muted">Note: email / WhatsApp sending and payment checkout are <strong>not connected</strong> in this build — the CRM core (records, pipeline, history, reminders in-app) works fully. See README.</p>
    </section>
    <section class="cards">
      <?php foreach ([
        ['Pipeline board', 'Drag deals between your own stages; every move is written to stage history and audit log atomically.'],
        ['Leads → deals', 'Import leads from CSV with duplicate review, convert to contact + deal in one click, history retained.'],
        ['Follow-ups that surface', 'Tasks, meetings and overdue reminders on the dashboard, per record and per teammate.'],
        ['Team ownership', 'Owner/admin/member/viewer roles, record ownership, workspace isolation on every query.'],
        ['Analytics', 'Pipeline value by stage, win rate, weighted forecast and per-owner performance from real data.'],
        ['Import / export', 'CSV in with duplicate detection; CSV out with formula-injection protection.'],
      ] as [$t, $d]) echo '<article class="card"><h2>' . e($t) . '</h2><p>' . e($d) . '</p></article>'; ?>
    </section>
    <?php });
}
function page_pricing(): void {
    public_layout('Pricing (sample)', function () { ?>
    <h1>Sample pricing — configure before selling</h1>
    <p class="muted">These are <strong>sample</strong> monthly prices for layout/plan-limit demonstration only. No payment gateway is connected, so nothing can be purchased here yet. Edit plan names, prices and seat limits in code/settings before going live.</p>
    <section class="cards">
      <?php foreach ([
        ['Free (sample)', '₹0/month', '3 seats · contacts, leads, pipeline, tasks'],
        ['Starter (sample)', '₹999/month', '10 seats · everything in Free + analytics'],
        ['Growth (sample)', '₹2,499/month', '50 seats · everything + audit log'],
      ] as [$t, $p, $d]) echo '<article class="card"><h2>' . e($t) . '</h2><p class="price">' . e($p) . '</p><p>' . e($d) . '</p><a class="btn ghost" href="?r=register">Start with Free</a></article>'; ?>
    </section>
    <?php });
}
function page_simple(string $slug): void {
    $pages = [
        'faq' => ['FAQ', '<h1>FAQ</h1><h2>Does it send email/WhatsApp?</h2><p>Not in this build — those providers are not connected and the UI says so wherever relevant. Activities can be logged manually; reminders appear in-app and via the cron script.</p><h2>Can I import existing leads?</h2><p>Yes — CSV import with a duplicate-review preview before anything is saved.</p><h2>Multiple teams?</h2><p>Each workspace is isolated; a user can belong to several workspaces and switch between them.</p>'],
        'contact' => ['Help', '<h1>Help & contact</h1><p>Owner: replace this placeholder with your real support email/phone before launch. No support contact is hard-coded in this build.</p>'],
        'privacy' => ['Privacy policy (placeholder)', '<h1>Privacy policy — placeholder for owner review</h1><p>Have this reviewed and completed by the site owner / legal counsel before launch. The app stores account, workspace and CRM records you enter; it does not sell data. No analytics or third-party trackers are included.</p>'],
        'terms' => ['Terms (placeholder)', '<h1>Terms — placeholder for owner review</h1><p>Have these reviewed and completed by the site owner / legal counsel before launch, including pricing, refunds and acceptable use.</p>'],
    ];
    [$title, $html] = $pages[$slug];
    public_layout($title, function () use ($html) { echo $html; });
}
function page_auth(string $which): void {
    if (current_user() && $which !== 'reset') redirect('?r=dashboard');
    public_layout(ucfirst($which), function () use ($which) {
        echo '<section class="card narrow">';
        if ($which === 'register') { ?>
            <h1>Create your workspace</h1>
            <form method="post" action="?r=register"><?= csrf_field() ?>
              <?php field('Your name', 'name', '', 'text', ['required' => 'required']);
                    field('Email', 'email', '', 'email', ['required' => 'required']);
                    field('Password (8+ characters)', 'password', '', 'password', ['required' => 'required', 'minlength' => '8']);
                    field('Workspace / company name', 'workspace', '', 'text', ['required' => 'required']);
                    select_field('Currency', 'currency', ['INR' => 'INR ₹']); ?>
              <label class="check"><input type="checkbox" name="seed_sample" value="1"> Add fictional sample data (labeled, deletable)</label>
              <button class="btn block">Create workspace</button>
            </form>
            <p class="muted">Already have an account? <a href="?r=login">Log in</a></p>
        <?php } elseif ($which === 'login') { ?>
            <h1>Log in</h1>
            <form method="post" action="?r=login"><?= csrf_field() ?>
              <?php field('Email', 'email', '', 'email', ['required' => 'required']);
                    field('Password', 'password', '', 'password', ['required' => 'required']); ?>
              <button class="btn block">Log in</button>
            </form>
            <p class="muted"><a href="?r=forgot">Forgot password?</a> · <a href="?r=register">Create workspace</a></p>
        <?php } elseif ($which === 'forgot') { ?>
            <h1>Forgot password</h1>
            <p class="muted">Email sending is <strong>not connected</strong> in this build. A reset token is created; in demo mode the link is shown on screen for testing. Configure an email provider before production use (see README).</p>
            <form method="post" action="?r=forgot"><?= csrf_field() ?>
              <?php field('Email', 'email', '', 'email', ['required' => 'required']); ?>
              <button class="btn block">Create reset link</button>
            </form>
        <?php } else { ?>
            <h1>Reset password</h1>
            <form method="post" action="?r=reset"><?= csrf_field() ?>
              <input type="hidden" name="token" value="<?= e($_GET['token'] ?? '') ?>">
              <?php field('New password (8+ characters)', 'password', '', 'password', ['required' => 'required', 'minlength' => '8']); ?>
              <button class="btn block">Set new password</button>
            </form>
        <?php }
        echo '</section>';
    });
}

/* ---------------- App pages ---------------- */

function page_dashboard(array $u, array $ws): void {
    $wid = (int)$ws['id'];
    app_layout('Dashboard', $u, $ws, function () use ($u, $ws, $wid) {
        $open = one("SELECT COUNT(*) c, COALESCE(SUM(value),0) v, COALESCE(SUM(value*probability/100),0) w FROM deals WHERE workspace_id=? AND status='open' AND archived_at IS NULL", [$wid]);
        $won = one("SELECT COUNT(*) c, COALESCE(SUM(value),0) v FROM deals WHERE workspace_id=? AND status='won' AND archived_at IS NULL", [$wid]);
        $leads = one("SELECT COUNT(*) c FROM leads WHERE workspace_id=? AND status IN ('new','contacted','qualified') AND archived_at IS NULL", [$wid]);
        $overdue = all("SELECT t.*, u.name assignee FROM tasks t LEFT JOIN users u ON u.id=t.assignee_id
                        WHERE t.workspace_id=? AND t.status='open' AND t.due_at IS NOT NULL AND t.due_at < ? ORDER BY t.due_at LIMIT 10", [$wid, now()]);
        $today = all("SELECT t.*, u.name assignee FROM tasks t LEFT JOIN users u ON u.id=t.assignee_id
                      WHERE t.workspace_id=? AND t.status='open' AND t.due_at >= ? AND t.due_at < ? ORDER BY t.due_at LIMIT 10",
                      [$wid, gmdate('Y-m-d 00:00:00'), gmdate('Y-m-d 00:00:00', time() + 86400)]);
        $recent = all('SELECT a.*, u.name actor FROM audit_logs a LEFT JOIN users u ON u.id=a.user_id WHERE a.workspace_id=? ORDER BY a.id DESC LIMIT 10', [$wid]);
        $stages = all('SELECT s.name, COUNT(d.id) c, COALESCE(SUM(d.value),0) v FROM pipeline_stages s
                       LEFT JOIN deals d ON d.stage_id=s.id AND d.archived_at IS NULL
                       WHERE s.workspace_id=? GROUP BY s.id, s.name, s.sort_order ORDER BY s.sort_order', [$wid]);
        $maxV = max(1, ...array_map(fn($s) => (float)$s['v'], $stages ?: [['v' => 1]]));
        ?>
        <section class="stats">
          <div class="stat"><span>Open deals</span><strong><?= (int)$open['c'] ?></strong><small><?= e(money($open['v'], $ws['currency'])) ?> pipeline</small></div>
          <div class="stat"><span>Weighted forecast</span><strong><?= e(money($open['w'], $ws['currency'])) ?></strong><small>value × probability</small></div>
          <div class="stat"><span>Won deals</span><strong><?= (int)$won['c'] ?></strong><small><?= e(money($won['v'], $ws['currency'])) ?> closed</small></div>
          <div class="stat"><span>Active leads</span><strong><?= (int)$leads['c'] ?></strong><small><a href="?r=leads">Work leads →</a></small></div>
          <div class="stat"><span>Overdue tasks</span><strong><?= count($overdue) ?></strong><small><a href="?r=tasks">Open tasks →</a></small></div>
        </section>
        <div class="grid2">
          <section class="card"><h2>Pipeline by stage</h2>
            <?php foreach ($stages as $s): ?>
              <div class="bar-row"><span><?= e($s['name']) ?> (<?= (int)$s['c'] ?>)</span>
              <div class="bar"><i style="width:<?= round(100 * (float)$s['v'] / $maxV) ?>%"></i></div>
              <span><?= e(money($s['v'], $ws['currency'])) ?></span></div>
            <?php endforeach; ?>
            <p><a class="btn small" href="?r=pipeline">Open pipeline board</a></p>
          </section>
          <section class="card"><h2>Due today & overdue</h2>
            <?php if (!$today && !$overdue) echo '<p class="muted">Nothing due. Nice.</p>'; ?>
            <?php foreach ($overdue as $t) echo '<p>🔴 <strong>' . e($t['title']) . '</strong> <span class="muted">overdue · ' . e($t['assignee'] ?? '') . ' · ' . e($t['due_at']) . ' UTC</span></p>'; ?>
            <?php foreach ($today as $t) echo '<p>⏰ <strong>' . e($t['title']) . '</strong> <span class="muted">' . e($t['assignee'] ?? '') . ' · ' . e($t['due_at']) . ' UTC</span></p>'; ?>
          </section>
        </div>
        <section class="card"><h2>Recent activity (audit)</h2>
          <?php if (!$recent) echo '<p class="muted">No activity yet — add a lead or import a CSV to get started.</p>'; ?>
          <?php foreach ($recent as $a) echo '<p><strong>' . e($a['action']) . '</strong> ' . e($a['details'] ?? '') . ' <span class="muted">' . e($a['actor'] ?? '') . ' · ' . e($a['created_at']) . ' UTC</span></p>'; ?>
        </section>
        <?php if (is_admin($ws)): ?>
        <form method="post" action="?r=seed-sample"><?= csrf_field() ?><button class="btn ghost">Add fictional sample data</button></form>
        <?php endif;
    });
}

function page_pipeline(array $u, array $ws): void {
    $wid = (int)$ws['id'];
    app_layout('Pipeline board', $u, $ws, function () use ($ws, $wid) {
        $stages = all('SELECT * FROM pipeline_stages WHERE workspace_id=? ORDER BY sort_order', [$wid]);
        $deals = all('SELECT d.*, c.name contact_name, u.name owner_name FROM deals d
                      LEFT JOIN contacts c ON c.id=d.contact_id LEFT JOIN users u ON u.id=d.owner_id
                      WHERE d.workspace_id=? AND d.archived_at IS NULL ORDER BY d.updated_at DESC', [$wid]);
        $byStage = [];
        foreach ($deals as $d) $byStage[(int)$d['stage_id']][] = $d;
        echo '<p class="muted">Drag a card to another stage (or use its stage dropdown). Every move updates deal + stage history + audit log in one transaction.</p>';
        echo '<div class="board">';
        foreach ($stages as $s) {
            $cards = $byStage[(int)$s['id']] ?? [];
            $sum = array_sum(array_map(fn($d) => (float)$d['value'], $cards));
            echo '<section class="col" data-stage="' . (int)$s['id'] . '"><h2>' . e($s['name']) . ' <span class="muted">(' . count($cards) . ' · ' . e(money($sum, $ws['currency'])) . ')</span></h2>';
            foreach ($cards as $d) {
                echo '<article class="deal-card" draggable="' . (can_write($ws) ? 'true' : 'false') . '" data-deal="' . (int)$d['id'] . '">';
                echo '<a href="?r=deal&id=' . (int)$d['id'] . '"><strong>' . e($d['title']) . '</strong></a>';
                echo '<div>' . e(money($d['value'], $d['currency'])) . ' · ' . (int)$d['probability'] . '%</div>';
                echo '<div class="muted">' . e($d['contact_name'] ?? '') . ' · ' . e($d['owner_name'] ?? 'Unassigned') . '</div>';
                if (can_write($ws)) {
                    echo '<form method="post" action="?r=deal-move" class="inline">' . csrf_field()
                       . '<input type="hidden" name="deal_id" value="' . (int)$d['id'] . '"><select name="stage_id" aria-label="Move to stage">';
                    foreach ($stages as $o) echo '<option value="' . (int)$o['id'] . '"' . ((int)$o['id'] === (int)$s['id'] ? ' selected' : '') . '>' . e($o['name']) . '</option>';
                    echo '</select><button class="btn small ghost">Move</button></form>';
                }
                echo '</article>';
            }
            if (!$cards) echo '<p class="muted">No deals here.</p>';
            echo '</section>';
        }
        echo '</div><p><a class="btn" href="?r=deal-new">+ New deal</a></p>';
    });
}

function list_page(array $u, array $ws, string $kind): void {
    $wid = (int)$ws['id'];
    $cfg = [
        'contacts' => ['Contacts', 'contact', 'Search name, email, phone, tags…',
            "SELECT c.*, co.name company_name, u.name owner_name FROM contacts c LEFT JOIN companies co ON co.id=c.company_id LEFT JOIN users u ON u.id=c.owner_id WHERE c.workspace_id=? AND c.archived_at IS NULL",
            ['c.name','c.email','c.phone','c.tags']],
        'companies' => ['Companies', 'company', 'Search name, industry, city…',
            "SELECT c.*, u.name owner_name FROM companies c LEFT JOIN users u ON u.id=c.owner_id WHERE c.workspace_id=? AND c.archived_at IS NULL",
            ['c.name','c.industry','c.city']],
        'leads' => ['Leads', 'lead', 'Search name, email, company, source…',
            "SELECT l.*, u.name owner_name FROM leads l LEFT JOIN users u ON u.id=l.owner_id WHERE l.workspace_id=? AND l.archived_at IS NULL",
            ['l.name','l.email','l.company_name','l.source']],
        'deals' => ['Deals', 'deal', 'Search deal title…',
            "SELECT d.*, s.name stage_name, c.name contact_name, u.name owner_name FROM deals d JOIN pipeline_stages s ON s.id=d.stage_id LEFT JOIN contacts c ON c.id=d.contact_id LEFT JOIN users u ON u.id=d.owner_id WHERE d.workspace_id=? AND d.archived_at IS NULL",
            ['d.title']],
    ][$kind];
    [$title, $singular, $ph, $baseSql, $searchCols] = $cfg;
    app_layout($title, $u, $ws, function () use ($ws, $wid, $kind, $singular, $ph, $baseSql, $searchCols) {
        $params = [$wid]; $sql = $baseSql;
        $q = trim((string)($_GET['q'] ?? ''));
        if ($q !== '') {
            $sql .= ' AND (' . implode(' OR ', array_map(fn($c) => "$c LIKE ?", $searchCols)) . ')';
            foreach ($searchCols as $_) $params[] = '%' . $q . '%';
        }
        $extra = [];
        if ($kind === 'leads') {
            $st = $_GET['status'] ?? '';
            if (in_array($st, ['new','contacted','qualified','unqualified','converted'], true)) { $sql .= ' AND l.status=?'; $params[] = $st; }
            $extra = ['status' => ['' => 'All statuses', 'new' => 'New', 'contacted' => 'Contacted', 'qualified' => 'Qualified', 'unqualified' => 'Unqualified', 'converted' => 'Converted']];
        }
        if ($kind === 'deals') {
            $st = $_GET['status'] ?? '';
            if (in_array($st, ['open','won','lost'], true)) { $sql .= ' AND d.status=?'; $params[] = $st; }
            $extra = ['status' => ['' => 'All', 'open' => 'Open', 'won' => 'Won', 'lost' => 'Lost']];
            $arch = ($_GET['archived'] ?? '') === '1';
            if ($arch) $sql = str_replace('d.archived_at IS NULL', 'd.archived_at IS NOT NULL', $sql);
        }
        $owner = (int)($_GET['owner'] ?? 0);
        if ($owner) { $alias = ['contacts'=>'c','companies'=>'c','leads'=>'l','deals'=>'d'][$kind]; $sql .= " AND $alias.owner_id=?"; $params[] = $owner; }
        $order = $kind === 'deals' || $kind === 'leads' ? ' ORDER BY ' . ($kind === 'deals' ? 'd' : 'l') . '.updated_at DESC' : ' ORDER BY c.name';
        // count query: strip select list crudely by wrapping
        [$rows, $page, $pages, $total] = paginate("SELECT COUNT(*) c FROM ($sql) t", $sql . $order, $params);
        echo '<div class="toolbar">';
        search_form(['r' => $kind], $ph, $extra + ['owner' => ['' => 'All owners'] + members_options($wid, false)]);
        if (can_write($ws)) echo '<a class="btn" href="?r=' . $singular . '-new">+ New ' . $singular . '</a>';
        echo '<a class="btn ghost" href="?r=export&type=' . $kind . '">Export CSV</a>';
        if ($kind === 'deals') echo '<a class="btn ghost" href="?r=deals&archived=1">Archived deals</a>';
        echo '</div><p class="muted">' . $total . ' record(s) in this workspace.</p>';
        if (!$rows) { echo '<section class="card"><p>No records match. ' . (can_write($ws) ? 'Create one or import a CSV.' : '') . '</p></section>'; return; }
        echo '<div class="table-wrap"><table><thead><tr>';
        $heads = ['contacts' => ['Name','Email','Phone','Company','Owner','Tags'],
                  'companies' => ['Name','Industry','City','Phone','Owner'],
                  'leads' => ['Name','Email','Company','Source','Status','Score','Owner'],
                  'deals' => ['Deal','Value','Stage','Status','Contact','Owner','Expected close']][$kind];
        foreach ($heads as $h) echo '<th>' . e($h) . '</th>';
        echo '</tr></thead><tbody>';
        foreach ($rows as $row) {
            echo '<tr>';
            if ($kind === 'contacts') {
                echo '<td>' . entity_link('contact', (int)$row['id'], $row['name']) . '</td><td>' . e($row['email']) . '</td><td>' . e($row['phone']) . '</td><td>' . e($row['company_name']) . '</td><td>' . e($row['owner_name']) . '</td><td>' . e($row['tags']) . '</td>';
            } elseif ($kind === 'companies') {
                echo '<td>' . entity_link('company', (int)$row['id'], $row['name']) . '</td><td>' . e($row['industry']) . '</td><td>' . e($row['city']) . '</td><td>' . e($row['phone']) . '</td><td>' . e($row['owner_name']) . '</td>';
            } elseif ($kind === 'leads') {
                echo '<td>' . entity_link('lead', (int)$row['id'], $row['name']) . '</td><td>' . e($row['email']) . '</td><td>' . e($row['company_name']) . '</td><td>' . e($row['source']) . '</td><td><span class="badge">' . e($row['status']) . '</span></td><td>' . (int)$row['score'] . '</td><td>' . e($row['owner_name']) . '</td>';
            } else {
                echo '<td>' . entity_link('deal', (int)$row['id'], $row['title']) . '</td><td>' . e(money($row['value'], $row['currency'])) . '</td><td>' . e($row['stage_name']) . '</td><td><span class="badge">' . e($row['status']) . '</span></td><td>' . e($row['contact_name']) . '</td><td>' . e($row['owner_name']) . '</td><td>' . e($row['expected_close']) . '</td>';
            }
            echo '</tr>';
        }
        echo '</tbody></table></div>';
        pagination_html($page, $pages, array_filter(['r' => $kind, 'q' => $q, 'status' => $_GET['status'] ?? '', 'owner' => $owner ?: '']));
    });
}

function record_form(array $u, array $ws, string $kind, ?array $row): void {
    $wid = (int)$ws['id'];
    $title = ($row ? 'Edit ' : 'New ') . $kind;
    app_layout($title, $u, $ws, function () use ($ws, $wid, $kind, $row) {
        echo '<section class="card"><form method="post" action="?r=' . $kind . '-save" class="grid2">' . csrf_field();
        if ($row) echo '<input type="hidden" name="id" value="' . (int)$row['id'] . '">';
        if ($kind === 'company') {
            field('Company name *', 'name', $row['name'] ?? '', 'text', ['required' => 'required']);
            field('Industry', 'industry', $row['industry'] ?? '');
            field('Website', 'website', $row['website'] ?? '', 'url');
            field('Phone', 'phone', $row['phone'] ?? '', 'tel');
            field('City', 'city', $row['city'] ?? '');
            select_field('Owner', 'owner_id', members_options($wid), $row['owner_id'] ?? '');
            textarea_field('Notes', 'notes', $row['notes'] ?? '');
        } elseif ($kind === 'contact') {
            $companies = ['' => '— No company —'];
            foreach (all('SELECT id,name FROM companies WHERE workspace_id=? AND archived_at IS NULL ORDER BY name', [$wid]) as $c) $companies[$c['id']] = $c['name'];
            field('Name *', 'name', $row['name'] ?? '', 'text', ['required' => 'required']);
            field('Email', 'email', $row['email'] ?? '', 'email');
            field('Phone', 'phone', $row['phone'] ?? '', 'tel');
            field('Job title', 'job_title', $row['job_title'] ?? '');
            select_field('Company', 'company_id', $companies, $row['company_id'] ?? '');
            select_field('Owner', 'owner_id', members_options($wid), $row['owner_id'] ?? '');
            field('Tags (comma separated)', 'tags', $row['tags'] ?? '');
            textarea_field('Notes', 'notes', $row['notes'] ?? '');
        } elseif ($kind === 'lead') {
            field('Name *', 'name', $row['name'] ?? '', 'text', ['required' => 'required']);
            field('Email', 'email', $row['email'] ?? '', 'email');
            field('Phone', 'phone', $row['phone'] ?? '', 'tel');
            field('Company name', 'company_name', $row['company_name'] ?? '');
            field('Source (website, referral, ads…)', 'source', $row['source'] ?? '');
            select_field('Status', 'status', ['new'=>'New','contacted'=>'Contacted','qualified'=>'Qualified','unqualified'=>'Unqualified','converted'=>'Converted'], $row['status'] ?? 'new');
            field('Score 0–100', 'score', $row['score'] ?? 0, 'number', ['min' => '0', 'max' => '100']);
            select_field('Owner', 'owner_id', members_options($wid), $row['owner_id'] ?? '');
            textarea_field('Notes', 'notes', $row['notes'] ?? '');
        } elseif ($kind === 'deal') {
            $stages = [];
            foreach (all('SELECT id,name FROM pipeline_stages WHERE workspace_id=? ORDER BY sort_order', [$wid]) as $s) $stages[$s['id']] = $s['name'];
            $contacts = ['' => '— No contact —'];
            foreach (all('SELECT id,name FROM contacts WHERE workspace_id=? AND archived_at IS NULL ORDER BY name', [$wid]) as $c) $contacts[$c['id']] = $c['name'];
            $companies = ['' => '— No company —'];
            foreach (all('SELECT id,name FROM companies WHERE workspace_id=? AND archived_at IS NULL ORDER BY name', [$wid]) as $c) $companies[$c['id']] = $c['name'];
            field('Deal title *', 'title', $row['title'] ?? '', 'text', ['required' => 'required']);
            field('Value (' . $ws['currency'] . ')', 'value', $row['value'] ?? 0, 'number', ['min' => '0', 'step' => '0.01']);
            select_field('Pipeline stage', 'stage_id', $stages, $row['stage_id'] ?? '');
            select_field('Contact', 'contact_id', $contacts, $row['contact_id'] ?? '');
            select_field('Company', 'company_id', $companies, $row['company_id'] ?? '');
            field('Expected close date', 'expected_close', $row['expected_close'] ?? '', 'date');
            select_field('Owner', 'owner_id', members_options($wid), $row['owner_id'] ?? '');
        }
        echo '<button class="btn">Save ' . e($kind) . '</button></form></section>';
    });
}

function record_detail(array $u, array $ws, string $kind, int $id): void {
    $wid = (int)$ws['id'];
    $tables = ['contact' => 'contacts', 'company' => 'companies', 'lead' => 'leads', 'deal' => 'deals'];
    $row = one("SELECT * FROM {$tables[$kind]} WHERE id=? AND workspace_id=?", [$id, $wid]);
    if (!$row) { http_response_code(404); app_layout('Not found', $u, $ws, fn() => print('<p>Record not found in this workspace.</p>')); return; }
    $title = $row['name'] ?? $row['title'];
    app_layout((string)$title, $u, $ws, function () use ($u, $ws, $wid, $kind, $row, $id) {
        $archived = !empty($row['archived_at']);
        echo '<p><span class="badge">' . e(ucfirst($kind)) . '</span> ' . ($archived ? '<span class="badge danger">Archived</span>' : '') . '</p>';
        echo '<section class="card"><dl class="dl">';
        $skip = ['id','workspace_id','archived_at'];
        foreach ($row as $k => $v) {
            if (in_array($k, $skip, true) || $v === null || $v === '') continue;
            $label = ucwords(str_replace('_', ' ', $k));
            $val = $k === 'value' ? money($v, $row['currency'] ?? $ws['currency']) : (string)$v;
            if ($k === 'stage_id') { $s = one('SELECT name FROM pipeline_stages WHERE id=?', [$v]); $val = $s['name'] ?? $val; $label = 'Stage'; }
            if ($k === 'owner_id') { $o = one('SELECT name FROM users WHERE id=?', [$v]); $val = $o['name'] ?? $val; $label = 'Owner'; }
            if ($k === 'company_id') { $c = one('SELECT name FROM companies WHERE id=? AND workspace_id=?', [$v, $wid]); $val = $c['name'] ?? $val; $label = 'Company'; }
            if ($k === 'contact_id') { $c = one('SELECT name FROM contacts WHERE id=? AND workspace_id=?', [$v, $wid]); $val = $c['name'] ?? $val; $label = 'Contact'; }
            echo '<dt>' . e($label) . '</dt><dd>' . e($val) . '</dd>';
        }
        echo '</dl>';
        if (can_write($ws)) {
            echo '<p><a class="btn" href="?r=' . $kind . '-edit&id=' . $id . '">Edit</a> ';
            echo '<form method="post" action="?r=' . ($archived ? 'restore' : 'archive') . '" class="inline" onsubmit="return confirm(\'' . ($archived ? 'Restore' : 'Archive') . ' this record? History is retained.\')">'
               . csrf_field() . '<input type="hidden" name="entity_type" value="' . $kind . '"><input type="hidden" name="id" value="' . $id . '">'
               . '<button class="btn ghost">' . ($archived ? 'Restore' : 'Archive') . '</button></form></p>';
        }
        echo '</section>';

        if ($kind === 'lead' && can_write($ws) && !$row['converted_contact_id'] && !$archived) {
            echo '<section class="card"><h2>Convert lead</h2><p class="muted">Creates a contact (and company if named), optionally a deal in the first pipeline stage. The lead and its history are retained.</p>'
               . '<form method="post" action="?r=lead-convert" class="grid2">' . csrf_field()
               . '<input type="hidden" name="id" value="' . $id . '">';
            field('Deal value (if creating deal)', 'deal_value', 0, 'number', ['min' => '0', 'step' => '0.01']);
            echo '<label class="check"><input type="checkbox" name="create_deal" value="1" checked> Also create a deal</label>'
               . '<button class="btn">Convert lead</button></form></section>';
        }
        if ($kind === 'deal') {
            $hist = all('SELECT h.*, fs.name from_name, ts.name to_name, u.name actor FROM deal_stage_history h
                         LEFT JOIN pipeline_stages fs ON fs.id=h.from_stage_id JOIN pipeline_stages ts ON ts.id=h.to_stage_id
                         LEFT JOIN users u ON u.id=h.changed_by WHERE h.deal_id=? AND h.workspace_id=? ORDER BY h.id', [$id, $wid]);
            echo '<section class="card"><h2>Stage history</h2>';
            if (!$hist) echo '<p class="muted">No stage changes recorded.</p>';
            foreach ($hist as $h) echo '<p>' . e($h['from_name'] ?? '—') . ' → <strong>' . e($h['to_name']) . '</strong> '
                . '<span class="muted">' . e($h['actor'] ?? '') . ' · ' . e($h['created_at']) . ' UTC' . ($h['note'] ? ' · ' . e($h['note']) : '') . '</span></p>';
            echo '</section>';
            if (can_write($ws) && !$archived) {
                $stages = [];
                foreach (all('SELECT id,name FROM pipeline_stages WHERE workspace_id=? ORDER BY sort_order', [$wid]) as $s) $stages[$s['id']] = $s['name'];
                echo '<section class="card"><h2>Move stage / close deal</h2><form method="post" action="?r=deal-move" class="grid2">' . csrf_field()
                   . '<input type="hidden" name="deal_id" value="' . $id . '">';
                select_field('New stage (Won/Lost closes the deal)', 'stage_id', $stages, $row['stage_id']);
                field('Note', 'note');
                echo '<button class="btn">Update stage</button></form></section>';
            }
        }
        if ($kind === 'company') {
            $contacts = all('SELECT * FROM contacts WHERE company_id=? AND workspace_id=? AND archived_at IS NULL ORDER BY name', [$id, $wid]);
            $deals = all('SELECT * FROM deals WHERE company_id=? AND workspace_id=? AND archived_at IS NULL ORDER BY updated_at DESC', [$id, $wid]);
            echo '<section class="card"><h2>Contacts</h2>';
            if (!$contacts) echo '<p class="muted">None yet.</p>';
            foreach ($contacts as $c) echo '<p>' . entity_link('contact', (int)$c['id'], $c['name']) . ' <span class="muted">' . e($c['email']) . '</span></p>';
            echo '<h2>Deals</h2>';
            if (!$deals) echo '<p class="muted">None yet.</p>';
            foreach ($deals as $d) echo '<p>' . entity_link('deal', (int)$d['id'], $d['title']) . ' <span class="muted">' . e(money($d['value'], $d['currency'])) . ' · ' . e($d['status']) . '</span></p>';
            echo '</section>';
        }
        if ($kind === 'contact') {
            $deals = all('SELECT * FROM deals WHERE contact_id=? AND workspace_id=? AND archived_at IS NULL ORDER BY updated_at DESC', [$id, $wid]);
            echo '<section class="card"><h2>Deals</h2>';
            if (!$deals) echo '<p class="muted">None yet.</p>';
            foreach ($deals as $d) echo '<p>' . entity_link('deal', (int)$d['id'], $d['title']) . ' <span class="muted">' . e(money($d['value'], $d['currency'])) . ' · ' . e($d['status']) . '</span></p>';
            echo '</section>';
        }
        activities_html($wid, $kind, $id, $ws);
        tasks_html($wid, $kind, $id, $ws);
    });
}

function page_tasks(array $u, array $ws): void {
    $wid = (int)$ws['id'];
    app_layout('Tasks & reminders', $u, $ws, function () use ($u, $ws, $wid) {
        $filter = $_GET['filter'] ?? 'open';
        $where = "t.workspace_id=?"; $params = [$wid];
        if ($filter === 'open') $where .= " AND t.status='open'";
        elseif ($filter === 'overdue') { $where .= " AND t.status='open' AND t.due_at IS NOT NULL AND t.due_at < ?"; $params[] = now(); }
        elseif ($filter === 'mine') { $where .= " AND t.status='open' AND t.assignee_id=?"; $params[] = $u['id']; }
        elseif ($filter === 'done') $where .= " AND t.status='done'";
        [$rows, $page, $pages, $total] = paginate("SELECT COUNT(*) c FROM tasks t WHERE $where",
            "SELECT t.*, u.name assignee FROM tasks t LEFT JOIN users u ON u.id=t.assignee_id WHERE $where ORDER BY t.due_at IS NULL, t.due_at", $params);
        echo '<div class="toolbar"><nav class="tabs">';
        foreach (['open' => 'Open', 'overdue' => 'Overdue', 'mine' => 'Mine', 'done' => 'Done', 'all' => 'All'] as $k => $lab)
            echo '<a class="' . ($filter === $k ? 'active' : '') . '" href="?r=tasks&filter=' . $k . '">' . $lab . '</a>';
        echo '</nav></div><p class="muted">' . $total . ' task(s). Reminders are in-app; email/WhatsApp reminder sending is not connected (cron script creates in-app notifications).</p>';
        if (!$rows) echo '<section class="card"><p>No tasks here.</p></section>';
        foreach ($rows as $t) {
            $over = $t['status'] === 'open' && $t['due_at'] && $t['due_at'] < now();
            echo '<section class="card slim"><p>' . ($t['status'] === 'done' ? '✅' : ($over ? '🔴' : '⏰'))
               . ' <strong>' . e($t['title']) . '</strong> <span class="badge">' . e($t['priority']) . '</span> '
               . '<span class="muted">' . e($t['assignee'] ?? 'Unassigned') . ($t['due_at'] ? ' · due ' . e($t['due_at']) . ' UTC' : '')
               . ($over ? ' · OVERDUE' : '') . '</span>';
            if ($t['entity_type'] && $t['entity_id']) echo ' · ' . entity_link($t['entity_type'], (int)$t['entity_id'], 'open record');
            if (can_write($ws))
                echo ' <form method="post" action="?r=task-' . ($t['status'] === 'done' ? 'reopen' : 'done') . '" class="inline">' . csrf_field()
                   . '<input type="hidden" name="id" value="' . (int)$t['id'] . '"><button class="btn small ghost">'
                   . ($t['status'] === 'done' ? 'Reopen' : 'Mark done') . '</button></form>';
            echo '</p></section>';
        }
        pagination_html($page, $pages, ['r' => 'tasks', 'filter' => $filter]);
        if (can_write($ws)) {
            echo '<section class="card"><h2>New task / reminder</h2><form method="post" action="?r=task-add" class="grid2">' . csrf_field();
            field('Title *', 'title', '', 'text', ['required' => 'required']);
            select_field('Assignee', 'assignee_id', members_options($wid), $u['id']);
            field('Due at (UTC)', 'due_at', '', 'datetime-local');
            select_field('Priority', 'priority', ['low'=>'Low','normal'=>'Normal','high'=>'High'], 'normal');
            echo '<button class="btn">Add task</button></form></section>';
        }
    });
}

function page_analytics(array $u, array $ws): void {
    $wid = (int)$ws['id'];
    app_layout('Pipeline analytics', $u, $ws, function () use ($ws, $wid) {
        $stages = all('SELECT s.name, COUNT(d.id) c, COALESCE(SUM(d.value),0) v, COALESCE(SUM(d.value*d.probability/100),0) w
                       FROM pipeline_stages s LEFT JOIN deals d ON d.stage_id=s.id AND d.archived_at IS NULL
                       WHERE s.workspace_id=? GROUP BY s.id, s.name, s.sort_order ORDER BY s.sort_order', [$wid]);
        $won = (int)(one("SELECT COUNT(*) c FROM deals WHERE workspace_id=? AND status='won' AND archived_at IS NULL", [$wid])['c'] ?? 0);
        $lost = (int)(one("SELECT COUNT(*) c FROM deals WHERE workspace_id=? AND status='lost' AND archived_at IS NULL", [$wid])['c'] ?? 0);
        $winRate = ($won + $lost) ? round(100 * $won / ($won + $lost)) : 0;
        $owners = all("SELECT u.name, COUNT(d.id) c, COALESCE(SUM(CASE WHEN d.status='open' THEN d.value ELSE 0 END),0) open_v,
                       COALESCE(SUM(CASE WHEN d.status='won' THEN d.value ELSE 0 END),0) won_v
                       FROM workspace_members m JOIN users u ON u.id=m.user_id
                       LEFT JOIN deals d ON d.owner_id=u.id AND d.workspace_id=m.workspace_id AND d.archived_at IS NULL
                       WHERE m.workspace_id=? GROUP BY u.id, u.name ORDER BY won_v DESC", [$wid]);
        $sources = all("SELECT COALESCE(NULLIF(source,''),'(none)') src, COUNT(*) c,
                        SUM(CASE WHEN status='converted' THEN 1 ELSE 0 END) conv
                        FROM leads WHERE workspace_id=? AND archived_at IS NULL GROUP BY src ORDER BY c DESC", [$wid]);
        $maxV = max(1, ...array_map(fn($s) => (float)$s['v'], $stages ?: [['v' => 1]]));
        ?>
        <section class="stats">
          <div class="stat"><span>Win rate (closed)</span><strong><?= $winRate ?>%</strong><small><?= $won ?> won · <?= $lost ?> lost</small></div>
          <div class="stat"><span>Open pipeline</span><strong><?= e(money(array_sum(array_map(fn($s) => (float)$s['v'], $stages)), $ws['currency'])) ?></strong><small>all stages incl. closed</small></div>
        </section>
        <section class="card"><h2>Value by stage</h2>
        <?php foreach ($stages as $s): ?>
          <div class="bar-row"><span><?= e($s['name']) ?> (<?= (int)$s['c'] ?>)</span>
          <div class="bar"><i style="width:<?= round(100 * (float)$s['v'] / $maxV) ?>%"></i></div>
          <span><?= e(money($s['v'], $ws['currency'])) ?> · weighted <?= e(money($s['w'], $ws['currency'])) ?></span></div>
        <?php endforeach; ?></section>
        <section class="card"><h2>By owner</h2><div class="table-wrap"><table>
          <tr><th>Owner</th><th>Deals</th><th>Open value</th><th>Won value</th></tr>
          <?php foreach ($owners as $o) echo '<tr><td>' . e($o['name']) . '</td><td>' . (int)$o['c'] . '</td><td>' . e(money($o['open_v'], $ws['currency'])) . '</td><td>' . e(money($o['won_v'], $ws['currency'])) . '</td></tr>'; ?>
        </table></div></section>
        <section class="card"><h2>Leads by source</h2><div class="table-wrap"><table>
          <tr><th>Source</th><th>Leads</th><th>Converted</th></tr>
          <?php foreach ($sources as $s) echo '<tr><td>' . e($s['src']) . '</td><td>' . (int)$s['c'] . '</td><td>' . (int)$s['conv'] . '</td></tr>';
                if (!$sources) echo '<tr><td colspan="3" class="muted">No leads yet.</td></tr>'; ?>
        </table></div></section>
        <?php
    });
}

function page_import(array $u, array $ws): void {
    app_layout('Import / Export', $u, $ws, function () use ($ws) {
        $imp = $_SESSION['import'] ?? null;
        if (!empty($_GET['preview']) && $imp) {
            $counts = ['new' => 0, 'duplicate' => 0];
            foreach ($imp['rows'] as $r) { if ($r['_status'] === 'new') $counts['new']++; elseif ($r['_status'] === 'duplicate') $counts['duplicate']++; }
            echo '<section class="card"><h2>Review import → ' . e($imp['target']) . '</h2>'
               . '<p>' . count($imp['rows']) . ' row(s): <strong>' . $counts['new'] . ' new</strong>, '
               . $counts['duplicate'] . ' duplicate (same email already in workspace or repeated in file), rest invalid. '
               . 'Only “new” rows will be imported; duplicates/invalid are skipped — nothing is overwritten.</p>'
               . '<div class="table-wrap"><table><tr><th>Name</th><th>Email</th><th>Phone</th><th>Company</th><th>Status</th></tr>';
            foreach (array_slice($imp['rows'], 0, 100) as $r)
                echo '<tr><td>' . e($r['name'] ?? '') . '</td><td>' . e($r['email'] ?? '') . '</td><td>' . e($r['phone'] ?? '')
                   . '</td><td>' . e($r['company'] ?? ($r['company_name'] ?? '')) . '</td><td><span class="badge">' . e($r['_status']) . '</span></td></tr>';
            echo '</table></div>';
            if (count($imp['rows']) > 100) echo '<p class="muted">Showing first 100 rows.</p>';
            echo '<form method="post" action="?r=import-confirm" class="inline">' . csrf_field()
               . '<button class="btn">Import ' . $counts['new'] . ' new row(s)</button></form> '
               . '<a class="btn ghost" href="?r=import">Cancel</a></section>';
            return;
        }
        ?>
        <section class="card"><h2>Import CSV</h2>
          <p>Header row required: <code>name,email,phone,company,source</code> (only <code>name</code> is mandatory). Max 500 rows / 2 MB per import. You will review duplicates before anything is saved.</p>
          <pre>name,email,phone,company,source
Fictional Person,person@example.com,9999999999,Example Co,website</pre>
          <?php if (can_write($ws)): ?>
          <form method="post" action="?r=import-preview" enctype="multipart/form-data" class="grid2"><?= csrf_field() ?>
            <?php select_field('Import into', 'target', ['leads' => 'Leads', 'contacts' => 'Contacts']); ?>
            <label class="fld"><span>CSV file</span><input type="file" name="csv" accept=".csv,text/csv" required></label>
            <button class="btn">Upload & review duplicates</button>
          </form>
          <?php else: ?><p class="muted">Viewer role: import disabled.</p><?php endif; ?>
        </section>
        <section class="card"><h2>Export CSV</h2>
          <p>Exports are scoped to this workspace and protected against spreadsheet formula injection.</p>
          <p><?php foreach (['contacts','leads','deals','companies'] as $t)
              echo '<a class="btn ghost" href="?r=export&type=' . $t . '">' . ucfirst($t) . ' CSV</a> '; ?></p>
        </section>
        <?php
    });
}

function page_notifications(array $u, array $ws): void {
    app_layout('Notifications', $u, $ws, function () use ($u) {
        $rows = all('SELECT * FROM notifications WHERE user_id=? ORDER BY id DESC LIMIT 50', [$u['id']]);
        echo '<form method="post" action="?r=notifications-read">' . csrf_field() . '<button class="btn ghost">Mark all read</button></form>';
        if (!$rows) echo '<section class="card"><p>No notifications. Task assignments and overdue reminders (via cron) appear here. Email/WhatsApp delivery is not connected.</p></section>';
        foreach ($rows as $n)
            echo '<section class="card slim"><p>' . ($n['is_read'] ? '' : '🔵 ') . '<strong>' . e($n['title']) . '</strong> '
               . e($n['body'] ?? '') . ' <span class="muted">' . e($n['created_at']) . ' UTC</span></p></section>';
    });
}

function page_team(array $u, array $ws): void {
    $wid = (int)$ws['id'];
    app_layout('Team', $u, $ws, function () use ($u, $ws, $wid) {
        $members = all('SELECT u.id,u.name,u.email,m.role FROM workspace_members m JOIN users u ON u.id=m.user_id WHERE m.workspace_id=? ORDER BY m.role, u.name', [$wid]);
        echo '<p class="muted">Plan: <strong>' . e($ws['plan']) . '</strong> · seats ' . count($members) . ' / ' . plan_seat_limit($ws['plan'])
           . ' (sample limits). Payment gateway is <strong>not connected</strong> — plan upgrades cannot be purchased here yet.</p>';
        echo '<section class="card"><div class="table-wrap"><table><tr><th>Name</th><th>Email</th><th>Role</th><th></th></tr>';
        foreach ($members as $m) {
            echo '<tr><td>' . e($m['name']) . '</td><td>' . e($m['email']) . '</td><td><span class="badge">' . e($m['role']) . '</span></td><td>';
            if (is_admin($ws) && $m['role'] !== 'owner') {
                echo '<form method="post" action="?r=team-role" class="inline">' . csrf_field()
                   . '<input type="hidden" name="user_id" value="' . (int)$m['id'] . '"><select name="role">';
                foreach (['admin','member','viewer'] as $role)
                    echo '<option value="' . $role . '"' . ($m['role'] === $role ? ' selected' : '') . '>' . $role . '</option>';
                echo '</select><button class="btn small ghost">Set role</button></form> ';
                echo '<form method="post" action="?r=team-remove" class="inline" onsubmit="return confirm(\'Remove this member from the workspace?\')">'
                   . csrf_field() . '<input type="hidden" name="user_id" value="' . (int)$m['id'] . '"><button class="btn small danger">Remove</button></form>';
            }
            echo '</td></tr>';
        }
        echo '</table></div><p class="muted">Roles: owner/admin manage team, stages & settings · member creates/edits records · viewer is read-only.</p></section>';
        if (is_admin($ws)) { ?>
        <section class="card"><h2>Add member</h2>
          <p class="muted">Email invitations are <strong>not connected</strong>. If the person already has an account, they are added directly. Otherwise an account is created with the temporary password you set — share it securely.</p>
          <form method="post" action="?r=team-add" class="grid2"><?= csrf_field() ?>
            <?php field('Name (new users)', 'name'); field('Email *', 'email', '', 'email', ['required' => 'required']);
                  field('Temporary password (new users, 8+)', 'password', '', 'text');
                  select_field('Role', 'role', ['member' => 'Member', 'admin' => 'Admin', 'viewer' => 'Viewer (read-only)']); ?>
            <button class="btn">Add member</button>
          </form></section>
        <?php }
    });
}

function page_settings(array $u, array $ws): void {
    $wid = (int)$ws['id'];
    app_layout('Settings', $u, $ws, function () use ($u, $ws, $wid) {
        $mine = all('SELECT w.id,w.name,m.role FROM workspaces w JOIN workspace_members m ON m.workspace_id=w.id AND m.user_id=? ORDER BY w.name', [$u['id']]);
        ?>
        <section class="card"><h2>Profile & security</h2>
          <form method="post" action="?r=profile-save" class="grid2"><?= csrf_field() ?>
            <?php field('Your name', 'name', $u['name']); field('Email (login)', 'email_display', $u['email'], 'email', ['disabled' => 'disabled']);
                  field('Current password (to change)', 'current_password', '', 'password');
                  field('New password (8+)', 'new_password', '', 'password'); ?>
            <button class="btn">Save profile</button>
          </form>
          <?php if (count($mine) > 1): ?>
          <form method="post" action="?r=switch-workspace" class="grid2"><?= csrf_field() ?>
            <?php $opts = []; foreach ($mine as $w) $opts[$w['id']] = $w['name'] . ' (' . $w['role'] . ')';
                  select_field('Switch workspace', 'workspace_id', $opts, $wid); ?>
            <button class="btn ghost">Switch</button>
          </form><?php endif; ?>
        </section>
        <?php if (is_admin($ws)): ?>
        <section class="card"><h2>Workspace</h2>
          <form method="post" action="?r=workspace-save" class="grid2"><?= csrf_field() ?>
            <?php field('Workspace name', 'name', $ws['name'], 'text', ['required' => 'required']);
                  field('Currency (3-letter code)', 'currency', $ws['currency'], 'text', ['maxlength' => '3', 'required' => 'required']);
                  field('Timezone (IANA, display)', 'timezone', $ws['timezone']); ?>
            <button class="btn">Save workspace</button>
          </form>
          <p class="muted">Timestamps are stored in UTC and shown as UTC in this build; timezone setting is kept for display configuration.</p>
        </section>
        <section class="card"><h2>Pipeline stages (configurable)</h2>
          <?php foreach (all('SELECT * FROM pipeline_stages WHERE workspace_id=? ORDER BY sort_order', [$wid]) as $s): ?>
          <form method="post" action="?r=stage-save" class="stage-row"><?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
            <input name="name" value="<?= e($s['name']) ?>" aria-label="Stage name" required>
            <label>Order <input type="number" name="sort_order" value="<?= (int)$s['sort_order'] ?>" class="tiny"></label>
            <label>Probability % <input type="number" name="probability" min="0" max="100" value="<?= (int)$s['probability'] ?>" class="tiny"></label>
            <label class="check"><input type="checkbox" name="is_won" value="1" <?= $s['is_won'] ? 'checked' : '' ?>> Won</label>
            <label class="check"><input type="checkbox" name="is_lost" value="1" <?= $s['is_lost'] ? 'checked' : '' ?>> Lost</label>
            <button class="btn small">Save</button>
          </form>
          <form method="post" action="?r=stage-delete" class="inline" onsubmit="return confirm('Delete this stage? Only possible when no deals use it.')"><?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int)$s['id'] ?>"><button class="btn small danger">Delete “<?= e($s['name']) ?>”</button>
          </form>
          <?php endforeach; ?>
          <h3>Add stage</h3>
          <form method="post" action="?r=stage-save" class="stage-row"><?= csrf_field() ?>
            <input name="name" placeholder="Stage name" required>
            <label>Order <input type="number" name="sort_order" value="99" class="tiny"></label>
            <label>Probability % <input type="number" name="probability" min="0" max="100" value="10" class="tiny"></label>
            <label class="check"><input type="checkbox" name="is_won" value="1"> Won</label>
            <label class="check"><input type="checkbox" name="is_lost" value="1"> Lost</label>
            <button class="btn small">Add stage</button>
          </form>
        </section>
        <section class="card"><h2>Integrations — not connected</h2>
          <ul>
            <li>Email sending (invites, password reset, reminders): <strong>not connected</strong> — configure SMTP/provider, see README.</li>
            <li>WhatsApp / SMS: <strong>not connected</strong>.</li>
            <li>Calendar sync: <strong>not connected</strong> — meetings are logged in-app only.</li>
            <li>Payments / subscriptions: <strong>not connected</strong> — sample pricing only, no checkout.</li>
          </ul>
        </section>
        <?php endif;
    });
}

function page_admin(array $u, array $ws): void {
    $wid = (int)$ws['id'];
    app_layout('Admin & audit log', $u, $ws, function () use ($ws, $wid) {
        $counts = [];
        foreach (['contacts','companies','leads','deals','tasks'] as $t)
            $counts[$t] = (int)(one("SELECT COUNT(*) c FROM $t WHERE workspace_id=?", [$wid])['c'] ?? 0);
        echo '<section class="stats">';
        foreach ($counts as $t => $c) echo '<div class="stat"><span>' . ucfirst($t) . '</span><strong>' . $c . '</strong></div>';
        echo '</section>';
        echo '<p class="muted">Plan: ' . e($ws['plan']) . ' (sample seat limit ' . plan_seat_limit($ws['plan']) . '). '
           . 'Payment gateway not connected — no transactions exist to reconcile. Cron: run <code>php scripts/cron/reminders.php</code> hourly for overdue-task notifications.</p>';
        [$rows, $page, $pages] = paginate('SELECT COUNT(*) c FROM audit_logs WHERE workspace_id=?',
            'SELECT a.*, u.name actor FROM audit_logs a LEFT JOIN users u ON u.id=a.user_id WHERE a.workspace_id=? ORDER BY a.id DESC', [$wid], 30);
        echo '<section class="card"><h2>Audit log</h2><div class="table-wrap"><table><tr><th>When (UTC)</th><th>Actor</th><th>Action</th><th>Record</th><th>Details</th></tr>';
        foreach ($rows as $a)
            echo '<tr><td>' . e($a['created_at']) . '</td><td>' . e($a['actor'] ?? 'system') . '</td><td>' . e($a['action'])
               . '</td><td>' . e(trim(($a['entity_type'] ?? '') . ' #' . ($a['entity_id'] ?? ''))) . '</td><td>' . e($a['details']) . '</td></tr>';
        if (!$rows) echo '<tr><td colspan="5" class="muted">No audit entries yet.</td></tr>';
        echo '</table></div></section>';
        pagination_html($page, $pages, ['r' => 'admin']);
    });
}
