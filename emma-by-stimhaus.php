<?php
/**
 * Plugin Name:       Emma – AI Receptionist & Answering Service for Phone, Messaging & Website Chat
 * Plugin URI:        https://stimhaus.ai/en
 * Description:       Adds Emma, your business's AI assistant, to your website. She answers your visitors in their language, on your site and on WhatsApp.
 * Version:           1.2.1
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

define( 'EMMA_BY_STIMHAUS_VERSION', '1.2.1' );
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
 * « Check » (admin-post, nonce + capability): the ONLY request to the Stimhaus server made by the plugin itself.
 * Sends the pending token (POST, JSON body) and saves the Emma code when the activation is complete.
 */
function emma_by_stimhaus_handle_check() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'emma-by-stimhaus' ) );
	}
	check_admin_referer( 'emma_by_stimhaus_check' );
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
 * Admin page: Settings → Emma by Stimhaus.
 */
function emma_by_stimhaus_add_menu() {
	add_options_page(
		__( 'Emma by Stimhaus', 'emma-by-stimhaus' ),
		__( 'Emma by Stimhaus', 'emma-by-stimhaus' ),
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
		<h1><?php esc_html_e( 'Emma by Stimhaus', 'emma-by-stimhaus' ); ?></h1>
		<?php // Les messages (enregistré / code non reconnu) sont affichés par WordPress lui-même sur les pages Réglages. ?>
		<?php emma_by_stimhaus_render_check_notice(); ?>

		<?php if ( $active ) : ?>
			<p><strong><?php esc_html_e( 'Emma is on your website.', 'emma-by-stimhaus' ); ?></strong>
			<?php
			/* translators: %d: Emma site number. */
			echo esc_html( sprintf( __( 'Site number: %d', 'emma-by-stimhaus' ), $settings['site'] ) );
			?>
			</p>
			<p><?php esc_html_e( 'To change what Emma tells your visitors (hours, services, prices…), just message her on WhatsApp.', 'emma-by-stimhaus' ); ?></p>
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
