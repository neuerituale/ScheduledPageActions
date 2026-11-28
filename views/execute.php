<?php

/**
 * COPYRIGHT NOTICE
 * Copyright (c) 2022 Neue Rituale GbR
 * @author NR <code@neuerituale.com>
 * @license MIT
 */

namespace ProcessWire;

/**
 * @var ScheduledPageActions $module
 * @var Actions $actions
 * @var string $table
 * @var WireDateTime $datetime
 */

$lastRun = $module->getLastRun();
$lastRunStr = $lastRun
	? $datetime->date(__('Y-m-d H:i'), $lastRun) . ' (' . wireRelativeTimeStr($lastRun) . ')'
	: __('never');

$triggers = [
	ScheduledPageActions::triggerLazyCron => 'LazyCron',
	ScheduledPageActions::triggerProcessCronJobs => 'ProcessCronJobs',
	ScheduledPageActions::triggerExternal => __('external cron job'),
];
$trigger = $triggers[$module->trigger] ?? $module->trigger;
if($module->trigger !== ScheduledPageActions::triggerExternal) $trigger .= ', ' . $module->getIntervalLabel();

$ttl = (int) $module->ttl;
if($ttl > 0) $notes = sprintf(__('Executed actions are deleted after %d days.'), $ttl);
elseif($ttl === 0) $notes = __('Executed actions are deleted immediately.');
else $notes = __('Executed actions are never deleted.');


?>
<p class="description">
	<?= sprintf(__('Last run: %s'), $lastRunStr) ?> ·
	<?= sprintf(__('Trigger: %s'), $trigger) ?>
</p>

<?php if($table): ?>
	<?= $table ?>
<?php else: ?>
	<p><?= __('No actions scheduled.') ?></p>
<?php endif; ?>

<p class="notes"><?= $notes ?></p>
