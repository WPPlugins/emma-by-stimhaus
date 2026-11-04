<?php
/**
 * Plugin Name:       Emma by Stimhaus
 * Plugin URI:        https://stimhaus.ai/en/bulle
 * Description:       Adds Emma, your business's AI assistant, to your website. She answers your visitors in their language, on your site and on WhatsApp.
 * Version:           1.0.0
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

define( 'EMMA_BY_STIMHAUS_VERSION', '1.0.0' );
define( 'EMMA_BY_STIMHAUS_OPTION', 'emma_by_stimhaus' );
define( 'EMMA_BY_STIMHAUS_SCRIPT', 'https://stimhaus.ai/emma.js' );
define( 'EMMA_BY_STIMHAUS_SIGNUP', 'https://stimhaus.ai/en/bulle' );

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
		esc_html__( 'Saved. Emma now appears on your website.', 'emma-by-stimhaus' ),
		'success'
	);
	return $parsed;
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
