<?php

use PHPUnit\Framework\TestCase;

final class Tinker_Client_Test extends TestCase {
	public function test_normalize_gateway_accepts_supported_values(): void {
		$logger = new Tinker_Logger();
		$client = new Tinker_Client( 'sandbox', 'pk', 'sk', $logger );

		$this->assertSame( 'mpesa', $client->normalize_gateway( 'mpesa' ) );
		$this->assertSame( 'paystack', $client->normalize_gateway( 'paystack' ) );
		$this->assertSame( 'stripe', $client->normalize_gateway( 'stripe' ) );
	}

	public function test_normalize_gateway_falls_back_to_paystack(): void {
		$logger = new Tinker_Logger();
		$client = new Tinker_Client( 'sandbox', 'pk', 'sk', $logger );

		$this->assertSame( 'paystack', $client->normalize_gateway( 'unknown' ) );
	}
}
