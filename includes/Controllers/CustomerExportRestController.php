<?php
namespace YayLoyalty\Controllers;

use YayLoyalty\Access\Capabilities;
use YayLoyalty\Controllers\Schemas\CustomerRouteArgs;
use YayLoyalty\Repositories\CustomerMetaRepository;
use YayLoyalty\Repositories\CustomerRepository;

defined( 'ABSPATH' ) || exit;

/**
 * The Customers CSV export's two reads: every matching user id at once, then the list rows for up to
 * MAX_ROWS of them. Paging the live list instead would repeat or skip a customer whose balance changes midway.
 */
final class CustomerExportRestController extends AbstractRestController {

    /** Rows one request may ask for. */
    private const MAX_ROWS = 1000;

    /** @var CustomerRepository */
    private $customers;

    /** @var CustomerMetaRepository */
    private $meta;

    public function __construct( CustomerRepository $customers, CustomerMetaRepository $meta ) {
        $this->customers = $customers;
        $this->meta      = $meta;
    }

    /** A sub-route of /customers, not a resource of its own. */
    public function get_rest_base(): string {
        return 'customers';
    }

    public function register_routes(): void {
        $params = $this->get_collection_params();
        unset( $params['page'], $params['per_page'] );

        register_rest_route(
            self::REST_NAMESPACE,
            '/customers/export',
            [
                [
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => fn( $request ) => $this->exec_read( [ $this, 'ids' ], $request ),
                    'permission_callback' => $this->requires( Capabilities::VIEW ),
                    'args'                => array_merge( $params, CustomerListFormatter::filter_params(), CustomerRouteArgs::list_sort() ),
                ],
                // POST despite being a read: 1,000 ids don't fit in a URL.
                [
                    'methods'             => \WP_REST_Server::CREATABLE,
                    'callback'            => fn( $request ) => $this->exec_read( [ $this, 'rows' ], $request ),
                    'permission_callback' => $this->requires( Capabilities::VIEW ),
                    'args'                => [
                        'user_ids' => [
                            'description' => __( 'The customers to return, in the order to return them.', 'yayloyalty' ),
                            'type'        => 'array',
                            'items'       => [ 'type' => 'integer' ],
                            'maxItems'    => self::MAX_ROWS,
                            'required'    => true,
                        ],
                    ],
                ],
            ]
        );
    }

    /** @return array{user_ids: int[]} */
    public function ids( \WP_REST_Request $request ): array {
        // $wpdb holds about 0.5 KB per id: 128 MB runs out near 200,000 customers, WordPress's admin limit of 256 MB past 400,000.
        wp_raise_memory_limit( 'admin' );

        return [
            'user_ids' => $this->customers->list_ids(
                CustomerRowFilters::to_criteria( CustomerRowFilters::from_request( $request ) ),
                CustomerListFormatter::order_from_request( $request )
            ),
        ];
    }

    /** @return array{rows: array<int, array<string, mixed>>} */
    public function rows( \WP_REST_Request $request ): array {
        return [
            'rows' => array_map(
                fn( $row ) => CustomerListFormatter::format_row( $row, $this->meta ),
                $this->customers->list_rows( array_map( 'intval', (array) $request['user_ids'] ) )
            ),
        ];
    }

    /**
     * An empty item schema: this returns export data, not a resource, so nothing here is mass-assignable.
     *
     * @return array<string, mixed>
     */
    protected function define_item_schema(): array {
        return [
            '$schema'    => 'http://json-schema.org/draft-04/schema#',
            'title'      => 'yayloyalty_customer_export',
            'type'       => 'object',
            'properties' => [],
        ];
    }
}
