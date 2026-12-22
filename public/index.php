<?php
declare(strict_types=1);
// Front controller. Point your web server document root at public/ (see README).
require dirname(__DIR__) . '/app/bootstrap.php';
require dirname(__DIR__) . '/app/layout.php';
require dirname(__DIR__) . '/app/actions.php';
require dirname(__DIR__) . '/app/pages.php';

start_session();
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'; img-src 'self' data:");

$r = (string)($_GET['r'] ?? 'home');

try {
    if (handle_action($r)) exit;

    switch ($r) {
        case 'home': page_home(); break;
        case 'pricing': page_pricing(); break;
        case 'faq': case 'contact': case 'privacy': case 'terms': page_simple($r); break;
        case 'register': case 'login': case 'forgot': case 'reset': page_auth($r); break;
        case 'dashboard': case 'pipeline': case 'tasks': case 'analytics': case 'import':
        case 'notifications': case 'team': case 'settings': case 'admin':
            [$u, $ws] = require_login();
            if ($r === 'admin') require_admin($ws);
            ('page_' . $r)($u, $ws);
            break;
        case 'contacts': case 'companies': case 'leads': case 'deals':
            [$u, $ws] = require_login();
            list_page($u, $ws, $r);
            break;
        case 'contact': case 'company': case 'lead': case 'deal':
            [$u, $ws] = require_login();
            record_detail($u, $ws, $r, (int)($_GET['id'] ?? 0));
            break;
        case 'contact-new': case 'company-new': case 'lead-new': case 'deal-new':
            [$u, $ws] = require_login(); require_write($ws);
            record_form($u, $ws, substr($r, 0, -4), null);
            break;
        case 'contact-edit': case 'company-edit': case 'lead-edit': case 'deal-edit':
            [$u, $ws] = require_login(); require_write($ws);
            $kind = substr($r, 0, -5);
            $tables = ['contact' => 'contacts', 'company' => 'companies', 'lead' => 'leads', 'deal' => 'deals'];
            $row = one("SELECT * FROM {$tables[$kind]} WHERE id=? AND workspace_id=?", [(int)($_GET['id'] ?? 0), $ws['id']]);
            if (!$row) { http_response_code(404); app_layout('Not found', $u, $ws, fn() => print('<p>Record not found in this workspace.</p>')); break; }
            record_form($u, $ws, $kind, $row);
            break;
        default:
            http_response_code(404);
            public_layout('Page not found', function () {
                echo '<h1>404 — page not found</h1><p><a href="?r=home">Go home</a></p>';
            });
    }
} catch (Throwable $ex) {
    error_log('CRM error: ' . $ex->getMessage());
    http_response_code(500);
    echo '<!DOCTYPE html><html lang="en"><body><h1>Something went wrong</h1>'
       . '<p>The error was logged. If this is a fresh install, run <a href="install.php">install.php</a> or check config.php / database settings (see README).</p></body></html>';
}
