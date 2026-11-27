<?php

/**
 * COPYRIGHT NOTICE
 * Copyright (c) 2022 Neue Rituale GbR
 * @author NR <code@neuerituale.com>
 * @license MIT
 */

namespace ProcessWire;

/**
 * Collection of Action objects
 */
class Actions extends WireArray {

	public function isValidItem($item) {
		return $item instanceof Action;
	}

	public function makeBlankItem() {
		return $this->wire(new Action());
	}

	public function __toString() {
		$a = [];
		foreach($this as $item) $a[] = (string) $item;
		return implode("\n", $a);
	}
}
