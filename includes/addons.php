<?php
/**
 * Add-on plugins: the API they build on and the list in Settings.
 *
 * Features that only some sites need live in separate plugins (CheckMate
 * Payments and others) that extend CheckMate through hooks. Each add-on:
 * - declares `Requires Plugins: checkmate-checkin` in its header;
 * - waits for the `chkm_loaded` action before it starts;
 * - calls chkm_register_addon() with the CheckMate version and API version it
 *   needs. When CheckMate is too old it stays switched off and a notice asks
 *   to update CheckMate instead of breaking the site.
 *
 * CHKM_API_VERSION goes up only when a hook in docs/ADDON-API.md is renamed,
 * removed or changes its arguments. Adding a hook keeps it the same.
 *
 * @package CheckMate
 */

defined( 'ABSPATH' ) || exit;

define( 'CHKM_API_VERSION', 1 );

add_action( 'plugins_loaded', 'chkm_fire_loaded', 5 );
/**
 * Tell add-ons CheckMate is loaded. Runs once every plugin's main file is in,
 * so an add-on that hooks `chkm_loaded` from its own main file always sees it.
 */
function chkm_fire_loaded() {
	/**
	 * CheckMate is loaded: every function and constant of its API exists.
	 *
	 * @param int $api CHKM_API_VERSION.
	 */
	do_action( 'chkm_loaded', CHKM_API_VERSION );
}

/**
 * Add-ons that called chkm_register_addon() on this request.
 *
 * @return array<string, array>
 */
function &chkm_addon_registry() {
	static $addons = array();
	return $addons;
}

/**
 * An add-on says it is here and what it needs. Returns whether it may start:
 * false when this CheckMate is older than it needs, or its API is another
 * major version. Call it from a `chkm_loaded` callback and start only on true.
 *
 * @param string $slug Plugin slug, e.g. checkmate-payments.
 * @param array  $args name, version, requires (CheckMate version), api (API version it was built for), file (main plugin file).
 * @return bool
 */
function chkm_register_addon( $slug, array $args ) {
	$slug  = sanitize_key( $slug );
	$addon = wp_parse_args(
		$args,
		array(
			'name'     => $slug,
			'version'  => '',
			'requires' => '',
			'api'      => CHKM_API_VERSION,
			'file'     => '',
		)
	);

	$addon['problem']  = chkm_addon_problem( (string) $addon['requires'], (int) $addon['api'], CHKM_VERSION, CHKM_API_VERSION );
	$registry          = &chkm_addon_registry();
	$registry[ $slug ] = $addon;
	return '' === $addon['problem'];
}

/**
 * Why an add-on can't run with this CheckMate, or '' when it can. Pure: no
 * WordPress calls, so it is unit-tested.
 *
 * @param string $requires   CheckMate version the add-on needs ('' for any).
 * @param int    $api        API version the add-on was built for.
 * @param string $core       This CheckMate's version.
 * @param int    $core_api   This CheckMate's API version.
 * @return string '' | core_too_old | api_too_old | api_too_new
 */
function chkm_addon_problem( $requires, $api, $core, $core_api ) {
	if ( '' !== $requires && version_compare( $core, $requires, '<' ) ) {
		return 'core_too_old';
	}
	if ( $api > $core_api ) {
		return 'api_too_old';
	}
	if ( $api < $core_api ) {
		return 'api_too_new';
	}
	return '';
}

/**
 * Whether an add-on registered and is running.
 *
 * @param string $slug Plugin slug.
 * @return bool
 */
function chkm_addon_active( $slug ) {
	$registry = chkm_addon_registry();
	return isset( $registry[ $slug ] ) && '' === $registry[ $slug ]['problem'];
}

/**
 * The add-ons CheckMate knows about, for the list in Settings. Add-ons not in
 * this list still work: they show in the list once installed.
 *
 * @return array<string, array{name: string, description: string, url: string}>
 */
function chkm_addon_catalog() {
	$catalog = array(
		'checkmate-payments' => array(
			'name'        => 'CheckMate Payments',
			'description' => __( 'Take payment when people register: Stripe, PayPal, Square, Authorize.net, Braintree, Mollie or Razorpay, or a Pay button that opens your Tithe.ly, Pushpay or other giving page. Staff tick Paid on each registration.', 'checkmate-checkin' ),
			'url'         => 'https://github.com/qrussell/checkmate-payments/releases/latest',
		),
	);
	/**
	 * Add-ons listed under Settings → Add-ons.
	 *
	 * @param array $catalog Slug => name, description, url (download page).
	 */
	return (array) apply_filters( 'chkm_addon_catalog', $catalog );
}

/**
 * Text for an add-on that can't run.
 *
 * @param array $addon Registered add-on.
 * @return string
 */
function chkm_addon_problem_text( array $addon ) {
	switch ( $addon['problem'] ) {
		case 'core_too_old':
			/* translators: 1: add-on name, 2: CheckMate version it needs */
			return sprintf( __( '%1$s needs CheckMate %2$s or later. Update CheckMate to use it.', 'checkmate-checkin' ), $addon['name'], $addon['requires'] );
		case 'api_too_old':
			/* translators: %s: add-on name */
			return sprintf( __( '%s needs a newer CheckMate. Update CheckMate to use it.', 'checkmate-checkin' ), $addon['name'] );
		case 'api_too_new':
			/* translators: %s: add-on name */
			return sprintf( __( '%s was made for an older CheckMate. Update the add-on to use it.', 'checkmate-checkin' ), $addon['name'] );
	}
	return '';
}

add_action( 'admin_notices', 'chkm_addon_notices' );
/** An admin notice for each add-on that can't run with this CheckMate. */
function chkm_addon_notices() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	foreach ( chkm_addon_registry() as $addon ) {
		if ( '' !== $addon['problem'] ) {
			printf( '<div class="notice notice-warning"><p>%s</p></div>', esc_html( chkm_addon_problem_text( $addon ) ) );
		}
	}
}

/** Settings section: every known or installed add-on and its state. */
function chkm_render_addons_section() {
	$registry = chkm_addon_registry();
	$catalog  = chkm_addon_catalog();
	foreach ( $registry as $slug => $addon ) {
		if ( ! isset( $catalog[ $slug ] ) ) {
			$catalog[ $slug ] = array(
				'name'        => $addon['name'],
				'description' => '',
				'url'         => '',
			);
		}
	}
	?>
	<h2 id="chkm-addons"><?php esc_html_e( 'Add-ons', 'checkmate-checkin' ); ?></h2>
	<p class="description"><?php esc_html_e( 'Extra features in separate plugins, so CheckMate stays small for sites that don\'t need them. Install an add-on like any plugin: it adds its settings here and its options to activities.', 'checkmate-checkin' ); ?></p>
	<table class="widefat striped chkm-addons">
		<thead><tr>
			<th><?php esc_html_e( 'Add-on', 'checkmate-checkin' ); ?></th>
			<th><?php esc_html_e( 'What it does', 'checkmate-checkin' ); ?></th>
			<th><?php esc_html_e( 'Status', 'checkmate-checkin' ); ?></th>
		</tr></thead>
		<tbody>
		<?php foreach ( $catalog as $slug => $item ) : ?>
			<tr>
				<td><strong><?php echo esc_html( $item['name'] ); ?></strong></td>
				<td><?php echo esc_html( $item['description'] ); ?></td>
				<td>
					<?php if ( isset( $registry[ $slug ] ) && '' === $registry[ $slug ]['problem'] ) : ?>
						<?php
						/* translators: %s: version */
						echo esc_html( sprintf( __( 'Active (version %s)', 'checkmate-checkin' ), $registry[ $slug ]['version'] ) );
						?>
					<?php elseif ( isset( $registry[ $slug ] ) ) : ?>
						<?php echo esc_html( chkm_addon_problem_text( $registry[ $slug ] ) ); ?>
					<?php elseif ( '' !== $item['url'] ) : ?>
						<a class="button" href="<?php echo esc_url( $item['url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Download', 'checkmate-checkin' ); ?></a>
					<?php else : ?>
						<?php esc_html_e( 'Not installed', 'checkmate-checkin' ); ?>
					<?php endif; ?>
				</td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<?php
}
