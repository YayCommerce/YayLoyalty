<?php
namespace YayTests\Unit\Helpers;

use Brain\Monkey\Functions;
use YayLoyalty\Helpers\CssSanitizer;
use YayLoyalty\Helpers\DesignHelper;
use YayTests\Unit\TestCase;

/**
 * Merchant CSS must not load anything from another site or close its style tag, and keeps the rest as typed.
 *
 * @group P-15
 */
final class CssSanitizerTest extends TestCase {

    protected function set_up() {
        parent::set_up();
        Functions\when( 'home_url' )->justReturn( 'https://shop.test' );
        Functions\when( 'site_url' )->justReturn( 'https://wp.shop.test/wp' );
        Functions\when( 'wp_parse_url' )->alias( 'parse_url' );
    }

    public function test_drops_imports_and_outside_declarations_and_keeps_the_rest_as_typed() {
        $this->assertSame(
            ".a{color:red;}\n.b { margin : 0 }",
            CssSanitizer::clean( "@import url(x.css); .a{color:red;background:url(https://other.example/i.png)}\n.b { margin : 0 }" )
        );
    }

    /**
     * @dataProvider bypasses
     */
    public function test_removes_bypass_attempts( string $css ) {
        $this->assertSame( '.a{color:red;}', CssSanitizer::clean( $css ) );
    }

    public function bypasses(): array {
        return [
            'escaped url'          => [ '.a{color:red;background:u\72l(https://other.example/i.png)}' ],
            'escaped import'       => [ '\40import "https://other.example/x.css";.a{color:red;}' ],
            'escaped import in kw' => [ '@\69mport url(x.css);.a{color:red;}' ],
            'comment in url'       => [ '.a{color:red;background:ur/**/l(https://other.example/i.png)}' ],
            'uppercase'            => [ '.a{color:red;background:URL( "HTTPS://OTHER.EXAMPLE/i.png" )}' ],
            'scheme relative'      => [ '.a{color:red;background:url(//other.example/x.png)}' ],
            'backslash relative'   => [ '.a{color:red;background:url(/\\\\other.example/x.png)}' ],
            'scheme without slash' => [ '.a{color:red;background:url(http:other.example/x.png)}' ],
            'userinfo'             => [ '.a{color:red;background:url(https://shop.test@other.example/x.png)}' ],
            'look-alike host'      => [ '.a{color:red;background:url(https://shop.test.other.example/x.png)}' ],
            'image-set url'        => [ '.a{color:red;background:image-set(url(https://other.example/x.png) 1x)}' ],
            'image-set string'     => [ '.a{color:red;background:-webkit-image-set("https://other.example/x.png" 1x)}' ],
            'image string'         => [ '.a{color:red;background:image("https://other.example/x.png")}' ],
            'cross-fade string'    => [ '.a{color:red;background:cross-fade("https://other.example/x.png", url(a.png))}' ],
            'other scheme'         => [ '.a{color:red;background:url(javascript:alert(1))}' ],
            'escaped double quote' => [ '.a{color:red;background:url("//shop.test\\"@other.example/x")}' ],
            'escaped single quote' => [ ".a{color:red;background:url('//shop.test\\'@other.example/x')}" ],
            'escaped paren'        => [ '.a{color:red;background:url(//shop.test\\)@other.example/x)}' ],
            'hex escaped quote'    => [ '.a{color:red;background:url("//shop.test\\22 @other.example/x")}' ],
            'semicolon in url'     => [ '.a{color:red;background:url(https://other.example/a;b.png)}' ],
        ];
    }

    public function test_drops_an_outside_font_face_source() {
        $this->assertSame(
            '@font-face{font-family:x;}.a{color:red;}',
            CssSanitizer::clean( '@font-face{font-family:x;src:url(https://other.example/f.woff2)}.a{color:red;}' )
        );
    }

    public function test_removes_text_that_would_close_the_style_tag() {
        $this->assertSame( '>.a{color:red;}<script>alert(1)</script>', CssSanitizer::clean( '</STYLE>.a{color:red;}<script>alert(1)</script>' ) );
        $this->assertStringNotContainsStringIgnoringCase( '</style', CssSanitizer::clean( '<</style/style>' ) );
    }

    /**
     * @dataProvider kept
     */
    public function test_keeps_own_and_inline_files( string $css ) {
        $this->assertSame( $css, CssSanitizer::clean( $css ) );
    }

    public function kept(): array {
        return [
            'percent-encoded svg' => [ '.a{background:url("data:image/svg+xml,%3Csvg xmlns=%22http://www.w3.org/2000/svg%22/%3E")}' ],
            'base64 with ;'       => [ '.a{background:url(data:image/png;base64,iVBORw0KGgo=);color:red}' ],
            'root relative'       => [ '.a{background:url(/wp-content/x.png)}' ],
            'relative'            => [ '.a{background:url(images/x.png)}' ],
            'home url'            => [ '.a{background:url(https://shop.test/x.png)}' ],
            'site url host'       => [ '.a{background:url(//wp.shop.test/x.png)}' ],
            'percent width'       => [ '.yayloyalty-launcher{width:100%;bottom:96px}' ],
            'svg fragment'        => [ '.a{filter:url(#blur)}' ],
        ];
    }

    public function test_empty_css_stays_empty() {
        $this->assertSame( '', CssSanitizer::clean( '' ) );
    }

    public function test_css_stored_before_the_cleaner_comes_back_cleaned_without_a_save() {
        Functions\when( 'get_option' )->justReturn(
            [ 'custom_css' => [ 'custom_css' => '@import url(https://other.example/x.css);.a{color:red;}' ] ]
        );

        $this->assertSame( '.a{color:red;}', DesignHelper::get_design()['custom_css']['custom_css'] );
    }
}
