<?php

/**
 * COPYRIGHT NOTICE
 * Copyright (c) 2022 Neue Rituale GbR
 * @author NR <code@neuerituale.com>
 * @license MIT
 */

namespace ProcessWire;

/**
 * A single scheduled page action (one row of the `scheduled_page_actions` table)
 *
 * @property int $id
 * @property \DateTime|null $date Date/time the action is due
 * @property string $name Action name, e.g. "publish"
 * @property int $pages_id
 * @property Page|NullPage $page Page the action belongs to (lazy loaded, include=all)
 * @property \DateTime|null $done Date/time the action was executed (or failed)
 * @property string $error Error message if the action failed
 * @property \DateTime|null $created
 * @property int $created_users_id
 * @property User|NullPage $createdUser
 *
 * @property-read string $dateStr
 * @property-read string|null $doneStr
 * @property-read string $createdStr
 * @property-read string $status One of the Action::status* constants
 */
class Action extends WireData {

	const statusPending = 'pending';
	const statusDue = 'due';
	const statusDone = 'done';
	const statusFailed = 'failed';

	const dbDateFormat = 'Y-m-d H:i:s';

	public function __construct(array $data = []) {
		parent::__construct();
		$this->setArray([
			'id' => 0,
			'date' => null,
			'name' => '',
			'pages_id' => 0,
			'done' => null,
			'error' => '',
			'created' => null,
			'created_users_id' => 0,
		]);
		if(count($data)) $this->setArray($data);
	}

	/**
	 * Set and sanitize a value
	 *
	 * @param string $key
	 * @param mixed $value
	 * @return $this
	 *
	 */
	public function set($key, $value) {

		switch($key) {
			case 'id':
			case 'created_users_id':
				$value = (int) $value;
				break;

			case 'date':
			case 'created':
			case 'done':
				$value = self::toDateTime($value);
				break;

			case 'name':
				$value = self::sanitizeName((string) $value);
				break;

			case 'error':
				$value = (string) $value;
				break;

			case 'pages_id':
				$value = (int) $value;
				unset($this->data['page']);
				break;

			case 'page':
				if(!$value instanceof Page) throw new WireException('Value is not an instance of Page');
				$this->data['pages_id'] = $value->id;
				break;
		}

		return parent::set($key, $value);
	}

	public function get($key) {
		switch($key) {
			case 'dateStr': return $this->date ? $this->date->format(self::dbDateFormat) : '';
			case 'doneStr': return $this->done ? $this->done->format(self::dbDateFormat) : null;
			case 'createdStr': return $this->created ? $this->created->format(self::dbDateFormat) : '';
			case 'status': return $this->getStatus();
			case 'page': return $this->getPage();
			case 'createdUser':
				$user = $this->created_users_id ? $this->wire()->users->get($this->created_users_id) : null;
				return $user && $user->id ? $user : new NullPage();
		}
		return parent::get($key);
	}

	/**
	 * Get the page (loaded independent of access and status)
	 *
	 * @return Page|NullPage
	 *
	 */
	public function getPage() {
		if(isset($this->data['page'])) return $this->data['page'];
		$page = $this->pages_id
			? $this->wire()->pages->get("id=$this->pages_id, include=all")
			: new NullPage();
		$this->data['page'] = $page;
		return $page;
	}

	public function getStatus(): string {
		if($this->done) return $this->error !== '' ? self::statusFailed : self::statusDone;
		return $this->isDue() ? self::statusDue : self::statusPending;
	}

	public function isDone(): bool { return $this->done instanceof \DateTime; }
	public function isFailed(): bool { return $this->isDone() && $this->error !== ''; }
	public function isDue(): bool { return !$this->isDone() && $this->date && $this->date <= new \DateTime(); }
	public function isPending(): bool { return !$this->isDone() && !$this->isDue(); }

	public function __toString() {
		return "$this->id:$this->name:$this->pages_id:$this->dateStr";
	}

	/**
	 * Sanitize an action name (letters, digits, underscore, dash)
	 *
	 * @param string $name
	 * @return string
	 *
	 */
	public static function sanitizeName(string $name): string {
		return (string) preg_replace('/[^a-zA-Z0-9_-]/', '', trim($name));
	}

	/**
	 * @param mixed $value
	 * @return \DateTime|null
	 *
	 */
	public static function toDateTime($value) {
		if($value instanceof \DateTime) return $value;
		if($value instanceof \DateTimeImmutable) return \DateTime::createFromImmutable($value);
		if(is_int($value) || (is_string($value) && ctype_digit($value) && strlen($value) > 8)) {
			return (new \DateTime())->setTimestamp((int) $value);
		}
		if(is_string($value) && trim($value) !== '') {
			try {
				return new \DateTime($value);
			} catch(\Exception $e) {
				return null;
			}
		}
		return null;
	}
}
