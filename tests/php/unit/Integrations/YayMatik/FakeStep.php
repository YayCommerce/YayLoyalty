<?php
namespace YayTests\Unit\Integrations\YayMatik;

/** YayMatik's Step as the award action uses it; done(), skip() and fail() return what they were given. */
final class FakeStep {

	/** @var object|null */
	private $user;

	/** @var string */
	private $key;

	/** @var bool */
	private $is_test;

	public function __construct( ?object $user, string $key = '12.345', bool $is_test = false ) {
		$this->user    = $user;
		$this->key     = $key;
		$this->is_test = $is_test;
	}

	public function user() {
		return $this->user;
	}

	public function key(): string {
		return $this->key;
	}

	public function is_test(): bool {
		return $this->is_test;
	}

	public function done( array $outputs = [] ): array {
		return [ 'done', $outputs ];
	}

	public function skip( string $reason ): array {
		return [ 'skip', $reason ];
	}

	public function fail( string $reason ): array {
		return [ 'fail', $reason ];
	}
}
