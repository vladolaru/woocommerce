<?php
class WC_Payments {
	public function start() {
		// Include core exceptions.
		include_once __DIR__ . '/exceptions/class-api-exception.php';
		$this->finish();
	}
}
