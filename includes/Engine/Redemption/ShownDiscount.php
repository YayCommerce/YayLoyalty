<?php
namespace YayLoyalty\Engine\Redemption;

use YayLoyalty\Engine\Rewards\Result;
use YayLoyalty\Utils\CurrencyRate;

defined( 'ABSPATH' ) || exit;

/**
 * The points discount a checkout page showed, as its order request sends it back: the points, and what they took off in
 * which currency.
 */
final class ShownDiscount {

    private int $points;

    private ?float $value;

    private function __construct( int $points, ?float $value ) {
        $this->points = $points;
        $this->value  = $value;
    }

    /**
     * What a page sends back for $quote, as from_request() reads it.
     *
     * @return array{points: int, value: string, currency: string}
     */
    public static function fields( Result $quote ): array {
        return [
            'points'   => $quote->get_points(),
            'value'    => wc_format_decimal( $quote->get_value(), wc_get_price_decimals() ),
            'currency' => $quote->get_currency() ?? CurrencyRate::current(),
        ];
    }

    /**
     * Null when the request doesn't say. The value is kept only in the currency this request charges in: a store can show
     * one currency and charge another, and the two can't be compared.
     *
     * @param mixed $raw Untrusted: { points, value, currency }.
     */
    public static function from_request( $raw ): ?self {
        if ( ! is_array( $raw ) || ! is_numeric( $raw['points'] ?? null ) ) {
            return null;
        }

        $is_comparable = is_numeric( $raw['value'] ?? null ) && CurrencyRate::current() === ( $raw['currency'] ?? null );

        return new self( absint( $raw['points'] ), $is_comparable ? (float) $raw['value'] : null );
    }

    public function get_points(): int {
        return $this->points;
    }

    /** What the points took off; null when that can't be compared with this request's money. */
    public function get_value(): ?float {
        return $this->value;
    }

    /** Whether the discount is now another one, in points or in money. */
    public function differs_from( int $points, float $value ): bool {
        $decimals = wc_get_price_decimals();

        return $this->points !== $points
            || ( null !== $this->value && wc_format_decimal( $this->value, $decimals ) !== wc_format_decimal( $value, $decimals ) );
    }
}
