<?php
namespace YayTests\Unit\Pro\Services;

use YayLoyalty\Engine\Points\Context;
use YayLoyalty\Engine\Points\CustomerFacts;
use YayLoyalty\Pro\Services\ConditionsEvaluator;
use YayTests\Unit\TestCase;

/**
 * @group P-1
 */
final class ConditionsEvaluatorTest extends TestCase {

    /**
     * @return array<string, array{string, int, bool, bool}>
     */
    public function match_matrix(): array {
        return [
            'all, both hold' => [ 'all', 5, true, true ],
            'all, one holds' => [ 'all', 4, true, false ],
            'any, one holds' => [ 'any', 4, true, true ],
            'any, neither'   => [ 'any', 4, false, false ],
        ];
    }

    /**
     * Country US (billing) and order count >= 5, joined by `match`.
     *
     * @dataProvider match_matrix
     */
    public function test_the_match_joins_the_conditions( string $match_mode, int $orders, bool $is_us, bool $expected ) {
        $evaluator  = new ConditionsEvaluator();
        $ctx        = $this->context( $is_us ? 'US' : 'CA', 0.0, $orders );
        $conditions = [
            'match'      => $match_mode,
            'conditions' => [ $this->country_us(), $this->order_count( 5 ) ],
        ];

        $report = $evaluator->explain( $conditions, $ctx );

        $this->assertSame( $expected, $report['matched'] );
        $this->assertSame( $report['matched'], $evaluator->evaluate( $conditions, $ctx ) );
        $this->assertSame( $match_mode, $report['match'] );
        $this->assertCount( 2, $report['conditions'] );
    }

    public function test_a_flat_list_still_ands_every_condition() {
        $evaluator = new ConditionsEvaluator();
        $flat      = [ $this->country_us(), $this->order_count( 5 ) ];

        $this->assertFalse( $evaluator->evaluate( $flat, $this->context( 'US', 0.0, 4 ) ) );
        $this->assertTrue( $evaluator->evaluate( $flat, $this->context( 'US', 0.0, 5 ) ) );
        $this->assertSame( 'all', $evaluator->explain( $flat, $this->context( 'US', 0.0, 4 ) )['match'] );
    }

    /** @return array<string, array{0: string, 1: string, 2: bool}> */
    public function role_operators(): array {
        return [
            'is one of'         => [ 'in', 'wholesale_vip', true ],
            'is none of'        => [ 'not_in', 'wholesale_vip', false ],
            'is another'        => [ 'in', 'wholesale', false ],
            'is none of others' => [ 'not_in', 'wholesale', true ],
            'no Latin letters'  => [ 'in', 'оптовик', true ],
            'a dot'             => [ 'not_in', 'vip.gold', false ],
        ];
    }

    /**
     * @group P-56
     * @dataProvider role_operators
     */
    public function test_a_role_with_capitals_is_compared_with_its_stored_form( string $operator, string $role, bool $expected ) {
        $condition = [
            'type'     => 'user_role',
            'operator' => $operator,
            'value'    => [ $role ],
        ];

        $this->assertSame( $expected, ( new ConditionsEvaluator() )->evaluate( [ $condition ], $this->context( 'US', 0.0, 0, [ 'Wholesale_VIP', 'оптовик', 'VIP.gold' ] ) ) );
    }

    private function context( string $billing_country, float $spend, int $orders, array $roles = [ 'customer' ] ): Context {
        return new Context(
            7,
            '2026-11-13 00:00:00',
            'USD',
            1.0,
            [],
            0.0,
            0.0,
            [],
            $roles,
            99,
            null,
            [ Context::EXTRA_BILLING_COUNTRY => $billing_country ],
            new CustomerFacts( 0, $orders, [ 'USD' => $spend ] )
        );
    }

    private function country_us(): array {
        return [
            'type'     => 'country',
            'operator' => 'in',
            'value'    => [
                'countries' => [ 'US' ],
                'source'    => 'billing',
            ],
        ];
    }

    private function order_count( int $count ): array {
        return [
            'type'     => 'order_count',
            'operator' => 'gte',
            'value'    => $count,
        ];
    }
}
