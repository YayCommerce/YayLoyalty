<?php
namespace YayTests\Integration\Engine\Register;

use MO;
use Translation_Entry;
use WP_UnitTestCase;
use YayLoyalty\Engine\Register\ScriptName;

/**
 * The admin's script translations carry what wp.i18n needs to pick a plural form and a context.
 *
 * @group P-53
 */
final class ScriptTranslationsTest extends WP_UnitTestCase {

	private const RUSSIAN = 'nplurals=3; plural=(n%10==1 && n%100!=11 ? 0 : n%10>=2 && n%10<=4 && (n%100<12 || n%100>14) ? 1 : 2);';

	/** @var string[] */
	private $files = [];

	public function set_up() {
		parent::set_up();
		unload_textdomain( 'yayloyalty' );
	}

	public function tear_down() {
		unload_textdomain( 'yayloyalty' );
		array_map( 'unlink', $this->files );
		parent::tear_down();
	}

	/** @dataProvider plural_rules */
	public function test_the_plural_rule_and_every_form_are_sent( string $rule, array $forms ) {
		$this->given_translations(
			$rule,
			[
				[
					'singular'     => '%d error',
					'plural'       => '%d errors',
					'translations' => $forms,
				],
			]
		);

		$messages = $this->messages();

		$this->assertSame( $rule, $messages['']['plural_forms'] );
		$this->assertSame( $forms, $messages['%d error'] );
	}

	public function plural_rules(): array {
		return [
			'Vietnamese, one form' => [ 'nplurals=1; plural=0;', [ '%d lỗi' ] ],
			'Russian, three forms' => [ self::RUSSIAN, [ '%d ошибка', '%d ошибки', '%d ошибок' ] ],
		];
	}

	public function test_a_context_keeps_its_own_translation() {
		$this->given_translations(
			self::RUSSIAN,
			[
				[
					'singular'     => 'Open',
					'translations' => [ 'Открыть' ],
				],
				[
					'singular'     => 'Open',
					'context'      => 'order status',
					'translations' => [ 'Открыт' ],
				],
			]
		);

		$messages = $this->messages();

		$this->assertSame( [ 'Открыть' ], $messages['Open'] );
		$this->assertSame( [ 'Открыт' ], $messages[ "order status\4Open" ] );
	}

	/** @dataProvider unusable_rules */
	public function test_an_unusable_plural_rule_is_left_out( ?string $rule ) {
		$this->given_translations(
			$rule,
			[
				[
					'singular'     => 'Points',
					'translations' => [ 'Điểm' ],
				],
			]
		);

		$messages = $this->messages();

		$this->assertSame( [ 'domain' => 'messages' ], $messages[''] );
		$this->assertSame( [ 'Điểm' ], $messages['Points'] );
	}

	public function unusable_rules(): array {
		return [
			'no header'       => [ null ],
			'no plural part'  => [ 'nplurals=2;' ],
			'spaced plural'   => [ 'nplurals=2; plural = n != 1;' ],
			'unfilled header' => [ 'nplurals=INTEGER; plural=EXPRESSION;' ],
		];
	}

	public function test_without_a_translation_no_rule_and_no_text_is_sent() {
		$this->assertSame( [ '' => [ 'domain' => 'messages' ] ], $this->messages() );
	}

	public function test_another_handle_or_domain_is_left_alone() {
		$this->assertNull( apply_filters( 'pre_load_script_translations', null, false, 'another-script', 'yayloyalty' ) );
		$this->assertNull( apply_filters( 'pre_load_script_translations', null, false, ScriptName::PAGE_SETTINGS, 'another-domain' ) );
	}

	private function given_translations( ?string $rule, array $entries ): void {
		$mo = new MO();
		if ( null !== $rule ) {
			$mo->set_header( 'Plural-Forms', $rule );
		}
		foreach ( $entries as $entry ) {
			$mo->add_entry( new Translation_Entry( $entry ) );
		}

		$file          = wp_tempnam( 'yayloyalty' ) . '.mo';
		$this->files[] = $file;
		$this->files[] = substr( $file, 0, -3 );
		$mo->export_to_file( $file );

		$this->assertTrue( load_textdomain( 'yayloyalty', $file ) );
	}

	private function messages(): array {
		$json = apply_filters( 'pre_load_script_translations', null, false, ScriptName::PAGE_SETTINGS, 'yayloyalty' );

		return json_decode( $json, true )['locale_data']['messages'];
	}
}
