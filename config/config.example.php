<?php
/* Copy to config/config.php and fill in. NEVER commit the live file.
   Without config.php the app runs in labeled SQLite DEMO mode.
   Guest editing is fully client-side and needs no config at all. */
return [
    'app_name' => 'SnapMark',              // placeholder brand — rename
    'driver' => 'mysql',                   // production
    'db_host' => 'localhost',
    'db_port' => 3306,
    'db_name' => 'your_db_name',
    'db_user' => 'your_db_user',
    'db_pass' => 'your_db_password',
    'demo_mode' => false,
    'base_url' => 'https://example.com/',  // real URL, trailing slash (share links)
    // 'storage_path' => '/home/you/private-projects', // optional private dir OUTSIDE web root
    'max_project_bytes' => 10*1024*1024,   // saved image cap
    'max_annotations_bytes' => 512*1024,
    'max_dimension' => 8000,
    'mail_from' => '',                     // email NOT connected; reset links shown in demo only
    'currency' => 'INR',
];
