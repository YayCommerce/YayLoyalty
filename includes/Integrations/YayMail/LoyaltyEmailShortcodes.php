<?php
namespace YayLoyalty\Integrations\YayMail;

use YayLoyalty\Engine\Emails\EmailParts;
use YayLoyalty\Engine\Emails\LoyaltyEmail;
use YayLoyalty\Engine\Emails\ProductPicks;
use YayMail\Abstracts\BaseShortcode;
use YayMail\Models\ProductModel;
use YayMail\YayMailTemplate;

defined( 'ABSPATH' ) || exit;

/**
 * A loyalty email's YayMail shortcodes. Every value comes from the email's own template values
 * (LoyaltyEmail::get_template_values()), so the YayMail design and the WooCommerce template never
 * word or format a value differently. YayMail keeps shortcodes per email, so emails share the names.
 * Each subclass lists its shortcodes and uses YayMail's SingletonTrait itself.
 */
abstract class LoyaltyEmailShortcodes extends BaseShortcode {

    /** Shortcodes whose template value has another name, shared by every loyalty email. A subclass adds its own. */
    protected const VALUE_KEYS = [
        'customer_name' => 'greeting_name',
    ];

    /** Values that are already escaped HTML, shared by every loyalty email. A subclass adds its own. */
    protected const HTML_KEYS = [ 'balance_value', 'balance_value_text', 'greeting' ];

    /** @var array<string, mixed>|null */
    private $sample_values = null;

    /** The YayMail email these shortcodes belong to. */
    abstract protected function yaymail_email(): LoyaltyYayMailEmail;

    /**
     * Short Title Case labels, as YayMail's own shortcodes read in its editor menu. The value shortcodes render
     * '' while the discount reward is not live.
     *
     * @return array<string, string> Shortcode key (after the prefix) => editor label, besides customer_name and the button's.
     */
    abstract protected function descriptions(): array;

    /**
     * The pieces of the ready designs this email offers.
     *
     * @return array<string, string> EmailParts name => editor label.
     */
    protected function parts(): array {
        return [];
    }

    /** @return array<string, string> Every shortcode's editor description: the shared customer_name, the email's own, then the button's. */
    private function all_descriptions(): array {
        return [ 'customer_name' => __( 'Customer Name', 'yayloyalty' ) ] + $this->descriptions() + [
            'cta_text' => __( 'Button Text', 'yayloyalty' ),
            'cta_url'  => __( 'Button Link', 'yayloyalty' ),
        ];
    }

    /**
     * Editor labels for the shortcodes several loyalty emails share, in the order $keys gives, so each email
     * places them in its own list.
     *
     * @return array<string, string>
     */
    protected static function shared_descriptions( string ...$keys ): array {
        $labels = [
            'greeting'            => __( 'Greeting By First Name', 'yayloyalty' ),
            'points_label'        => __( 'Points Label', 'yayloyalty' ),
            'points_label_plural' => __( 'Points Label, Plural', 'yayloyalty' ),
            'balance'             => __( 'Balance', 'yayloyalty' ),
            'balance_points'      => __( 'Balance With Label', 'yayloyalty' ),
            'balance_value'       => __( 'Balance Value', 'yayloyalty' ),
            'balance_value_text'  => __( 'Balance Value Message', 'yayloyalty' ),
            'order_number'        => __( 'Order Number', 'yayloyalty' ),
        ];
        $picked = [];

        foreach ( $keys as $key ) {
            $picked[ $key ] = $labels[ $key ];
        }

        return $picked;
    }

    /** A shortcode's name: 'customer_name' → 'yaymail_yayloyalty_customer_name'. */
    private static function name( string $key ): string {
        return 'yaymail_yayloyalty_' . $key;
    }

    /**
     * A shortcode as written in a design: 'customer_name' → '[yaymail_yayloyalty_customer_name]'.
     *
     * @param array<string, string> $options A part's options that differ from EmailParts::options().
     */
    public static function tag( string $key, array $options = [] ): string {
        $attributes = '';

        // YayMail's editor fills only the attributes it finds written out.
        foreach ( $options + EmailParts::options( $key ) as $name => $value ) {
            $attributes .= ' ' . $name . '="' . esc_attr( $value ) . '"';
        }

        return '[' . self::name( $key ) . $attributes . ']';
    }

    public function get_shortcodes() {
        $shortcodes = [];

        foreach ( $this->all_descriptions() as $key => $description ) {
            $shortcodes[] = [
                'name'          => self::name( $key ),
                'description'   => $description,
                'group'         => $this->available_email_ids[0],
                'callback'      => [ $this, 'render' ],
                'callback_args' => [ 'yayloyalty_key' => $key ],
            ];
        }

        foreach ( $this->parts() as $part => $description ) {
            $shortcodes[] = [
                'name'          => self::name( $part ),
                'description'   => $description,
                'attributes'    => EmailParts::options( $part ),
                'group'         => $this->available_email_ids[0],
                'callback'      => [ $this, 'render_part' ],
                'callback_args' => [ 'yayloyalty_key' => $part ],
            ];
        }

        return $shortcodes;
    }

    /**
     * One part's output. YayMail's editor asks for it once with `is_placeholder` and swaps each [[option]] for the
     * attribute the design sets.
     *
     * @param array<string, mixed>        $data       YayMail's render data plus callback_args.
     * @param array<string, string>|string $attributes The shortcode's attributes; '' for none.
     */
    public function render_part( array $data, $attributes = [] ): string {
        $part    = (string) $data['yayloyalty_key'];
        $options = [];

        foreach ( EmailParts::options( $part ) as $name => $default ) {
            $value = is_array( $attributes ) ? (string) ( $attributes[ $name ] ?? $default ) : $default;

            if ( ! empty( $data['is_placeholder'] ) ) {
                $value = '[[' . $name . ']]';
            } elseif ( str_ends_with( $name, '_color' ) ) {
                $value = sanitize_hex_color( $value ) ? $value : $default;
            } elseif ( 'font' === $name ) {
                $value = (string) preg_replace( '/[^\w ,-]/', '', $value );
            }

            $options[ $name ] = $value;
        }

        $products = null;

        if ( in_array( $part, EmailParts::PRODUCT_TEXTS, true ) ) {
            if ( ! YayMailIntegration::has_products_block() ) {
                return '';
            }

            $template = $data['template'] ?? null;
            $block    = $template instanceof YayMailTemplate ? self::find_element( (array) $template->get_elements(), 'featured_products' ) : null;
            $products = null === $block ? null : self::block_products( $block['data'] ?? [] );

            // Without the block, or while it picks at random, nothing says which products to count. The editor renders a design before its block is stored.
            if ( 'bundle_points' === $part && ( null === $block ? empty( $data['is_placeholder'] ) : 'random' === ( $block['data']['sorted_by'] ?? '' ) ) ) {
                return '';
            }
        }

        return EmailParts::render( $part, $this->values( $data['render_data'] ?? [] ), $options, $products );
    }

    /**
     * The products a Featured Products element shows in a loyalty email. The newest and on-sale ones are ours:
     * YayMail's own queries also return hidden and sold-out products, miss variable products on sale, and return
     * full-price ones when nothing is on sale.
     *
     * @param array<string, mixed> $data The element's settings.
     * @return \WC_Product[]
     */
    public static function block_products( array $data ): array {
        $count = (int) ( $data['number_of_products'] ?? ProductModel::DEFAULT_LIMIT );
        $type  = $data['product_type'] ?? 'newest';

        if ( 'newest' === $type ) {
            return ProductPicks::newest( $count );
        }

        if ( 'on_sale' === $type ) {
            return ProductPicks::on_sale( $count );
        }

        $products = ProductModel::get_instance()->get_featured_products(
            [
                'number_of_products' => $count,
                'product_type'       => $type,
                'sorted_by'          => $data['sorted_by'] ?? 'none',
                'category_ids'       => array_column( $data['categories'] ?? [], 'id' ),
                'tag_ids'            => array_column( $data['tags'] ?? [], 'id' ),
                'product_ids'        => array_column( $data['products'] ?? [], 'id' ),
            ]
        );

        return array_filter( array_map( 'wc_get_product', array_column( $products, 'id' ) ) );
    }

    /** The first available element of a type, columns included, or null. */
    private static function find_element( array $elements, string $type ): ?array {
        foreach ( $elements as $element ) {
            if ( ( $element['type'] ?? '' ) === $type && ! empty( $element['available'] ) ) {
                return $element;
            }

            $nested = self::find_element( $element['children'] ?? [], $type );

            if ( null !== $nested ) {
                return $nested;
            }
        }

        return null;
    }

    /**
     * One shortcode's output, picked by the `yayloyalty_key` its callback_args added.
     *
     * @param array<string, mixed> $data YayMail's render data plus callback_args.
     */
    public function render( array $data ): string {
        $key       = (string) ( $data['yayloyalty_key'] ?? '' );
        $value_key = ( static::VALUE_KEYS + self::VALUE_KEYS )[ $key ] ?? $key;
        $values    = $this->values( $data['render_data'] ?? [] );

        if ( ! isset( $values[ $value_key ] ) || ! is_string( $values[ $value_key ] ) ) {
            return '';
        }

        if ( str_ends_with( $key, '_url' ) ) {
            return esc_url( $values[ $value_key ] );
        }

        return in_array( $key, array_merge( static::HTML_KEYS, self::HTML_KEYS ), true ) ? $values[ $value_key ] : esc_html( $values[ $value_key ] );
    }

    /**
     * The values of what is being sent, or of the sample for YayMail's editor, preview and
     * test send, which render with `is_sample` or an order of YayMail's own. An email's template
     * args may carry its own `order`, so only an order other than that one means a sample.
     *
     * @param mixed $render_data The body passes the WooCommerce template args and the subject passes the email; both include `email`.
     */
    private function values( $render_data ): array {
        $render_data = is_array( $render_data ) ? $render_data : [];
        $root_email  = $this->yaymail_email()->get_root_email();

        if ( ! $root_email instanceof LoyaltyEmail ) {
            return [];
        }

        $email  = $render_data['email'] ?? null;
        $values = $email instanceof LoyaltyEmail && $email->id === $root_email->id ? $email->get_template_values() : [];

        if ( ! empty( $render_data['is_sample'] ) || ( ! empty( $render_data['order'] ) && ( $values['order'] ?? null ) !== $render_data['order'] ) ) {
            return $this->sample_values( $root_email );
        }

        return $values;
    }

    private function sample_values( LoyaltyEmail $root_email ): array {
        if ( null === $this->sample_values ) {
            // A clone: the shared mailer instance may be mid-send.
            $sample = clone $root_email;
            $sample->prepare_preview();
            $this->sample_values = $sample->get_template_values();
        }

        return $this->sample_values;
    }
}
