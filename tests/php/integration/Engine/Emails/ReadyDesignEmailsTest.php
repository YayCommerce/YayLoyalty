<?php
namespace YayTests\Integration\Engine\Emails;

use YayLoyalty\Engine\Emails\PointsEarnedEmail;
use YayLoyalty\Enums\LedgerSource;
use YayLoyalty\Enums\Status;
use YayLoyalty\Pro\Emails\BirthdayPointsEmail;

require_once __DIR__ . '/ReadyEmailTestCase.php';

/**
 * The two emails with a ready design, as WooCommerce sends them without YayMail.
 *
 * @group P-29
 */
final class ReadyDesignEmailsTest extends ReadyEmailTestCase {

    /** @var string */
    private $override = '';

    public function tear_down() {
        if ( '' !== $this->override ) {
            unlink( $this->override );
        }

        parent::tear_down();
    }

    /** @return array<string, array{0: string, 1: string}> Source, then the email's own sentence. */
    public static function earned(): array {
        return [
            'a sign-up' => [ LedgerSource::SIGNUP, 'for creating an account' ],
            'an order'  => [ LedgerSource::ORDER, 'You earned' ],
        ];
    }

    /** @dataProvider earned */
    public function test_points_earned_fills_every_section( string $source, string $sentence ) {
        $this->products( 3 );

        $html = $this->html( PointsEarnedEmail::ID, $source );

        foreach ( [ '+50<', 'Hi Anna,', $sentence, 'Your balance', '224 Points', 'Worth in rewards', '2.24', '224 / ', 'View your points', 'Spend your Points on something new', 'Product 1', 'Product 2', 'Product 3' ] as $text ) {
            $this->assertStringContainsStringIgnoringCase( $text, $html );
        }
    }

    public function test_points_earned_hides_what_it_cannot_show() {
        $this->discount( [], Status::PAUSED );

        $html = $this->html( PointsEarnedEmail::ID, LedgerSource::SIGNUP );

        foreach ( [ 'Worth in rewards', 'next reward', 'on something new', 'Shop new arrivals' ] as $text ) {
            $this->assertStringNotContainsStringIgnoringCase( $text, $html );
        }
        $this->assertStringContainsString( '224 Points', $html );
    }

    public function test_points_earned_never_offers_points_a_store_does_not_take() {
        $this->products( 3 );
        $this->discount( [], Status::PAUSED );

        $html = $this->html( PointsEarnedEmail::ID, LedgerSource::SIGNUP );

        $this->assertStringContainsString( 'Fresh picks for you', $html );
        $this->assertStringContainsString( 'Product 1', $html );
        $this->assertStringNotContainsString( 'redeem at checkout', $html );
        $this->assertStringNotContainsString( 'Spend your', $html );
    }

    public function test_text_starts_from_the_right_in_a_right_to_left_store() {
        $this->products( 3 );
        $html = $this->html( PointsEarnedEmail::ID, LedgerSource::SIGNUP );
        $this->assertMatchesRegularExpression( '/text-align:right;[^>]*>224 \/ /', $html );

        $GLOBALS['wp_locale']->text_direction = 'rtl';
        $html                                 = $this->html( PointsEarnedEmail::ID, LedgerSource::SIGNUP );
        $GLOBALS['wp_locale']->text_direction = 'ltr';
        $this->assertMatchesRegularExpression( '/text-align:left;[^>]*>224 \/ /', $html );
    }

    public function test_a_long_number_of_points_shrinks_to_fit_a_phone() {
        $this->assertStringContainsString( 'font-size:72px;line-height:92px;">+50<', $this->html( PointsEarnedEmail::ID, LedgerSource::SIGNUP ) );

        $email = $this->prepared( PointsEarnedEmail::ID, LedgerSource::SIGNUP, 1234567, 125000 );
        $this->assertStringContainsString( 'font-size:55px;line-height:92px;">+125,000<', $email->get_content_html() );
    }

    public function test_birthday_fills_every_section() {
        $this->products( 2, '15' );
        $this->products( 1 );

        $html = $this->html( BirthdayPointsEmail::ID, LedgerSource::BIRTHDAY );

        foreach ( [ '+50<', 'Hi Anna,', 'To celebrate your birthday', 'Current balance', '224 Points', 'Reward value', '2.24', 'Spend your points', 'The birthday edit', 'Buy both styles in one order.', 'Sale Product 1', 'Sale Product 2' ] as $text ) {
            $this->assertStringContainsStringIgnoringCase( $text, $html );
        }
        $this->assertStringNotContainsString( '>Product 1<', $html );
    }

    public function test_birthday_shows_no_products_while_none_is_on_sale() {
        $this->products( 2 );

        $html = $this->html( BirthdayPointsEmail::ID, LedgerSource::BIRTHDAY );

        foreach ( [ 'The birthday edit', 'in one order', 'Product 1' ] as $text ) {
            $this->assertStringNotContainsStringIgnoringCase( $text, $html );
        }
    }

    public function test_the_birthday_bonus_needs_two_products() {
        $this->products( 1, '15' );

        $html = $this->html( BirthdayPointsEmail::ID, LedgerSource::BIRTHDAY );

        $this->assertStringContainsString( 'Product 1', $html );
        $this->assertStringNotContainsString( 'in one order', $html );
    }

    public function test_birthday_hides_what_it_cannot_show() {
        $this->discount( [], Status::PAUSED );

        $html = $this->html( BirthdayPointsEmail::ID, LedgerSource::BIRTHDAY );

        foreach ( [ 'Reward value', 'The birthday edit', 'in one order' ] as $text ) {
            $this->assertStringNotContainsStringIgnoringCase( $text, $html );
        }
        $this->assertStringContainsString( '224 Points', $html );
    }

    /** @return array<string, array{0: string, 1: string}> Email id, then source. The ids are literal: WC_Email isn't loaded yet when PHPUnit reads this. */
    public static function emails(): array {
        return [
            'points earned' => [ 'yayloyalty_points_earned', LedgerSource::SIGNUP ],
            'birthday'      => [ 'yayloyalty_birthday_points', LedgerSource::BIRTHDAY ],
        ];
    }

    /** @dataProvider emails */
    public function test_a_theme_override_still_gets_its_variables( string $id, string $source ) {
        $email          = $this->prepared( $id, $source );
        $this->override = wp_tempnam( 'override' );
        file_put_contents( $this->override, '<?php echo "override:$greeting_text|$points|$balance_text|$cta_text";' );
        add_filter(
            'woocommerce_locate_template',
            function ( $template, $name ) use ( $email ) {
                return $name === $email->template_html ? $this->override : $template;
            },
            10,
            2
        );

        $this->assertMatchesRegularExpression( '/^override:Hi Anna,\|50\|224 Points\|.+$/', $email->get_content_html() );
    }

    /** @dataProvider emails */
    public function test_the_plain_text_email_stays_as_it_was( string $id, string $source ) {
        $this->products( 3 );

        $text = $this->prepared( $id, $source )->get_content_plain();

        $this->assertStringContainsString( 'Hi Anna,', $text );
        $this->assertStringContainsString( '224 Points', $text );
        foreach ( [ 'Product 1', 'next reward', '<table' ] as $new ) {
            $this->assertStringNotContainsString( $new, $text );
        }
    }

    private function html( string $id, string $source ): string {
        return $this->prepared( $id, $source )->get_content_html();
    }

    private function products( int $count, string $sale_price = '' ): void {
        for ( $i = 1; $i <= $count; $i++ ) {
            $product = new \WC_Product_Simple();
            $product->set_name( '' === $sale_price ? "Product $i" : "Sale Product $i" );
            $product->set_regular_price( '20' );
            $product->set_sale_price( $sale_price );
            $product->save();
        }
    }
}
