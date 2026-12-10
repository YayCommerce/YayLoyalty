<?php
namespace YayLoyalty\Integrations\PageBuilders\Divi;

use YayLoyalty\Engine\Storefront\PlacementOptions;
use YayLoyalty\Integrations\PageBuilders\PlacementWidgets;
use YayLoyalty\Utils\Kses;

defined( 'ABSPATH' ) || exit;

/**
 * One placement as a Divi 4 module, its options as content fields.
 * Divi 4 has no module groups, so the name carries "YayLoyalty" to keep the four together in the module list.
 *
 * @since 1.1.0
 */
abstract class PlacementModule extends \ET_Builder_Module {

    /** The PlacementWidgets key this module prints. */
    public const PLACEMENT = '';

    public $vb_support = 'partial';

    public function init() {
        /* translators: %s: the placement's name, as "Points balance". */
        $this->name = sprintf( __( 'YayLoyalty %s', 'yayloyalty' ), PlacementWidgets::title( static::PLACEMENT ) );

        $this->settings_modal_toggles = [ 'general' => [ 'toggles' => [ 'main_content' => esc_html( PlacementWidgets::title( static::PLACEMENT ) ) ] ] ];
    }

    public function get_fields() {
        $fields = [];

        foreach ( PlacementOptions::controls( static::PLACEMENT ) as $name => $label ) {
            $fields[ $name ] = 'title' === $name
                ? [
                    'label'           => esc_html( $label ),
                    'type'            => 'text',
                    'option_category' => 'basic_option',
                    'toggle_slug'     => 'main_content',
                    'show_if'         => [ 'show_title' => 'on' ],
                ]
                : [
                    'label'           => esc_html( $label ),
                    'type'            => 'yes_no_button',
                    'option_category' => 'configuration',
                    'options'         => [
                        'on'  => esc_html__( 'Yes', 'yayloyalty' ),
                        'off' => esc_html__( 'No', 'yayloyalty' ),
                    ],
                    'default'         => 'on',
                    'toggle_slug'     => 'main_content',
                ];
        }

        return $fields;
    }

    /**
     * @param array  $attrs       Module attributes.
     * @param string $content     Module content.
     * @param string $render_slug The module's slug.
     */
    public function render( $attrs, $content, $render_slug ) {
        $html = PlacementWidgets::output( static::PLACEMENT, DiviModules::is_preview(), PlacementWidgets::options( static::PLACEMENT, (array) $this->props, 'off' ) );

        // Divi adds this wrapper (order class, CSS ID and class, spacing) itself only with full Visual Builder support.
        return '' === $html ? '' : $this->_render_module_wrapper( wp_kses( $html, Kses::storefront() ), $render_slug );
    }
}
