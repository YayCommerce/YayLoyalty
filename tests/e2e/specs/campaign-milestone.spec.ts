import { expect, test, wp } from '../fixtures/test';

const TRIGGERS = "'first_order','order_count','spend_milestone'";

/** A new customer, with a password so a spec can log in as them. */
function newCustomer(): { id: number; login: string } {
	const login = `e2e-milestone-${ Date.now() }-${ Math.floor( Math.random() * 1000 ) }`;
	const id = Number( wp( 'user', 'create', login, `${ login }@example.test`, '--role=customer', '--user_pass=password', '--porcelain' ) );

	return { id, login };
}

/** A completed order of one $60 product for the customer. */
function completedOrder( customer: number, product: string ): number {
	return Number(
		wp(
			'eval',
			`$o = wc_create_order( [ 'customer_id' => ${ customer } ] ); $o->add_product( wc_get_product( ${ product } ), 1 ); $o->calculate_totals();` +
				` $o->save(); $o->update_status( 'completed' ); echo $o->get_id();`
		)
	);
}

/** Refunds $amount off the order's one line and returns the refund id. */
function refund( order: number, amount: number ): number {
	return Number(
		wp(
			'eval',
			`$o = wc_get_order( ${ order } ); $item = key( $o->get_items() );` +
				` echo wc_create_refund( [ 'order_id' => ${ order }, 'amount' => ${ amount }, 'line_items' => [ $item => [ 'qty' => 0, 'refund_total' => ${ amount } ] ] ] )->get_id();`
		)
	);
}

/** The customer's milestone points by ledger type, e.g. { earn: 70, refund_earn: -40 }. */
function milestones( customer: number ): Record< string, number > {
	const rows = wp( 'db', 'query', `SELECT type, SUM(points) FROM wp_yayloyalty_ledger WHERE user_id = ${ customer } AND source = 'milestone' GROUP BY type`, '--skip-column-names' );
	const sums: Record< string, number > = {};

	for ( const line of rows.split( '\n' ).filter( Boolean ) ) {
		const [ type, points ] = line.split( '\t' );
		sums[ type ] = Number( points );
	}

	return sums;
}

test.describe( 'Milestone campaigns', { tag: [ '@P-13', '@flow-campaign-milestone' ] }, () => {
	test.describe.configure( { mode: 'serial' } );

	let product: string;

	test.beforeAll( () => {
		wp( 'db', 'query', `DELETE FROM wp_yayloyalty_campaigns WHERE trigger_type IN (${ TRIGGERS })` );
		wp( 'eval', 'YayLoyalty\\Helpers\\SettingsHelper::update_settings( [ "max_points_per_day" => null ] );' );
		product = wp(
			'eval',
			'$p = new WC_Product_Simple(); $p->set_name( "E2E milestone box" ); $p->set_regular_price( "60" ); $p->set_virtual( true ); $p->set_status( "publish" ); $p->save(); echo $p->get_id();'
		);
	} );

	test.afterAll( () => {
		wp( 'db', 'query', `DELETE FROM wp_yayloyalty_campaigns WHERE trigger_type IN (${ TRIGGERS })` );
		wp( 'post', 'delete', product, '--force' );
	} );

	test( 'the merchant creates each milestone campaign and its fields survive a reload', async ( { page } ) => {
		const create = async ( card: RegExp, fill: () => Promise< void >, check: () => Promise< void > ) => {
			await page.goto( '/wp-admin/admin.php?page=yayloyalty#/campaigns/new' );
			await page.getByRole( 'button', { name: card } ).click();
			await fill();
			await page.getByRole( 'button', { name: 'Save campaign' } ).click();
			await expect( page.getByText( 'Campaign created.' ) ).toBeVisible();
			await expect( page ).toHaveURL( /#\/campaigns\/\d+\/edit/ );
			await page.reload();
			await check();
		};

		await create(
			/First order/,
			async () => {
				await page.getByLabel( 'Award' ).fill( '30' );
				await page.getByLabel( 'Minimum order' ).fill( '50' );
			},
			async () => {
				await expect( page.getByLabel( 'Award' ) ).toHaveValue( /^30/ );
				await expect( page.getByLabel( 'Minimum order' ) ).toHaveValue( /^50/ );
			}
		);

		await create(
			/Order count reached/,
			async () => {
				await page.getByLabel( 'Award' ).fill( '20' );
				await page.getByLabel( 'Order number' ).fill( '2' );
				await page.getByLabel( 'Repeat every N orders' ).click();
			},
			async () => {
				await expect( page.getByLabel( 'Award' ) ).toHaveValue( /^20/ );
				await expect( page.getByLabel( 'Order number' ) ).toHaveValue( /^2/ );
				await expect( page.getByLabel( 'Repeat every N orders' ) ).toBeChecked();
			}
		);

		await create(
			/Spend milestone reached/,
			async () => {
				await page.getByLabel( 'Award' ).fill( '40' );
				await page.getByLabel( 'Spend amount' ).fill( '100' );
			},
			async () => {
				await expect( page.getByLabel( 'Award' ) ).toHaveValue( /^40/ );
				await expect( page.getByLabel( 'Spend amount' ) ).toHaveValue( /^100/ );
				await expect( page.getByLabel( 'Repeat every time' ) ).not.toBeChecked();
			}
		);
	} );

	test( 'orders pay each step once, and a refund takes back the spend step until it is deleted', () => {
		const { id: customer } = newCustomer();

		completedOrder( customer, product );
		expect( milestones( customer ) ).toEqual( { earn: 30 } );

		const second = completedOrder( customer, product );
		expect( milestones( customer ) ).toEqual( { earn: 90 } );

		// Re-completing pays nothing more.
		wp( 'eval', `$o = wc_get_order( ${ second } ); $o->update_status( 'processing' ); $o->update_status( 'completed' );` );
		expect( milestones( customer ).earn ).toBe( 90 );

		// $120 - $30 = $90 spent: under the $100 step.
		const refundId = refund( second, 30 );
		expect( milestones( customer ) ).toEqual( { earn: 90, refund_earn: -40 } );

		// As the order screen's delete refund does.
		wp( 'eval', `wc_get_order( ${ refundId } )->delete( true ); do_action( 'woocommerce_refund_deleted', ${ refundId }, ${ second } );` );
		expect( Object.values( milestones( customer ) ).reduce( ( a, b ) => a + b, 0 ) ).toBe( 90 );
	} );

	test( 'the shopper sees milestone bonus rows on My Points and the steps still ahead under Ways to earn', async ( { browser, baseURL } ) => {
		const { id: customer, login } = newCustomer();
		completedOrder( customer, product );

		const context = await browser.newContext( { baseURL } );
		const page = await context.newPage();
		await page.goto( '/wp-login.php' );
		await page.getByLabel( 'Username or Email Address' ).fill( login );
		await page.getByLabel( 'Password', { exact: true } ).fill( 'password' );
		await page.getByRole( 'button', { name: 'Log In' } ).click();

		await page.goto( '/my-account/my-points/' );
		await expect( page.locator( '.yayloyalty-account__table' ) ).toContainText( 'Milestone bonus' );

		await page.goto( '/shop/' );
		await page.getByRole( 'button', { name: /^Rewards/ } ).click();
		const panel = page.getByRole( 'dialog', { name: 'Rewards' } );
		await expect( panel ).toContainText( 'Place 2 orders' );
		// The shopper already has a completed order, so First order is behind them.
		await expect( panel ).not.toContainText( 'First order' );
		await expect( panel ).toContainText( 'Every 2 orders.' );
		await expect( panel ).toContainText( /Spend \$100/ );

		await context.close();
	} );
} );
