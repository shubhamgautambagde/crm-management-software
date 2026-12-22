<?php
declare(strict_types=1);
// Cron: create in-app notifications for overdue open tasks (once per task per day).
// Example (hourly):  0 * * * * php /path/to/crm/scripts/cron/reminders.php
// Email/WhatsApp delivery is NOT connected; this only writes in-app notifications.
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('CLI only'); }
require dirname(__DIR__, 2) . '/app/bootstrap.php';
$tasks = all("SELECT * FROM tasks WHERE status='open' AND assignee_id IS NOT NULL AND due_at IS NOT NULL AND due_at < ?", [now()]);
$made = 0;
foreach ($tasks as $t) {
    $before = (int)(one('SELECT COUNT(*) c FROM notifications WHERE dedupe_key=?',
        ['overdue-' . $t['id'] . '-' . gmdate('Y-m-d')])['c'] ?? 0);
    notify((int)$t['workspace_id'], (int)$t['assignee_id'], 'Overdue task: ' . $t['title'],
        'Was due ' . $t['due_at'] . ' UTC', 'overdue-' . $t['id'] . '-' . gmdate('Y-m-d'));
    if (!$before) $made++;
}
echo "Overdue tasks: " . count($tasks) . ", new notifications: $made\n";
