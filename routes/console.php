<?php

use Illuminate\Support\Facades\Schedule;

// Daily backup of the database and files, then prune old backups.
// Needs mysqldump/mariadb-dump on the machine running the scheduler.
Schedule::command('backup:clean')->daily()->at('01:00');
Schedule::command('backup:run')->daily()->at('01:30');
