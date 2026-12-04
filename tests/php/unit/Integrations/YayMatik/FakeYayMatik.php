<?php
namespace YayMatik\Extension;

/** YayMatik's public class, as far as the listeners ask it. Load it only in a separate process. */
final class YayMatik {

	/** @var string[] The triggers an active workflow uses. */
	public static $active = [];

	public static function is_trigger_active( string $trigger_id ): bool {
		return in_array( $trigger_id, self::$active, true );
	}
}
