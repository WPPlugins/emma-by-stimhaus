<?php
/**
 * Plugin Name:       Emma AI Receptionist & Chat – Answering Service for Phone, Messaging & Website
 * Plugin URI:        https://stimhaus.ai/en
 * Description:       Adds Emma, your business's AI assistant, to your website. She answers your visitors in their language, on your site and on WhatsApp.
 * Version:           1.3.0
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            Stimhaus
 * Author URI:        https://stimhaus.ai
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       emma-by-stimhaus
 */

// Connecteur WordPress V1 (28/10/2026) : pose seulement la bulle existante https://stimhaus.ai/emma.js
// avec data-site / data-name, exactement comme le code donné par Emma (server/reseau/emmaOnlyRoutes.ts buildEmbedSnippet).
// Aucun appel serveur depuis l'admin WordPress ; la bulle n'est chargée qu'une fois le code collé par le commerçant.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'EMMA_BY_STIMHAUS_VERSION', '1.3.0' );
define( 'EMMA_BY_STIMHAUS_OPTION', 'emma_by_stimhaus' );
define( 'EMMA_BY_STIMHAUS_SCRIPT', 'https://stimhaus.ai/emma.js' );
define( 'EMMA_BY_STIMHAUS_SIGNUP', 'https://stimhaus.ai/en' );
define( 'EMMA_BY_STIMHAUS_PENDING_OPTION', 'emma_by_stimhaus_pending' );
define( 'EMMA_BY_STIMHAUS_WA', 'https://wa.me/41225394969' );
define( 'EMMA_BY_STIMHAUS_TOKEN_TTL', 7 * DAY_IN_SECONDS );
if ( ! defined( 'EMMA_BY_STIMHAUS_API' ) ) {
	define( 'EMMA_BY_STIMHAUS_API', 'https://stimhaus.ch/api/reseau/emma-only' );
}

/**
 * Saved settings: site number (int, 0 = not set) and business name.
 */
function emma_by_stimhaus_get_settings() {
	$saved = get_option( EMMA_BY_STIMHAUS_OPTION, array() );
	if ( ! is_array( $saved ) ) {
		$saved = array();
	}
	return array(
		'site' => isset( $saved['site'] ) ? absint( $saved['site'] ) : 0,
		'name' => isset( $saved['name'] ) ? (string) $saved['name'] : '',
	);
}

/**
 * Reads the Emma code pasted by the owner: the whole <script …> line, or only the site number.
 * Returns array( 'site' => int, 'name' => string ) or null if no valid site number is found.
 */
function emma_by_stimhaus_parse_code( $raw ) {
	$raw = trim( (string) $raw );
	if ( '' === $raw ) {
		return null;
	}
	$site = 0;
	$name = '';
	if ( preg_match( '/^\d{1,9}$/', $raw ) ) {
		$site = (int) $raw;
	} elseif ( preg_match( '/data-site\s*=\s*["\']?(\d{1,9})/i', $raw, $m ) ) {
		$site = (int) $m[1];
		if ( preg_match( '/data-name\s*=\s*"([^"]*)"/i', $raw, $n ) || preg_match( "/data-name\s*=\s*'([^']*)'/i", $raw, $n ) ) {
			$name = $n[1];
		}
	}
	if ( $site < 1 ) {
		return null;
	}
	$name = sanitize_text_field( $name );
	$name = trim( str_replace( array( '"', '<', '>' ), array( "'", '', '' ), $name ) );
	if ( function_exists( 'mb_substr' ) ) {
		$name = mb_substr( $name, 0, 80 );
	} else {
		$name = substr( $name, 0, 80 );
	}
	return array(
		'site' => $site,
		'name' => $name,
	);
}

/**
 * Settings API: one field « Your Emma code ».
 */
function emma_by_stimhaus_register_settings() {
	register_setting(
		'emma_by_stimhaus',
		EMMA_BY_STIMHAUS_OPTION,
		array(
			'type'              => 'array',
			'sanitize_callback' => 'emma_by_stimhaus_sanitize',
			'default'           => array(),
		)
	);
}
add_action( 'admin_init', 'emma_by_stimhaus_register_settings' );

/**
 * The form posts a single text field « code »; we keep only the site number and the name.
 */
function emma_by_stimhaus_sanitize( $input ) {
	$current = emma_by_stimhaus_get_settings();
	// Déjà nettoyé (WordPress repasse la valeur une 2e fois quand l'option est créée) : on la garde telle quelle.
	if ( is_array( $input ) && ! array_key_exists( 'code', $input ) && array_key_exists( 'site', $input ) ) {
		$site = absint( $input['site'] );
		return $site > 0 ? array(
			'site' => $site,
			'name' => isset( $input['name'] ) ? sanitize_text_field( (string) $input['name'] ) : '',
		) : array();
	}
	if ( ! is_array( $input ) || ! array_key_exists( 'code', $input ) ) {
		return $current;
	}
	if ( isset( $input['remove'] ) && '1' === (string) $input['remove'] ) {
		return array();
	}
	$code = wp_unslash( $input['code'] );
	if ( '' === trim( (string) $code ) ) {
		return array();
	}
	$parsed = emma_by_stimhaus_parse_code( $code );
	if ( null === $parsed ) {
		add_settings_error(
			EMMA_BY_STIMHAUS_OPTION,
			'emma_by_stimhaus_invalid',
			esc_html__( 'This code was not recognized. Paste the whole line Emma sent you on WhatsApp (the one that contains data-site), or only your site number.', 'emma-by-stimhaus' ),
			'error'
		);
		return $current;
	}
	if ( '' === $parsed['name'] && $parsed['site'] === $current['site'] ) {
		$parsed['name'] = $current['name'];
	}
	add_settings_error(
		EMMA_BY_STIMHAUS_OPTION,
		'emma_by_stimhaus_saved',
		esc_html__( 'Saved. Emma now appears on your website. If your site uses a cache plugin and you do not see her yet, clear the cache.', 'emma-by-stimhaus' ),
		'success'
	);
	return $parsed;
}


/**
 * 1.2.0 — After the Emma code is saved, changed or removed (Check, Save, Remove), clears the page cache of the common cache plugins so the bubble
 * shows up (or disappears) right away. Only functions that exist are called; no request is made; nothing else changes.
 */
function emma_by_stimhaus_flush_caches() {
	if ( function_exists( 'wp_cache_clear_cache' ) ) { // WP Super Cache
		wp_cache_clear_cache();
	}
	if ( function_exists( 'rocket_clean_domain' ) ) { // WP Rocket
		rocket_clean_domain();
	}
	if ( function_exists( 'w3tc_flush_all' ) ) { // W3 Total Cache
		w3tc_flush_all();
	}
	if ( function_exists( 'wpfc_clear_all_cache' ) ) { // WP Fastest Cache
		wpfc_clear_all_cache( true );
	}
	if ( function_exists( 'sg_cachepress_purge_cache' ) ) { // SiteGround Optimizer
		sg_cachepress_purge_cache();
	}
	if ( class_exists( 'autoptimizeCache' ) && method_exists( 'autoptimizeCache', 'clearall' ) ) { // Autoptimize
		autoptimizeCache::clearall();
	}
	do_action( 'litespeed_purge_all' ); // LiteSpeed Cache (nothing happens when the plugin is absent)
	do_action( 'cache_enabler_clear_complete_cache' ); // Cache Enabler (nothing happens when absent)
	if ( function_exists( 'wp_cache_flush' ) ) { // WordPress object cache
		wp_cache_flush();
	}
}
add_action( 'add_option_' . EMMA_BY_STIMHAUS_OPTION, 'emma_by_stimhaus_flush_caches' );
add_action( 'update_option_' . EMMA_BY_STIMHAUS_OPTION, 'emma_by_stimhaus_flush_caches' );
add_action( 'delete_option_' . EMMA_BY_STIMHAUS_OPTION, 'emma_by_stimhaus_flush_caches' );

/**
 * 1.1.0 — One-click activation. The plugin creates a random token, puts it in the pre-filled WhatsApp message, and, when the owner clicks
 * « Check », asks the Stimhaus server for the Emma code bound to that token. No request is made at install, activation or on page load.
 */
function emma_by_stimhaus_settings_url() {
	return admin_url( 'options-general.php?page=emma-by-stimhaus' );
}

/**
 * Admin language for the pre-filled WhatsApp message: fr / en / de, otherwise en.
 */
function emma_by_stimhaus_admin_lang() {
	$lang = strtolower( substr( (string) get_user_locale(), 0, 2 ) );
	return in_array( $lang, array( 'fr', 'en', 'de' ), true ) ? $lang : 'en';
}

/**
 * Pending activation token: array( 'token' => string, 'created' => int ) or null when none / expired / malformed.
 */
function emma_by_stimhaus_get_pending() {
	$saved = get_option( EMMA_BY_STIMHAUS_PENDING_OPTION, array() );
	if ( ! is_array( $saved ) || empty( $saved['token'] ) || empty( $saved['created'] ) ) {
		return null;
	}
	$token   = (string) $saved['token'];
	$created = (int) $saved['created'];
	if ( ! preg_match( '/^[A-Za-z0-9]{32}$/', $token ) || $created + EMMA_BY_STIMHAUS_TOKEN_TTL < time() ) {
		return null;
	}
	return array(
		'token'   => $token,
		'created' => $created,
	);
}

/**
 * Creates a new random token (32 letters and digits) and stores it (not autoloaded).
 */
function emma_by_stimhaus_new_pending() {
	$pending = array(
		'token'   => wp_generate_password( 32, false, false ),
		'created' => time(),
	);
	update_option( EMMA_BY_STIMHAUS_PENDING_OPTION, $pending, false );
	return $pending;
}

/**
 * WhatsApp link with the pre-filled message (same text as stimhaus.ai/bulle) and the token. Nothing else is in the URL.
 */
function emma_by_stimhaus_whatsapp_url( $token ) {
	$texts = array(
		'fr' => "Bonjour Emma ! J'ai déjà un site pour mon commerce [SITE-EXISTANT] [LANG:fr]",
		'en' => 'Hello Emma! I already have a website for my business [SITE-EXISTANT] [LANG:en]',
		'de' => 'Hallo Emma! Ich habe schon eine Website für mein Geschäft [SITE-EXISTANT] [LANG:de]',
	);
	$text = $texts[ emma_by_stimhaus_admin_lang() ] . ' [WP:' . $token . ']';
	return EMMA_BY_STIMHAUS_WA . '?text=' . rawurlencode( $text );
}

/**
 * « Get a new link » (admin-post, nonce + capability): replaces the pending token.
 */
function emma_by_stimhaus_handle_new_link() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'emma-by-stimhaus' ) );
	}
	check_admin_referer( 'emma_by_stimhaus_new_link' );
	emma_by_stimhaus_new_pending();
	wp_safe_redirect( add_query_arg( 'emma_check', 'new', emma_by_stimhaus_settings_url() ) );
	exit;
}
add_action( 'admin_post_emma_by_stimhaus_new_link', 'emma_by_stimhaus_handle_new_link' );

/**
 * The ONLY request to the Stimhaus server made by the plugin itself: sends the pending token (POST, JSON body) and saves the Emma code
 * when the activation is complete. Called by the « Check » button and, since 1.3.0, by the « connect » ability; the caller checks the rights.
 * Returns 'ready', 'pending', 'expired' or 'error'.
 */
function emma_by_stimhaus_run_check() {
	$result  = 'error';
	$pending = emma_by_stimhaus_get_pending();
	if ( null === $pending ) {
		$result = 'expired';
	} else {
		$response = wp_remote_post(
			EMMA_BY_STIMHAUS_API . '/wp/code',
			array(
				'timeout'    => 8,
				'headers'    => array(
					'Content-Type' => 'application/json',
					'Accept'       => 'application/json',
				),
				'body'       => wp_json_encode( array( 'token' => $pending['token'] ) ),
				'user-agent' => 'Emma by Stimhaus/' . EMMA_BY_STIMHAUS_VERSION,
			)
		);
		if ( ! is_wp_error( $response ) ) {
			$code = (int) wp_remote_retrieve_response_code( $response );
			$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
			if ( ! is_array( $data ) ) {
				$data = array();
			}
			if ( 200 === $code && ! empty( $data['ok'] ) && isset( $data['site'] ) && absint( $data['site'] ) > 0 ) {
				$parsed = emma_by_stimhaus_parse_code( '<script data-site="' . absint( $data['site'] ) . '" data-name="' . str_replace( '"', "'", (string) ( isset( $data['name'] ) ? $data['name'] : '' ) ) . '"></script>' );
				if ( null !== $parsed ) {
					update_option( EMMA_BY_STIMHAUS_OPTION, $parsed );
					delete_option( EMMA_BY_STIMHAUS_PENDING_OPTION );
					$result = 'ready';
				}
			} elseif ( 202 === $code ) {
				$result = 'pending';
			} elseif ( 404 === $code ) {
				$result = 'expired';
			}
		}
	}
	return $result;
}

/**
 * « Check » (admin-post, nonce + capability): runs the request above, then shows the result on the settings page.
 */
function emma_by_stimhaus_handle_check() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'emma-by-stimhaus' ) );
	}
	check_admin_referer( 'emma_by_stimhaus_check' );
	$result = emma_by_stimhaus_run_check();
	wp_safe_redirect( add_query_arg( 'emma_check', $result, emma_by_stimhaus_settings_url() ) );
	exit;
}
add_action( 'admin_post_emma_by_stimhaus_check', 'emma_by_stimhaus_handle_check' );

/**
 * Notice after « Check » / « Get a new link » (read-only flag in the URL; each message says what to do next).
 */
function emma_by_stimhaus_render_check_notice() {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only flag set by our own redirects, no action is taken.
	$flag = isset( $_GET['emma_check'] ) ? sanitize_key( wp_unslash( $_GET['emma_check'] ) ) : '';
	if ( '' === $flag ) {
		return;
	}
	$messages = array(
		'ready'   => array( 'notice-success', __( 'Saved. Emma now appears on your website. If your site uses a cache plugin and you do not see her yet, clear the cache.', 'emma-by-stimhaus' ) ),
		'pending' => array( 'notice-info', __( 'Emma has not finished the activation with you on WhatsApp yet. Answer her there, then come back and click Check.', 'emma-by-stimhaus' ) ),
		'expired' => array( 'notice-warning', __( 'This activation link has expired or was already used. Click “Activate Emma on WhatsApp” to get a new one, or paste the code Emma sent you.', 'emma-by-stimhaus' ) ),
		'error'   => array( 'notice-error', __( 'Stimhaus could not be reached right now. Try again in a moment, or paste the code Emma sent you on WhatsApp.', 'emma-by-stimhaus' ) ),
		'new'     => array( 'notice-info', __( 'New activation link ready. Click “Activate Emma on WhatsApp”.', 'emma-by-stimhaus' ) ),
	);
	if ( ! isset( $messages[ $flag ] ) ) {
		return;
	}
	echo '<div class="notice ' . esc_attr( $messages[ $flag ][0] ) . ' is-dismissible"><p>' . esc_html( $messages[ $flag ][1] ) . '</p></div>';
}

/**
 * Admin page: Settings → Emma AI Receptionist (1.3.0: same name as the plugin listing; before: « Emma by Stimhaus »).
 */
function emma_by_stimhaus_add_menu() {
	add_options_page(
		__( 'Emma AI Receptionist', 'emma-by-stimhaus' ),
		__( 'Emma AI Receptionist', 'emma-by-stimhaus' ),
		'manage_options',
		'emma-by-stimhaus',
		'emma_by_stimhaus_render_page'
	);
}
add_action( 'admin_menu', 'emma_by_stimhaus_add_menu' );

function emma_by_stimhaus_render_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$settings = emma_by_stimhaus_get_settings();
	$active   = $settings['site'] > 0;
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Emma AI Receptionist', 'emma-by-stimhaus' ); ?></h1>
		<?php // Les messages (enregistré / code non reconnu) sont affichés par WordPress lui-même sur les pages Réglages. ?>
		<?php emma_by_stimhaus_render_check_notice(); ?>

		<?php if ( $active ) : ?>
			<p><strong><?php esc_html_e( 'Emma is answering on your website.', 'emma-by-stimhaus' ); ?></strong>
			<?php
			/* translators: %d: Emma site number. */
			echo esc_html( sprintf( __( 'Site number: %d', 'emma-by-stimhaus' ), $settings['site'] ) );
			?>
			</p>
			<?php // 1.3.0 — trois boutons (simples liens, aucune requête) : tableau de bord, Emma sur WhatsApp, passer au Pro. ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><a class="button button-primary" href="<?php echo esc_url( emma_by_stimhaus_dashboard_url() ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open my dashboard', 'emma-by-stimhaus' ); ?></a></th>
					<td><?php esc_html_e( 'Read your conversations and reply yourself.', 'emma-by-stimhaus' ); ?></td>
				</tr>
				<tr>
					<th scope="row"><a class="button" href="<?php echo esc_url( EMMA_BY_STIMHAUS_WA ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Talk to Emma on WhatsApp', 'emma-by-stimhaus' ); ?></a></th>
					<td><?php esc_html_e( 'Change your hours, prices or services.', 'emma-by-stimhaus' ); ?></td>
				</tr>
				<tr>
					<th scope="row"><a class="button" href="<?php echo esc_url( emma_by_stimhaus_dashboard_url( 'pro' ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Go Pro', 'emma-by-stimhaus' ); ?></a></th>
					<td><?php esc_html_e( 'Your own WhatsApp number, and Emma takes your bookings.', 'emma-by-stimhaus' ); ?></td>
				</tr>
			</table>
		<?php else : ?>
			<p><?php esc_html_e( 'Emma answers your visitors in their language, on your website and on WhatsApp.', 'emma-by-stimhaus' ); ?></p>
			<?php
			$pending = emma_by_stimhaus_get_pending();
			if ( null === $pending ) {
				$pending = emma_by_stimhaus_new_pending();
			}
			?>
			<h2><?php esc_html_e( 'Activate Emma in one click', 'emma-by-stimhaus' ); ?></h2>
			<ol>
				<li>
					<a class="button button-primary" href="<?php echo esc_url( emma_by_stimhaus_whatsapp_url( $pending['token'] ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Activate Emma on WhatsApp', 'emma-by-stimhaus' ); ?></a>
					<?php esc_html_e( 'WhatsApp opens with a message ready to send. Emma asks a few short questions (business name, city, e-mail, website) and shows you what she will tell your visitors. About 2 minutes.', 'emma-by-stimhaus' ); ?>
				</li>
				<li>
					<?php esc_html_e( 'Once you have confirmed with Emma on WhatsApp, come back here and click Check.', 'emma-by-stimhaus' ); ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
						<input type="hidden" name="action" value="emma_by_stimhaus_check" />
						<?php wp_nonce_field( 'emma_by_stimhaus_check' ); ?>
						<?php submit_button( __( 'Check', 'emma-by-stimhaus' ), 'secondary', 'submit', false ); ?>
					</form>
				</li>
			</ol>
			<p class="description">
				<?php esc_html_e( 'The activation link contains a random token created by this plugin (valid 7 days, used once, no personal data). Clicking Check sends this token to Stimhaus to fetch your Emma code. Nothing is sent otherwise.', 'emma-by-stimhaus' ); ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
					<input type="hidden" name="action" value="emma_by_stimhaus_new_link" />
					<?php wp_nonce_field( 'emma_by_stimhaus_new_link' ); ?>
					<button type="submit" class="button-link"><?php esc_html_e( 'Get a new link', 'emma-by-stimhaus' ); ?></button>
				</form>
			</p>
			<h2><?php esc_html_e( 'Or paste your Emma code', 'emma-by-stimhaus' ); ?></h2>
			<ol>
				<li>
					<?php esc_html_e( 'Get your Emma code: activate Emma on WhatsApp from', 'emma-by-stimhaus' ); ?>
					<a href="<?php echo esc_url( EMMA_BY_STIMHAUS_SIGNUP ); ?>" target="_blank" rel="noopener noreferrer">stimhaus.ai</a>.
				</li>
				<li><?php esc_html_e( 'Paste the code Emma sends you below, then click Save.', 'emma-by-stimhaus' ); ?></li>
			</ol>
		<?php endif; ?>

		<form method="post" action="options.php">
			<?php settings_fields( 'emma_by_stimhaus' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="emma-by-stimhaus-code"><?php esc_html_e( 'Your Emma code', 'emma-by-stimhaus' ); ?></label></th>
					<td>
						<textarea id="emma-by-stimhaus-code" name="<?php echo esc_attr( EMMA_BY_STIMHAUS_OPTION ); ?>[code]" rows="3" class="large-text code" placeholder="&lt;script src=&quot;https://stimhaus.ai/emma.js&quot; data-site=&quot;…&quot; data-name=&quot;…&quot;&gt;&lt;/script&gt;"><?php echo $active ? esc_textarea( (string) $settings['site'] ) : ''; ?></textarea>
						<p class="description"><?php esc_html_e( 'The whole line Emma sent you, or only your site number.', 'emma-by-stimhaus' ); ?></p>
					</td>
				</tr>
				<?php if ( $active ) : ?>
				<tr>
					<th scope="row"><?php esc_html_e( 'Remove', 'emma-by-stimhaus' ); ?></th>
					<td>
						<label><input type="checkbox" name="<?php echo esc_attr( EMMA_BY_STIMHAUS_OPTION ); ?>[remove]" value="1" />
						<?php esc_html_e( 'Remove Emma from my website', 'emma-by-stimhaus' ); ?></label>
					</td>
				</tr>
				<?php endif; ?>
			</table>
			<?php submit_button(); ?>
		</form>

		<p class="description">
			<?php esc_html_e( 'Emma is a service by Stimhaus (Switzerland). Visitor messages are processed by Stimhaus to answer them.', 'emma-by-stimhaus' ); ?>
			<a href="https://stimhaus.ai/en/confidentialite" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Privacy', 'emma-by-stimhaus' ); ?></a> ·
			<a href="https://stimhaus.ai/en/cgv" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Terms', 'emma-by-stimhaus' ); ?></a>
		</p>
	</div>
	<?php
}

/**
 * 1.3.0 — Stimhaus dashboard address in the admin language (fr = no prefix, en, de). With $plan = 'pro', the login page then opens
 * the Pro subscription (same link as stimhaus.ai: /dashboard/login?upgrade=pro). Links only: the plugin sends nothing.
 */
function emma_by_stimhaus_dashboard_url( $plan = '' ) {
	$lang = emma_by_stimhaus_admin_lang();
	$url  = 'https://stimhaus.ai' . ( 'fr' === $lang ? '' : '/' . $lang ) . '/dashboard/login';
	if ( 'pro' === $plan ) {
		$url .= '?upgrade=pro';
	}
	return $url;
}

/**
 * 1.3.0 — Review request: once, 14 days after Emma was first saved on this site, on the WordPress dashboard and on the Emma page only,
 * for administrators. « Leave a review » or « No thanks » hides it for good. Nothing is sent to Stimhaus; nothing is offered in return.
 */
define( 'EMMA_BY_STIMHAUS_REVIEW_OPTION', 'emma_by_stimhaus_review' );
define( 'EMMA_BY_STIMHAUS_REVIEW_DELAY', 14 * DAY_IN_SECONDS );
define( 'EMMA_BY_STIMHAUS_REVIEW_URL', 'https://wordpress.org/support/plugin/emma-by-stimhaus/reviews/#new-post' );

function emma_by_stimhaus_get_review() {
	$saved = get_option( EMMA_BY_STIMHAUS_REVIEW_OPTION, array() );
	if ( ! is_array( $saved ) ) {
		$saved = array();
	}
	return array(
		'since' => isset( $saved['since'] ) ? (int) $saved['since'] : 0,
		'done'  => ! empty( $saved['done'] ),
	);
}

/**
 * Starts the 14 days when Emma is saved for the first time (also for sites updated from an older version: from the first admin visit).
 */
function emma_by_stimhaus_review_start() {
	$review = emma_by_stimhaus_get_review();
	if ( $review['since'] > 0 || $review['done'] ) {
		return;
	}
	$settings = emma_by_stimhaus_get_settings();
	if ( $settings['site'] < 1 ) {
		return;
	}
	update_option(
		EMMA_BY_STIMHAUS_REVIEW_OPTION,
		array(
			'since' => time(),
			'done'  => false,
		),
		false
	);
}
add_action( 'admin_init', 'emma_by_stimhaus_review_start' );

function emma_by_stimhaus_review_render_notice() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $screen || ! in_array( $screen->id, array( 'dashboard', 'settings_page_emma-by-stimhaus' ), true ) ) {
		return;
	}
	$settings = emma_by_stimhaus_get_settings();
	$review   = emma_by_stimhaus_get_review();
	if ( $settings['site'] < 1 || $review['done'] || $review['since'] < 1 || $review['since'] + EMMA_BY_STIMHAUS_REVIEW_DELAY > time() ) {
		return;
	}
	$leave = wp_nonce_url( admin_url( 'admin-post.php?action=emma_by_stimhaus_review&choice=leave' ), 'emma_by_stimhaus_review' );
	$no    = wp_nonce_url( admin_url( 'admin-post.php?action=emma_by_stimhaus_review&choice=no' ), 'emma_by_stimhaus_review' );
	echo '<div class="notice notice-info"><p>' . esc_html__( 'Is Emma helping you? Help Emma too: a short review on WordPress.org helps other businesses find her.', 'emma-by-stimhaus' ) . '</p><p>'
		. '<a class="button button-primary" href="' . esc_url( $leave ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Leave a review', 'emma-by-stimhaus' ) . '</a> '
		. '<a class="button" href="' . esc_url( $no ) . '">' . esc_html__( 'No thanks', 'emma-by-stimhaus' ) . '</a></p></div>';
}
add_action( 'admin_notices', 'emma_by_stimhaus_review_render_notice' );

/**
 * « Leave a review » / « No thanks » (admin-post, nonce + capability): hides the request for good, then opens the review page or comes back.
 */
function emma_by_stimhaus_handle_review() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'emma-by-stimhaus' ) );
	}
	check_admin_referer( 'emma_by_stimhaus_review' );
	$review = emma_by_stimhaus_get_review();
	update_option(
		EMMA_BY_STIMHAUS_REVIEW_OPTION,
		array(
			'since' => $review['since'],
			'done'  => true,
		),
		false
	);
	$choice = isset( $_GET['choice'] ) ? sanitize_key( wp_unslash( $_GET['choice'] ) ) : '';
	if ( 'leave' === $choice ) {
		add_filter( 'allowed_redirect_hosts', 'emma_by_stimhaus_review_allowed_host' );
		wp_safe_redirect( EMMA_BY_STIMHAUS_REVIEW_URL );
		exit;
	}
	$back = wp_get_referer();
	wp_safe_redirect( $back ? $back : admin_url() );
	exit;
}
add_action( 'admin_post_emma_by_stimhaus_review', 'emma_by_stimhaus_handle_review' );

function emma_by_stimhaus_review_allowed_host( $hosts ) {
	$hosts[] = 'wordpress.org';
	return $hosts;
}

/**
 * Suggested text for the site's privacy policy (Settings → Privacy → Policy guide).
 */
function emma_by_stimhaus_privacy_policy_content() {
	if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
		return;
	}
	$content = '<p>' . esc_html__( 'This website uses Emma by Stimhaus, an AI assistant that answers visitors in a chat bubble. When a page loads, the bubble asks Stimhaus for its settings and records that it was shown on this website (domain name only, nothing about you). When you write to Emma, your message, the site number, your language and a random conversation identifier are sent to Stimhaus (Switzerland) so that Emma can answer. On a product page, the product name and its address are sent too. If you choose to continue on WhatsApp, the conversation continues on WhatsApp (a Meta service).', 'emma-by-stimhaus' ) . '</p>'
		. '<p>' . sprintf(
			/* translators: %s: link to the Stimhaus privacy policy. */
			esc_html__( 'More information: %s', 'emma-by-stimhaus' ),
			'<a href="https://stimhaus.ai/en/confidentialite">https://stimhaus.ai/en/confidentialite</a>'
		) . '</p>';
	wp_add_privacy_policy_content( __( 'Emma by Stimhaus', 'emma-by-stimhaus' ), wp_kses_post( $content ) );
}
add_action( 'admin_init', 'emma_by_stimhaus_privacy_policy_content' );

/**
 * « Settings » link on the Plugins screen.
 */
function emma_by_stimhaus_action_links( $links ) {
	$url = admin_url( 'options-general.php?page=emma-by-stimhaus' );
	array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'emma-by-stimhaus' ) . '</a>' );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'emma_by_stimhaus_action_links' );

/**
 * Public site: load the bubble only when a site number is saved.
 */
function emma_by_stimhaus_enqueue() {
	if ( is_admin() ) {
		return;
	}
	$settings = emma_by_stimhaus_get_settings();
	if ( $settings['site'] < 1 ) {
		return;
	}
	wp_enqueue_script(
		'emma-by-stimhaus',
		EMMA_BY_STIMHAUS_SCRIPT,
		array(),
		null, // pas de ?ver= : la bulle est servie et mise à jour par stimhaus.ai
		array(
			'in_footer' => true,
			'strategy'  => 'defer',
		)
	);
}
add_action( 'wp_enqueue_scripts', 'emma_by_stimhaus_enqueue' );

/**
 * Adds data-site / data-name to our script tag (emma.js reads them from document.currentScript).
 */
function emma_by_stimhaus_script_tag( $tag, $handle ) {
	if ( 'emma-by-stimhaus' !== $handle ) {
		return $tag;
	}
	$settings = emma_by_stimhaus_get_settings();
	$attrs    = ' data-site="' . esc_attr( (string) $settings['site'] ) . '"';
	if ( '' !== $settings['name'] ) {
		$attrs .= ' data-name="' . esc_attr( $settings['name'] ) . '"';
	}
	// Mêmes réglages que l'app Shopify (21/10) : langue du site (fr / en / de), aucune offre Stimhaus dans la bulle
	// (règle 10 du répertoire : pas de lien promotionnel public par défaut), visage d'Emma pour accueillir.
	$lang = strtolower( substr( (string) get_locale(), 0, 2 ) );
	if ( in_array( $lang, array( 'fr', 'en', 'de' ), true ) ) {
		$attrs .= ' data-lang="' . esc_attr( $lang ) . '"';
	}
	$attrs .= ' data-offer="0" data-visage="1"';
	return preg_replace( '/<script\b/i', '<script' . $attrs, $tag, 1 );
}
add_filter( 'script_loader_tag', 'emma_by_stimhaus_script_tag', 10, 2 );

/**
 * 1.3.0 — Abilities (WordPress 6.9+). An AI agent acting for an administrator (through the WordPress MCP Adapter or the REST API)
 * can read Emma's state on this site, connect the Emma code and remove it. Same rights as the settings page (manage_options),
 * same functions as the buttons of the settings page. On a WordPress without the Abilities API, nothing below is ever called.
 * The pending activation token is never returned.
 */
function emma_by_stimhaus_abilities_enabled() {
	/**
	 * Filters whether the Emma abilities are registered. Return false to turn them off.
	 *
	 * @since 1.3.0
	 *
	 * @param bool $enabled Default true.
	 */
	return (bool) apply_filters( 'emma_by_stimhaus_abilities_enabled', true );
}

/**
 * Ability category « Emma by Stimhaus ».
 */
function emma_by_stimhaus_register_ability_category() {
	if ( ! function_exists( 'wp_register_ability_category' ) || ! emma_by_stimhaus_abilities_enabled() ) {
		return;
	}
	wp_register_ability_category(
		'emma-by-stimhaus',
		array(
			'label'       => __( 'Emma by Stimhaus', 'emma-by-stimhaus' ),
			'description' => __( 'Abilities to check and connect Emma, the AI receptionist by Stimhaus, on this website.', 'emma-by-stimhaus' ),
		)
	);
}
add_action( 'wp_abilities_api_categories_init', 'emma_by_stimhaus_register_ability_category' );

/**
 * Same right as the settings page.
 */
function emma_by_stimhaus_ability_permission( $input = null ) {
	return current_user_can( 'manage_options' );
}

/**
 * Emma's state on this site, as returned by the three abilities. Never contains the activation token.
 */
function emma_by_stimhaus_ability_state() {
	$settings  = emma_by_stimhaus_get_settings();
	$connected = $settings['site'] > 0;
	return array(
		'plugin_version'     => EMMA_BY_STIMHAUS_VERSION,
		'connected'          => $connected,
		'site_number'        => $settings['site'],
		'business_name'      => $settings['name'],
		'bubble_on_site'     => $connected,
		'activation_pending' => null !== emma_by_stimhaus_get_pending(),
		'settings_url'       => emma_by_stimhaus_settings_url(),
	);
}

/**
 * JSON Schema properties of the state above.
 */
function emma_by_stimhaus_ability_state_schema() {
	return array(
		'plugin_version'     => array(
			'type'        => 'string',
			'description' => __( 'Version of the Emma plugin active on this site.', 'emma-by-stimhaus' ),
		),
		'connected'          => array(
			'type'        => 'boolean',
			'description' => __( 'True when an Emma code is saved on this site.', 'emma-by-stimhaus' ),
		),
		'site_number'        => array(
			'type'        => 'integer',
			'description' => __( 'Emma site number saved on this site (0 when none).', 'emma-by-stimhaus' ),
		),
		'business_name'      => array(
			'type'        => 'string',
			'description' => __( 'Business name saved with the Emma code (may be empty).', 'emma-by-stimhaus' ),
		),
		'bubble_on_site'     => array(
			'type'        => 'boolean',
			'description' => __( 'True when the plugin adds the Emma chat bubble script to the public pages of this site. A page cache can delay it.', 'emma-by-stimhaus' ),
		),
		'activation_pending' => array(
			'type'        => 'boolean',
			'description' => __( 'True when an unused activation link created by the settings page is waiting on this site. It does not tell whether the owner has confirmed with Emma on WhatsApp. The token itself is never returned.', 'emma-by-stimhaus' ),
		),
		'settings_url'       => array(
			'type'        => 'string',
			'description' => __( 'Address of the Emma settings page, where the site owner clicks “Activate Emma on WhatsApp”.', 'emma-by-stimhaus' ),
		),
	);
}

/**
 * « status »: read only.
 */
function emma_by_stimhaus_ability_status() {
	return emma_by_stimhaus_ability_state();
}

/**
 * « connect »: with a code, does what « Save » does (same reading of the code, no request);
 * without a code, does what « Check » does (same request, same token, same saving).
 */
function emma_by_stimhaus_ability_connect( $input = array() ) {
	$code = ( is_array( $input ) && isset( $input['code'] ) && is_string( $input['code'] ) ) ? trim( $input['code'] ) : '';
	if ( '' !== $code ) {
		$parsed = emma_by_stimhaus_parse_code( $code );
		if ( null === $parsed ) {
			return new WP_Error(
				'emma_by_stimhaus_invalid',
				__( 'This code was not recognized. Paste the whole line Emma sent you on WhatsApp (the one that contains data-site), or only your site number.', 'emma-by-stimhaus' ),
				array( 'status' => 400 )
			);
		}
		$current = emma_by_stimhaus_get_settings();
		if ( '' === $parsed['name'] && $parsed['site'] === $current['site'] ) {
			$parsed['name'] = $current['name'];
		}
		update_option( EMMA_BY_STIMHAUS_OPTION, $parsed );
		$result = 'ready';
	} else {
		$result = emma_by_stimhaus_run_check();
	}
	$state = emma_by_stimhaus_ability_state();
	if ( 'ready' === $result && ! $state['connected'] ) {
		$result = 'error';
	}
	$messages = array(
		'ready'   => __( 'Saved. Emma now appears on your website. If your site uses a cache plugin and you do not see her yet, clear the cache.', 'emma-by-stimhaus' ),
		'pending' => __( 'Emma has not finished the activation with you on WhatsApp yet. Answer her there, then come back and click Check.', 'emma-by-stimhaus' ),
		'expired' => __( 'This activation link has expired or was already used. Click “Activate Emma on WhatsApp” to get a new one, or paste the code Emma sent you.', 'emma-by-stimhaus' ),
		'error'   => __( 'Stimhaus could not be reached right now. Try again in a moment, or paste the code Emma sent you on WhatsApp.', 'emma-by-stimhaus' ),
	);
	return array_merge(
		array(
			'result'  => $result,
			'message' => $messages[ $result ],
		),
		$state
	);
}

/**
 * « disconnect »: does what « Remove Emma from my website » does. Emma leaves the public pages; the Stimhaus account is not changed.
 */
function emma_by_stimhaus_ability_disconnect() {
	$before = emma_by_stimhaus_get_settings();
	if ( $before['site'] > 0 ) {
		delete_option( EMMA_BY_STIMHAUS_OPTION );
	}
	$state = emma_by_stimhaus_ability_state();
	if ( $state['connected'] ) {
		return new WP_Error(
			'emma_by_stimhaus_not_removed',
			__( 'Emma could not be removed. Open the Emma settings page, tick “Remove Emma from my website” and click Save.', 'emma-by-stimhaus' ),
			array( 'status' => 500 )
		);
	}
	return array_merge(
		array( 'removed' => $before['site'] > 0 ),
		$state
	);
}

/**
 * Registers the three abilities. Exposed to the REST API and to the WordPress MCP Adapter; each call is still checked against manage_options.
 */
function emma_by_stimhaus_register_abilities() {
	if ( ! function_exists( 'wp_register_ability' ) || ! emma_by_stimhaus_abilities_enabled() ) {
		return;
	}
	$state_schema = emma_by_stimhaus_ability_state_schema();

	wp_register_ability(
		'emma-by-stimhaus/status',
		array(
			'label'               => __( 'Get Emma status', 'emma-by-stimhaus' ),
			'description'         => __( 'Tells whether Emma, the AI receptionist by Stimhaus, is connected to this website: plugin version, saved Emma site number and business name, and whether the chat bubble is added to the public pages. Read only.', 'emma-by-stimhaus' ),
			'category'            => 'emma-by-stimhaus',
			'output_schema'       => array(
				'type'                 => 'object',
				'properties'           => $state_schema,
				'additionalProperties' => false,
			),
			'execute_callback'    => 'emma_by_stimhaus_ability_status',
			'permission_callback' => 'emma_by_stimhaus_ability_permission',
			'meta'                => array(
				'annotations'  => array(
					'readonly'    => true,
					'destructive' => false,
					'idempotent'  => true,
				),
				'show_in_rest' => true,
				'mcp'          => array(
					'public' => true,
				),
			),
		)
	);

	wp_register_ability(
		'emma-by-stimhaus/connect',
		array(
			'label'               => __( 'Connect Emma', 'emma-by-stimhaus' ),
			'description'         => __( 'Connects Emma to this website. Give the Emma code the site owner received from Emma on WhatsApp (the whole script line, or only the site number): it is saved and the chat bubble appears on the public pages. Without a code, it checks with Stimhaus whether the activation started from the Emma settings page is complete, like the Check button. Only the site owner can activate Emma, by confirming with her on WhatsApp.', 'emma-by-stimhaus' ),
			'category'            => 'emma-by-stimhaus',
			'input_schema'        => array(
				'type'                 => 'object',
				'properties'           => array(
					'code' => array(
						'type'        => 'string',
						'description' => __( 'Optional. The Emma code: the whole line Emma sent on WhatsApp (the one that contains data-site), or only the site number.', 'emma-by-stimhaus' ),
						'maxLength'   => 2000,
					),
				),
				'additionalProperties' => false,
				'default'              => array(),
			),
			'output_schema'       => array(
				'type'                 => 'object',
				'properties'           => array_merge(
					array(
						'result'  => array(
							'type'        => 'string',
							'enum'        => array( 'ready', 'pending', 'expired', 'error' ),
							'description' => __( 'ready: Emma is connected. pending: the owner has not finished with Emma on WhatsApp. expired: no valid activation link, start again from the settings page or give the code. error: Stimhaus could not be reached.', 'emma-by-stimhaus' ),
						),
						'message' => array(
							'type'        => 'string',
							'description' => __( 'What to tell the site owner.', 'emma-by-stimhaus' ),
						),
					),
					$state_schema
				),
				'additionalProperties' => false,
			),
			'execute_callback'    => 'emma_by_stimhaus_ability_connect',
			'permission_callback' => 'emma_by_stimhaus_ability_permission',
			'meta'                => array(
				'annotations'  => array(
					'readonly'    => false,
					'destructive' => false,
					'idempotent'  => false,
				),
				'show_in_rest' => true,
				'mcp'          => array(
					'public' => true,
				),
			),
		)
	);

	wp_register_ability(
		'emma-by-stimhaus/disconnect',
		array(
			'label'               => __( 'Remove Emma', 'emma-by-stimhaus' ),
			'description'         => __( 'Removes Emma from this website, like the “Remove Emma from my website” box: the saved Emma code is deleted and the chat bubble leaves the public pages. The Stimhaus account and subscription are not changed.', 'emma-by-stimhaus' ),
			'category'            => 'emma-by-stimhaus',
			'output_schema'       => array(
				'type'                 => 'object',
				'properties'           => array_merge(
					array(
						'removed' => array(
							'type'        => 'boolean',
							'description' => __( 'True when an Emma code was saved and has just been deleted; false when there was none.', 'emma-by-stimhaus' ),
						),
					),
					$state_schema
				),
				'additionalProperties' => false,
			),
			'execute_callback'    => 'emma_by_stimhaus_ability_disconnect',
			'permission_callback' => 'emma_by_stimhaus_ability_permission',
			'meta'                => array(
				'annotations'  => array(
					'readonly'    => false,
					'destructive' => true,
					'idempotent'  => true,
				),
				'show_in_rest' => true,
				'mcp'          => array(
					'public' => true,
				),
			),
		)
	);
}
add_action( 'wp_abilities_api_init', 'emma_by_stimhaus_register_abilities' );
