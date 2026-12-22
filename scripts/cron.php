<?php
declare(strict_types=1);
/* Daily cleanup: expired reset tokens, old login attempts, expired projects
   (auto-delete), purge deleted project bodies. Usage: php scripts/cron.php */
require dirname(__DIR__).'/app/bootstrap.php';
echo 'cron cleanup: '.json_encode(cron_cleanup()).PHP_EOL;
