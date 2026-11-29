<?php

/**
 * COPYRIGHT NOTICE
 * Copyright (c) 2022 Neue Rituale GbR
 * @author NR <code@neuerituale.com>
 * @license MIT
 */

namespace ProcessWire;

/**
 * Module configuration of ScheduledPageActions
 *
 * ProcessWire populates the inputfields with the saved config after getInputfields().
 * Values that are computed rather than saved (enabled actions incl. newly registered
 * custom actions, the currently registered action names, the effective interval)
 * are therefore set again right before rendering, see keepValue().
 *
 */
class ScheduledPageActionsConfig extends ModuleConfig {

	/**
	 * @return array
	 *
	 */
	public function getDefaults() {
		return ScheduledPageActions::getDefaultConfig();
	}

	/**
	 * @return InputfieldWrapper
	 *
	 */
	public function getInputfields() {

		// parent::getInputfields() is not called, it would reset the values to the defaults
		/** @var InputfieldWrapper $inputfields */
		$inputfields = $this->wire(new InputfieldWrapper());

		$config = $this->wire()->config;
		$config->scripts->add($config->urls->get('ScheduledPageActions') . 'ScheduledPageActions.js');
		$config->styles->add($config->urls->get('ScheduledPageActions') . 'ScheduledPageActions.css');

		$this->addTemplatesField($inputfields);
		$this->addActionsFields($inputfields);
		$this->addExecutionFields($inputfields);

		return $inputfields;
	}

	/**
	 * The module (autoload, so always loaded)
	 *
	 * @return ScheduledPageActions
	 *
	 */
	protected function module(): ScheduledPageActions {
		/** @var ScheduledPageActions $module */
		$module = $this->wire()->modules->get('ScheduledPageActions');
		return $module;
	}

	/**
	 * Set a computed value, which survives ProcessWire populating the saved config
	 *
	 * The value is set again before rendering, unless the inputfield has processed
	 * submitted input in the meantime.
	 *
	 * @param Inputfield $f
	 * @param mixed $value
	 *
	 */
	protected function keepValue(Inputfield $f, $value) {
		$f->attr('value', $value);
		$processed = false;
		$f->addHookAfter('processInput', function() use (&$processed) {
			$processed = true;
		});
		$f->addHookBefore('renderReadyHook', function(HookEvent $event) use (&$processed, $value) {
			if(!$processed) $event->object->attr('value', $value);
		});
	}

	/**
	 * Templates which get the “Schedule” tab
	 *
	 * @param InputfieldWrapper $inputfields
	 *
	 */
	protected function addTemplatesField(InputfieldWrapper $inputfields) {

		/** @var InputfieldAsmSelect $f */
		$f = $this->wire()->modules->get('InputfieldAsmSelect');
		$f->attr('name', 'templates');
		$f->label = $this->_('Templates');
		$f->description = $this->_('Pages using these templates get a “Schedule” tab in the page editor.');
		$f->icon = 'cubes';
		foreach($this->wire()->templates as $template) {
			if($template->flags & Template::flagSystem) continue;
			$f->addOption($template->id, $template->getLabel() . ($template->label ? " ($template->name)" : ''));
		}
		$inputfields->add($f);
	}

	/**
	 * Enabled actions and the hidden list of actions known at save time
	 *
	 * @param InputfieldWrapper $inputfields
	 *
	 */
	protected function addActionsFields(InputfieldWrapper $inputfields) {

		$modules = $this->wire()->modules;
		$sanitizer = $this->wire()->sanitizer;
		$definitions = $this->module()->getActionDefinitions();

		/** @var InputfieldCheckboxes $f */
		$f = $modules->get('InputfieldCheckboxes');
		$f->attr('name', 'actions');
		$f->label = $this->_('Actions');
		$f->icon = 'bolt';
		$f->description = $this->_('Only enabled actions can be scheduled. Pending actions of disabled actions fail when they are due.');
		$f->notes = $this->_('Custom actions are registered with a hook, see README.') . "\n" .
			$this->_('Users need the permission “scheduled-page-actions” and, at the time they schedule an action, the permission for the action itself.');
		$f->entityEncodeText = false;
		foreach($definitions as $name => $definition) {
			$label = '<strong>' . $sanitizer->entities($definition['label']) . '</strong>';
			if(!$definition['builtIn']) $label .= ' <span class="detail">(' . $sanitizer->entities($name) . ')</span>';
			if($definition['description']) $label .= ' – ' . $sanitizer->entities($definition['description']);
			$f->addOption($name, $label);
		}
		$this->keepValue($f, array_keys($this->module()->getActions()));
		$inputfields->add($f);

		/** @var InputfieldHidden $f */
		$f = $modules->get('InputfieldHidden');
		$f->attr('name', 'knownActions');
		$this->keepValue($f, implode(',', array_keys($definitions)));
		$inputfields->add($f);
	}

	/**
	 * Trigger, interval and ttl
	 *
	 * @param InputfieldWrapper $inputfields
	 *
	 */
	protected function addExecutionFields(InputfieldWrapper $inputfields) {

		$modules = $this->wire()->modules;
		$module = $this->module();
		$trigger = $module->trigger;

		/** @var InputfieldFieldset $fieldset */
		$fieldset = $modules->get('InputfieldFieldset');
		$fieldset->label = $this->_('Execution');
		$fieldset->icon = 'clock-o';
		$inputfields->add($fieldset);

		/** @var InputfieldRadios $f */
		$f = $modules->get('InputfieldRadios');
		$f->attr('name', 'trigger');
		$f->label = $this->_('Trigger');
		$f->description = $this->_('What executes the due actions?');
		$f->addOption(ScheduledPageActions::triggerLazyCron, $this->_('LazyCron (triggered by page views)'));
		$f->addOption(ScheduledPageActions::triggerProcessCronJobs, $this->_('ProcessCronJobs module'));
		$f->addOption(ScheduledPageActions::triggerExternal, $this->_('Real cron job (cron.php)'));
		$f->columnWidth = 50;
		$fieldset->add($f);

		// status / crontab per trigger (switched by ScheduledPageActions.js), followed by the interval select
		$infos = [
			ScheduledPageActions::triggerLazyCron => $this->renderModuleStatus(
				'LazyCron',
				$this->_('LazyCron is triggered by page views, so on sites with little traffic actions may be executed later than scheduled.')
			),
			ScheduledPageActions::triggerProcessCronJobs => $this->renderModuleStatus(
				'ProcessCronJobs',
				sprintf($this->_('The module registers the cron job “%s”, which can be monitored in the ProcessCronJobs admin.'), ScheduledPageActions::cronJobName),
				'https://github.com/neuerituale/ProcessCronJobs'
			) . $this->renderProcessCronJobsInstructions(),
			ScheduledPageActions::triggerExternal => $this->renderCronInstructions(),
		];
		$prepend = '';
		foreach($infos as $infoTrigger => $markup) {
			$hidden = $infoTrigger === $trigger ? '' : ' hidden';
			$prepend .= "<div class='ScheduledPageActionsTriggerInfo' data-trigger='$infoTrigger'$hidden>$markup</div>";
		}
		$intervalHidden = $trigger === ScheduledPageActions::triggerExternal ? ' hidden' : '';
		$prepend .= "<div class='ScheduledPageActionsInterval'$intervalHidden>"
			. "<label for='Inputfield_interval'><strong>" . $this->_('Interval') . '</strong></label>';

		/** @var InputfieldSelect $f */
		$f = $modules->get('InputfieldSelect');
		$f->attr('name', 'interval');
		$f->label = $this->_('Details');
		foreach(ScheduledPageActions::intervals as $name) $f->addOption($name, $name);
		// "direct" only exists for ProcessCronJobs (ScheduledPageActions.js toggles it)
		$directAttrs = ['data-trigger' => ScheduledPageActions::triggerProcessCronJobs];
		if($trigger !== ScheduledPageActions::triggerProcessCronJobs) $directAttrs['disabled'] = 'disabled';
		$f->addOption(ScheduledPageActions::intervalDirect, $this->_('direct (on every call of the cron path)'), $directAttrs);
		$this->keepValue($f, $trigger === ScheduledPageActions::triggerProcessCronJobs ? $module->interval : $module->getLazyCronInterval());
		$f->prependMarkup = $prepend;
		$f->appendMarkup = '</div>';
		$f->columnWidth = 50;
		$fieldset->add($f);

		/** @var InputfieldInteger $f */
		$f = $modules->get('InputfieldInteger');
		$f->attr('name', 'ttl');
		$f->label = $this->_('Delete executed actions after (days)');
		$f->notes = $this->_('“0” deletes actions right after execution, “-1” never deletes them.');
		$f->inputType = 'number';
		$f->min = -1;
		$fieldset->add($f);
	}

	/**
	 * Installed / not installed message for a module
	 *
	 * @param string $name
	 * @param string $info
	 * @param string $downloadUrl
	 * @return string
	 *
	 */
	protected function renderModuleStatus(string $name, string $info, string $downloadUrl = ''): string {

		$modules = $this->wire()->modules;
		$sanitizer = $this->wire()->sanitizer;
		$warning = "<i class='fa fa-fw fa-exclamation-triangle ScheduledPageActionsStatusIcon is-warning'></i>";

		if($modules->isInstalled($name)) {
			$status = "<i class='fa fa-fw fa-check-circle ScheduledPageActionsStatusIcon is-ok'></i> " . sprintf($this->_('%s is installed.'), $name);
		} elseif($modules->isInstallable($name)) {
			$url = $this->wire()->config->urls->admin . 'module/installConfirm?name=' . urlencode($name);
			$install = $this->_('Install now');
			$status = "$warning " . sprintf($this->_('%s is not installed.'), $name) . " <a href='$url'>$install</a>";
		} else {
			$status = "$warning " . sprintf($this->_('%s is not available.'), $name);
			if($downloadUrl) {
				$status .= " <a href='" . $sanitizer->entities($downloadUrl) . "' target='_blank' rel='noopener'>" . $this->_('Download') . '</a>';
			}
		}

		return "<p>$status</p><p class='detail'>" . $sanitizer->entities($info) . '</p>';
	}

	/**
	 * Path and crontab example for cron.php
	 *
	 * @return string
	 *
	 */
	protected function renderCronInstructions(): string {

		$sanitizer = $this->wire()->sanitizer;
		$cronScript = $this->wire()->config->paths->get('ScheduledPageActions') . 'cron.php';
		$crontab = "* * * * * php $cronScript >/dev/null 2>&1";

		return
			'<p>' . sprintf($this->_('Add this line to the crontab of the web server user (%s) to check for due actions every minute:'), '<code>crontab -e</code>') . '</p>' .
			"<pre class='ScheduledPageActionsCode'><code>" . $sanitizer->entities($crontab) . '</code></pre>' .
			"<p class='detail'>" . $this->_('The cron job can also be used in addition to LazyCron or ProcessCronJobs.') . '</p>';
	}

	/**
	 * Crontab example for the ProcessCronJobs path
	 *
	 * @return string
	 *
	 */
	protected function renderProcessCronJobsInstructions(): string {

		$modules = $this->wire()->modules;
		if(!$modules->isInstalled('ProcessCronJobs')) return '';

		$sanitizer = $this->wire()->sanitizer;
		$config = $this->wire()->config;
		$moduleConfig = $modules->getConfig('ProcessCronJobs');
		$url = $config->urls->httpRoot . trim($moduleConfig['path'] ?? 'cron', '/') . '/';
		if(!empty($moduleConfig['secret'])) $url .= trim($moduleConfig['secret']) . '/';
		$crontab = "* * * * * curl --silent \"$url\" >/dev/null 2>&1";

		return
			'<p>' . $this->_('ProcessCronJobs needs a real cron job that calls its path, e.g. every minute:') . '</p>' .
			"<pre class='ScheduledPageActionsCode'><code>" . $sanitizer->entities($crontab) . '</code></pre>' .
			"<p class='detail'>" . $this->_('The interval limits how often the job runs, “direct” runs it on every call.') . '</p>';
	}
}
