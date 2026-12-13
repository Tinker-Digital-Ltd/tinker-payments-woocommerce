<?php

use PHPUnit\Framework\TestCase;
use Tinker\Api\TransactionManager;
use Tinker\Model\DTO\RefundRequest;
use Tinker\Model\RefundResult;
use Tinker\TinkerPayments;

final class TinkerClientTest extends TestCase {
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

	private function sdk_with( TransactionManager $transactions ): TinkerPayments {
		$sdk = $this->createMock( TinkerPayments::class );
		$sdk->method( 'transactions' )->willReturn( $transactions );

		return $sdk;
	}

	public function test_refund_payment_sends_request_with_idempotency_key(): void {
		$transactions = $this->createMock( TransactionManager::class );
		$transactions->expects( $this->once() )
			->method( 'refund' )
			->with(
				'pay_1',
				$this->callback(
					static fn( RefundRequest $r ) => array(
						'reason' => 'damaged',
						'amount' => 40.0,
					) === $r->toArray()
				),
				'key-1'
			)
			->willReturn(
				new RefundResult(
					array(
						'refund'   => array(
							'id'     => 'rf_1',
							'status' => 'pending',
						),
						'replayed' => true,
					)
				)
			);

		$result = ( new Tinker_Client( 'sandbox', 'pk', 'sk', new Tinker_Logger(), $this->sdk_with( $transactions ) ) )->refund_payment( 'pay_1', 40, 'damaged', 'key-1' );

		$this->assertSame(
			array(
				'id'       => 'rf_1',
				'status'   => 'pending',
				'replayed' => true,
			),
			$result
		);
	}

	public function test_refund_payment_defaults_reason_and_full_amount(): void {
		$transactions = $this->createMock( TransactionManager::class );
		$transactions->expects( $this->once() )
			->method( 'refund' )
			->with(
				'pay_1',
				$this->callback( static fn( RefundRequest $r ) => array( 'reason' => 'requested_by_customer' ) === $r->toArray() ),
				'key-2'
			)
			->willReturn( new RefundResult( array() ) );

		$result = ( new Tinker_Client( 'sandbox', 'pk', 'sk', new Tinker_Logger(), $this->sdk_with( $transactions ) ) )->refund_payment( 'pay_1', null, '', 'key-2' );

		$this->assertFalse( $result['replayed'] );
	}

	public function test_refund_payment_returns_wp_error_on_sdk_failure(): void {
		$transactions = $this->createMock( TransactionManager::class );
		$transactions->method( 'refund' )->willThrowException( new RuntimeException( 'boom' ) );

		$result = ( new Tinker_Client( 'sandbox', 'pk', 'sk', new Tinker_Logger(), $this->sdk_with( $transactions ) ) )->refund_payment( 'pay_1', 1, '', 'key-3' );

		$this->assertSame( 'tinker_refund_failed', $result->get_error_code() );
	}
}
