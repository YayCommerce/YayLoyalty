<?php
namespace YayLoyalty\Integrations\PageBuilders\Bricks;

use Bricks\Element;
use YayLoyalty\Engine\Storefront\PlacementOptions;
use YayLoyalty\Engine\Storefront\Placements;
use YayLoyalty\Integrations\PageBuilders\PlacementWidgets;
use YayLoyalty\Utils\Kses;

defined( 'ABSPATH' ) || exit;

/**
 * One placement as a Bricks element, its options as controls.
 *
 * @since 1.1.0
 */
abstract class PlacementElement extends Element {

    /** The PlacementWidgets key this element prints. */
    public const PLACEMENT = '';

    public $category = Placements::BLOCK_CATEGORY;

    public function get_label() {
        return PlacementWidgets::title( static::PLACEMENT );
    }

    public function get_keywords() {
        return [ 'yayloyalty', 'loyalty', 'points', 'rewards' ];
    }

    public function set_controls() {
        foreach ( PlacementOptions::controls( static::PLACEMENT ) as $name => $label ) {
            // A select, not a checkbox: Bricks stores nothing for an unticked checkbox, as for an element saved before 1.1.1.
            $this->controls[ $name ] = 'title' === $name
                ? [
                    'tab'      => 'content',
                    'label'    => $label,
                    'type'     => 'text',
                    'required' => [ 'show_title', '!=', 'no' ],
                ]
                : [
                    'tab'         => 'content',
                    'label'       => $label,
                    'type'        => 'select',
                    'options'     => [
                        'yes' => __( 'Yes', 'yayloyalty' ),
                        'no'  => __( 'No', 'yayloyalty' ),
                    ],
                    'inline'      => true,
                    'placeholder' => __( 'Yes', 'yayloyalty' ),
                ];
        }
    }

    public function render() {
        $html = PlacementWidgets::output( static::PLACEMENT, bricks_is_builder() || bricks_is_builder_call(), (array) $this->settings );

        if ( '' === $html ) {
            return;
        }

        echo "<div {$this->render_attributes( '_root' )}>" . wp_kses( $html, Kses::storefront() ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Bricks escapes its own attributes.
    }
}
