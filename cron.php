<?php

/**
 * Execute all due scheduled page actions from the command line
 *
 * Crontab example (every minute):
 * * * * * * php /path/to/site/modules/ScheduledPageActions/cron.php >/dev/null 2>&1
 *
 * If the module is not located in /site/modules/ScheduledPageActions/, set the
 * ProcessWire root directory with the environment variable PW_ROOT.
 *
 * COPYRIGHT NOTICE
 * Copyright (c) 2022 Neue Rituale GbR
 * @author NR <code@neuerituale.com>
 * @license MIT
 */

namespace ProcessWire;

if(PHP_SAPI !== 'cli') {
	http_response_code(403);
	exit;
}

$root = getenv('PW_ROOT') ?: dirname(__DIR__, 3);
if(!is_file("$root/index.php")) {
	fwrite(STDERR, "ProcessWire not found in $root (set PW_ROOT)\n");
	exit(1);
}

include("$root/index.php");

/** @var ScheduledPageActions $module */
$module = wire()->modules->get('ScheduledPageActions');
if(!$module) {
	fwrite(STDERR, "Module ScheduledPageActions is not installed\n");
	exit(1);
}

$executed = $module->run();
echo "Scheduled page actions executed: $executed\n";
