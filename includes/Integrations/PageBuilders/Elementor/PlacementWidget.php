<?php
namespace YayLoyalty\Integrations\PageBuilders\Elementor;

use Elementor\Controls_Manager;
use Elementor\Plugin;
use Elementor\Widget_Base;
use YayLoyalty\Engine\Storefront\PlacementOptions;
use YayLoyalty\Engine\Storefront\Placements;
use YayLoyalty\Integrations\PageBuilders\PlacementWidgets;
use YayLoyalty\Utils\Kses;

defined( 'ABSPATH' ) || exit;

/**
 * One placement as an Elementor widget, its options as controls.
 *
 * @since 1.1.0
 */
abstract class PlacementWidget extends Widget_Base {

    /** The PlacementWidgets key this widget prints. */
    abstract protected function placement(): string;

    public function get_name() {
        return 'yayloyalty-' . $this->placement();
    }

    public function get_title() {
        return PlacementWidgets::title( $this->placement() );
    }

    public function get_categories() {
        return [ Placements::BLOCK_CATEGORY ];
    }

    public function get_keywords() {
        return [ 'yayloyalty', 'loyalty', 'points', 'rewards' ];
    }

    protected function register_controls() {
        $this->start_controls_section( 'yayloyalty_options', [ 'label' => $this->get_title() ] );

        foreach ( PlacementOptions::controls( $this->placement() ) as $name => $label ) {
            $this->add_control(
                $name,
                'title' === $name
                    ? [
                        'label'       => $label,
                        'type'        => Controls_Manager::TEXT,
                        'label_block' => true,
                        'condition'   => [ 'show_title' => 'yes' ],
                    ]
                    : [
                        'label'        => $label,
                        'type'         => Controls_Manager::SWITCHER,
                        'return_value' => 'yes',
                        'default'      => 'yes',
                    ]
            );
        }

        $this->end_controls_section();
    }

    protected function render() {
        $plugin     = Plugin::$instance;
        $is_preview = $plugin->editor->is_edit_mode() || $plugin->preview->is_preview_mode();
        $options    = PlacementWidgets::options( $this->placement(), $this->get_settings_for_display(), '' );

        echo wp_kses( PlacementWidgets::output( $this->placement(), $is_preview, $options ), Kses::storefront() );
    }
}
