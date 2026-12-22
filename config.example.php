<?php
// Copy to config.php (project root, outside public/) and fill in. Never commit config.php.
return [
    'app_name'  => 'PipelineCRM',          // your brand name
    'db_driver' => 'mysql',                // 'mysql' for production, 'sqlite' for demo only
    'db_host'   => '127.0.0.1',
    'db_port'   => 3306,
    'db_name'   => 'crm_db',
    'db_user'   => 'crm_user',
    'db_pass'   => 'CHANGE_ME',
    'db_path'   => __DIR__ . '/storage/app.sqlite', // sqlite only
    'demo_mode' => false,                  // true only for labeled SQLite demo
];
