<?php
namespace YayMatik\Extension;

/** YayMatik's public class, as far as YayLoyalty asks it. Load it only in a separate process. */
final class YayMatik {

	/** @var string[] The triggers an active workflow uses. */
	public static $active = [];

	/** @var string[] The features a workflow sends now. */
	public static $replaced = [];

	public static function is_trigger_active( string $trigger_id ): bool {
		return in_array( $trigger_id, self::$active, true );
	}

	/** @var bool Whether is_replaced() throws. */
	public static $throws = false;

	public static function is_replaced( string $feature_id ): bool {
		if ( self::$throws ) {
			throw new \RuntimeException( 'YayMatik failed' );
		}

		return in_array( $feature_id, self::$replaced, true );
	}

	/** @var array[] The workflows each feature was handed to, by feature id. */
	public static $workflows = [];

	public static function handover( string $feature_id ): array {
		return [
			'replaced'  => self::is_replaced( $feature_id ),
			'workflows' => self::$workflows[ $feature_id ] ?? [],
		];
	}

	public static function upgrade_url( string $feature_id ): string {
		return 'https://example.test/upgrade/' . $feature_id;
	}
}
