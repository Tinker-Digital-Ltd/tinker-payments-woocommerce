<?php

use PHPUnit\Framework\TestCase;

final class GatewayRefundTest extends TestCase {
	protected function tearDown(): void {
		unset( $GLOBALS['tinker_test_orders'] );
	}

	private function gateway( Tinker_Client $client ): WC_Gateway_Tinker {
		return new class( $client ) extends WC_Gateway_Tinker {
			public function __construct( private Tinker_Client $stub ) {
				parent::__construct();
			}

			public function get_client() {
				return $this->stub;
			}
		};
	}

	private function order( array $meta, int $refunds = 1 ): FakeOrder {
		$order                            = new FakeOrder( 7, $refunds );
		$order->meta                      = $meta;
		$GLOBALS['tinker_test_orders'][7] = $order;

		return $order;
	}

	public function test_uses_stored_payment_id_without_querying(): void {
		$order  = $this->order( array( '_tinker_payment_id' => 'pay_1' ) );
		$client = $this->createMock( Tinker_Client::class );
		$client->expects( $this->never() )->method( 'query_payment' );
		$client->expects( $this->once() )->method( 'refund_payment' )->with( 'pay_1', 40.0, 'why', 'wc-refund-7-1-40' )->willReturn(
			array(
				'id'       => 'rf_1',
				'status'   => 'pending',
				'replayed' => false,
			)
		);

		$this->assertTrue( $this->gateway( $client )->process_refund( 7, 40, 'why' ) );
		$this->assertCount( 1, $order->notes );
	}

	public function test_looks_up_and_stores_payment_id_by_reference(): void {
		$order  = $this->order(
			array(
				'_tinker_payment_reference' => 'REF-1',
				'_tinker_gateway'           => 'stripe',
			)
		);
		$client = $this->createMock( Tinker_Client::class );
		$client->expects( $this->once() )->method( 'query_payment' )->with( 'REF-1', 'stripe' )->willReturn( array( 'id' => 'pay_q' ) );
		$client->expects( $this->once() )->method( 'refund_payment' )->with( 'pay_q', null, '', 'wc-refund-7-1-' )->willReturn(
			array(
				'id'       => 'rf_2',
				'status'   => 'pending',
				'replayed' => false,
			)
		);

		$this->assertTrue( $this->gateway( $client )->process_refund( 7 ) );
		$this->assertSame( 'pay_q', $order->meta['_tinker_payment_id'] );
		$this->assertSame( 1, $order->saved );
	}

	public function test_lookup_failure_returns_error_without_refunding(): void {
		$this->order( array( '_tinker_payment_reference' => 'REF-1' ) );
		$client = $this->createMock( Tinker_Client::class );
		$client->method( 'query_payment' )->willReturn( new WP_Error( 'tinker_query_failed', 'x' ) );
		$client->expects( $this->never() )->method( 'refund_payment' );

		$result = $this->gateway( $client )->process_refund( 7, 5 );

		$this->assertSame( 'tinker_query_failed', $result->get_error_code() );
	}

	public function test_refund_failure_is_returned(): void {
		$this->order( array( '_tinker_payment_id' => 'pay_1' ) );
		$client = $this->createMock( Tinker_Client::class );
		$client->method( 'refund_payment' )->willReturn( new WP_Error( 'tinker_refund_failed', 'x' ) );

		$this->assertSame( 'tinker_refund_failed', $this->gateway( $client )->process_refund( 7, 5 )->get_error_code() );
	}

	public function test_invalid_order_returns_error(): void {
		$result = $this->gateway( $this->createMock( Tinker_Client::class ) )->process_refund( 99, 5 );

		$this->assertSame( 'tinker_refund_invalid_order', $result->get_error_code() );
	}
}
