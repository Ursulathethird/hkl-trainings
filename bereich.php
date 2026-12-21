<?php
/**
 * Mitgliederbereich: Seiten automatisch anlegen, Seiten «nur für Mitglieder» schützen,
 * Shortcode [hkl_nur_mitglieder]…[/hkl_nur_mitglieder] für einzelne Abschnitte.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class HKL_Bereich {

	const META_PRIVAT = '_hkl_nur_mitglieder';

	/** Seiten des Mitgliederbereichs: Schlüssel => [Titel, Slug, Shortcode, Icon, nur Mitglieder]. */
	public static function seiten() {
		return array(
			'kalender'   => array( 'Trainings & Anmeldung', 'mitglieder-kalender', '[hkl_kalender bereich="mitglieder"]', '📅', true ),
			'zahlungen'  => array( 'Meine Zahlungen', 'zahlungen', '[hkl_zahlungen]', '💳', true ),
			'bibliothek' => array( 'Bibliothek', 'bibliothek', '[hkl_bibliothek]', '📚', true ),
			'shop'       => array( 'Shop', 'shop', '[hkl_shop]', '🛍️', true ),
			'compendium' => array( 'Compendium', 'compendium', '[hkl_compendium]', '📖', true ),
			'forum'      => array( 'Trainingsforum', 'trainingsforum', '[hkl_forum]', '🗣️', true ),
		);
	}

	public static function init() {
		add_shortcode( 'hkl_nur_mitglieder', array( __CLASS__, 'shortcode_nur_mitglieder' ) );
		add_action( 'template_redirect', array( __CLASS__, 'schutz' ) );
		add_action( 'add_meta_boxes_page', array( __CLASS__, 'metabox' ) );
		add_action( 'save_post_page', array( __CLASS__, 'metabox_speichern' ) );
		add_filter( 'display_post_states', array( __CLASS__, 'post_states' ), 10, 2 );
		add_filter( 'wp_nav_menu_objects', array( __CLASS__, 'menue_filtern' ) );
		add_filter( 'get_pages', array( __CLASS__, 'seitenliste_filtern' ) );
		add_filter( 'render_block', array( __CLASS__, 'navigationsblock_filtern' ), 10, 2 );
		add_filter( 'template_include', array( __CLASS__, 'vorlage' ), 99 );
		add_action( 'wp', array( __CLASS__, 'bildoptimierung_pruefen' ), 1 );
		add_action( 'admin_init', array( __CLASS__, 'einstellung_registrieren' ) );
		add_filter( 'wp_nav_menu_items', array( __CLASS__, 'menue_login' ), 10, 2 );
		add_filter( 'render_block', array( __CLASS__, 'navigation_login' ), 20, 2 );
		add_filter( 'wp_list_pages', array( __CLASS__, 'seitenliste_login' ) );
		add_filter( 'wp_page_menu', array( __CLASS__, 'seitenliste_login' ) );
	}

	public static function ist_mitglied() {
		return is_user_logged_in() && ( current_user_can( HKL_Trainings::CAP ) || current_user_can( 'edit_hkl_trainings' ) );
	}

	public static function login_hinweis() {
		return '<div class="hkl-gesperrt" style="border:1px solid #ddd;border-radius:8px;padding:16px;background:#fff;color:#1f1f1f">'
			. '🔒 Dieser Bereich ist nur für Mitglieder. <a href="' . esc_url( HKL_Konto::login_url( get_permalink() ) ) . '">Zum Login</a></div>';
	}

	/** Legt die Seiten des Mitgliederbereichs an (falls nicht vorhanden) und merkt sich die IDs. */
	public static function seiten_anlegen() {
		global $wpdb;
		foreach ( self::seiten() as $key => $s ) {
			$opt = 'hkl_seite_' . $key;
			$id  = (int) get_option( $opt );
			if ( $id && 'page' === get_post_type( $id ) && 'trash' !== get_post_status( $id ) ) {
				continue;
			}
			$sc = rtrim( $s[2], ']' );
			$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'page' AND post_status IN ('publish','private','draft') AND post_content LIKE %s ORDER BY ID ASC LIMIT 1", '%' . $wpdb->esc_like( $sc ) . '%' ) ); // phpcs:ignore WordPress.DB
			if ( ! $id ) {
				$id = (int) wp_insert_post(
					array(
						'post_type'    => 'page',
						'post_status'  => 'publish',
						'post_title'   => $s[0],
						'post_name'    => $s[1],
						'post_content' => '<!-- wp:shortcode -->' . $s[2] . '<!-- /wp:shortcode -->',
					)
				);
			}
			if ( $id ) {
				update_option( $opt, $id );
				if ( $s[4] ) {
					update_post_meta( $id, self::META_PRIVAT, '1' );
				}
			}
		}
	}

	public static function seite_url( $key ) {
		$id = (int) get_option( 'hkl_seite_' . $key );
		return ( $id && 'publish' === get_post_status( $id ) ) ? get_permalink( $id ) : '';
	}

	/** Seiten mit «Nur für Mitglieder» leiten Besucher zum Login um. */
	public static function schutz() {
		if ( ! is_singular( 'page' ) ) {
			return;
		}
		// Seiten mit Formularen oder persönlichen Inhalten nie aus dem Seiten-Cache ausliefern.
		$post = get_queried_object();
		if ( $post && preg_match( '/\[hkl_(beitritt|login|kalender|zahlungen|bibliothek|shop|news|ausruestung|nur_mitglieder|vorstand|forum|compendium)/', (string) $post->post_content ) ) {
			if ( ! defined( 'DONOTCACHEPAGE' ) ) {
				define( 'DONOTCACHEPAGE', true );
			}
			nocache_headers();
		}
		if ( self::ist_mitglied() ) {
			return;
		}
		$id = get_queried_object_id();
		if ( get_post_meta( $id, self::META_PRIVAT, true ) ) {
			wp_safe_redirect( HKL_Konto::login_url( get_permalink( $id ) ) );
			exit;
		}
	}

	/** Öffentliche Menüs zeigen keine Mitgliederseiten; die Login-Seite nur für Besucher. */
	public static function im_menue_verstecken( $id ) {
		if ( get_post_meta( $id, self::META_PRIVAT, true ) ) {
			return true;
		}
		return false;
	}

	/** Für Eingeloggte führt die Login-Seite direkt in den Mitgliederbereich. */
	private static function login_ziel() {
		if ( ! is_user_logged_in() ) {
			return array( '', '' );
		}
		$alt = (string) HKL_Konto::seite_url();
		$neu = (string) self::seite_url( 'kalender' );
		return ( $alt && $neu ) ? array( $alt, $neu ) : array( '', '' );
	}

	/** Seitenliste (z. B. Handy-Menü ohne eigenes Menü): Login-Link für Eingeloggte umleiten. */
	public static function seitenliste_login( $html ) {
		list( $alt, $neu ) = self::login_ziel();
		if ( ! $alt ) {
			return $html;
		}
		return str_replace( array( 'href="' . esc_url( $alt ) . '"', "href='" . esc_url( $alt ) . "'" ), array( 'href="' . esc_url( $neu ) . '"', "href='" . esc_url( $neu ) . "'" ), $html );
	}

	/** Seiten «nur für Mitglieder» im Menü für Besucher ausblenden. */
	public static function menue_filtern( $items ) {
		$weg = array();
		foreach ( $items as $i => $item ) {
			if ( 'page' === $item->object && self::im_menue_verstecken( (int) $item->object_id ) ) {
				$weg[] = (int) $item->ID;
				unset( $items[ $i ] );
			}
		}
		list( $alt, $neu ) = self::login_ziel();
		if ( $alt ) {
			$seite = (int) get_option( HKL_Konto::OPT_SEITE );
			foreach ( $items as $item ) {
				if ( ( 'page' === $item->object && (int) $item->object_id === $seite ) || untrailingslashit( $item->url ) === untrailingslashit( $alt ) ) {
					$item->url = $neu;
				}
			}
		}
		foreach ( $items as $i => $item ) { // Unterpunkte ausgeblendeter Seiten ebenfalls entfernen.
			if ( in_array( (int) $item->menu_item_parent, $weg, true ) ) {
				unset( $items[ $i ] );
			}
		}
		return $items;
	}

	/** Block-Theme «Seitenliste»: geschützte Seiten für Besucher weglassen. */
	public static function seitenliste_filtern( $pages ) {
		if ( is_admin() || ! is_array( $pages ) ) {
			return $pages;
		}
		return array_values(
			array_filter(
				$pages,
				function ( $p ) {
					return ! HKL_Bereich::im_menue_verstecken( $p->ID );
				}
			)
		);
	}

	/** Block-Theme «Navigation»: Links auf geschützte Seiten für Besucher weglassen. */
	public static function navigationsblock_filtern( $html, $block ) {
		if ( empty( $block['blockName'] ) || ! in_array( $block['blockName'], array( 'core/navigation-link', 'core/navigation-submenu' ), true ) ) {
			return $html;
		}
		$id = isset( $block['attrs']['id'] ) ? (int) $block['attrs']['id'] : 0;
		if ( $id && 'page' === get_post_type( $id ) && self::im_menue_verstecken( $id ) ) {
			return '';
		}
		return $html;
	}

	/**
	 * Mitgliederseiten nicht von Autoptimize/ShortPixel umbauen lassen: Bilder kommen direkt von der eigenen
	 * Website (kein CDN, kein Lazy-Load-Skript nötig), unabhängig vom ShortPixel-Guthaben.
	 * Muss vor Autoptimize (Hook «wp», Priorität 10) laufen.
	 */
	public static function ohne_bildoptimierung() {
		add_filter( 'autoptimize_filter_noptimize', '__return_true' );
		add_filter( 'autoptimize_filter_imgopt_do', '__return_false' );
		add_filter( 'autoptimize_filter_imgopt_do_css', '__return_false' );
		add_filter( 'autoptimize_filter_imgopt_should_lazyload', '__return_false' );
		add_filter( 'autoptimize_filter_imgopt_lazyload_enabled', '__return_false' );
	}

	public static function bildoptimierung_pruefen() {
		if ( '0' === get_option( 'hkl_eigenes_layout', '1' ) || ! is_singular( 'page' ) ) {
			return;
		}
		$id = get_queried_object_id();
		if ( get_post_meta( $id, self::META_PRIVAT, true ) || $id === (int) get_option( HKL_Konto::OPT_SEITE ) ) {
			self::ohne_bildoptimierung();
		}
	}

	/** Eigenes Layout für Mitgliederseiten und die Login-Seite (abschaltbar unter Einstellungen › Allgemein). */
	public static function vorlage( $template ) {
		if ( '0' === get_option( 'hkl_eigenes_layout', '1' ) || ! is_singular( 'page' ) ) {
			return $template;
		}
		$id = get_queried_object_id();
		if ( get_post_meta( $id, self::META_PRIVAT, true ) || $id === (int) get_option( HKL_Konto::OPT_SEITE ) ) {
			self::ohne_bildoptimierung();
			return __DIR__ . '/vorlage-mitglieder.php';
		}
		return $template;
	}

	/** Menü im Mitgliederbereich: nur die Mitgliederseiten. */
	public static function mitglieder_menue() {
		$m = array();
		$ohne = array();
		foreach ( self::seiten() as $key => $s ) {
			$url = self::seite_url( $key );
			// Das Compendium ist ein Reiter der Bibliothek und hat keinen eigenen Menüpunkt.
			if ( 'compendium' === $key && self::seite_url( 'bibliothek' ) ) {
				$ohne[] = (int) get_option( 'hkl_seite_compendium' );
				continue;
			}
			if ( $url ) {
				$punkt = 'zahlungen' === $key && HKL_Zahlungen::offen_summe( wp_get_current_user()->user_email ) > 0;
				$m[]   = array( 'url' => $url, 'text' => ( 'kalender' === $key ? 'Trainings' : ( 'zahlungen' === $key ? 'Zahlungen' : $s[0] ) ), 'id' => (int) get_option( 'hkl_seite_' . $key ), 'punkt' => $punkt );
			}
		}
		if ( class_exists( 'HKL_Verein' ) && HKL_Verein::darf() && HKL_Verein::seite_url() ) {
			$m[] = array( 'url' => HKL_Verein::seite_url(), 'text' => 'Mitglieder & Beiträge', 'id' => (int) get_option( 'hkl_seite_vorstand' ) );
		}
		// Weitere eigene Seiten, die als «Nur für Mitglieder» markiert sind.
		$bekannt = array_merge( wp_list_pluck( $m, 'id' ), $ohne );
		$eigene  = get_posts( array( 'post_type' => 'page', 'post_status' => 'publish', 'numberposts' => 20, 'meta_key' => self::META_PRIVAT, 'meta_value' => '1', 'orderby' => 'menu_order title', 'order' => 'ASC' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		foreach ( $eigene as $p ) {
			if ( ! in_array( (int) $p->ID, $bekannt, true ) && ! get_post_meta( $p->ID, '_hkl_versteckt', true ) ) {
				$m[] = array( 'url' => get_permalink( $p ), 'text' => get_the_title( $p ), 'id' => (int) $p->ID );
			}
		}
		if ( is_user_logged_in() && class_exists( 'HKL_Willkommen' ) && HKL_Willkommen::link() && ! HKL_Willkommen::im_menue_aus() ) {
			$m[] = array( 'url' => HKL_Willkommen::link(), 'text' => '💬 WhatsApp', 'id' => 0, 'extern' => true );
		}
		if ( current_user_can( HKL_Trainings::CAP_VERW ) || current_user_can( 'edit_posts' ) ) {
			$m[] = array( 'url' => admin_url(), 'text' => 'Dashboard ↗', 'id' => 0, 'rechts' => true );
		}
		if ( HKL_Konto::seite_url() ) {
			$m[] = array( 'url' => HKL_Konto::seite_url(), 'text' => 'Mein Konto', 'id' => (int) get_option( HKL_Konto::OPT_SEITE ), 'rechts' => ! ( current_user_can( HKL_Trainings::CAP_VERW ) || current_user_can( 'edit_posts' ) ) );
		}
		return $m;
	}

	public static function einstellung_registrieren() {
		register_setting( 'general', 'hkl_eigenes_layout', array( 'type' => 'string', 'sanitize_callback' => function ( $v ) { return $v ? '1' : '0'; }, 'default' => '1' ) );
		add_settings_field(
			'hkl_eigenes_layout',
			'Mitgliederbereich',
			function () {
				echo '<label><input type="checkbox" name="hkl_eigenes_layout" value="1"' . checked( '0' !== get_option( 'hkl_eigenes_layout', '1' ), true, false ) . '> Eigenes Layout mit Mitglieder-Menü (ohne Kopf und Menü des Themes)</label>';
			},
			'general'
		);
	}

	/** Login-Link automatisch ins Hauptmenü (klassische Menüs). */
	private static function login_eintrag() {
		$url = HKL_Konto::seite_url();
		// Immer sichtbar. Wer schon eingeloggt ist, kommt direkt in den Mitgliederbereich.
		if ( ! $url || '0' === get_option( 'hkl_login_menue', '1' ) ) {
			return array( '', '' );
		}
		if ( is_user_logged_in() && self::seite_url( 'kalender' ) ) {
			$url = self::seite_url( 'kalender' );
		}
		return array( $url, 'Login' );
	}

	public static function menue_login( $items, $args ) {
		list( $url, $text ) = self::login_eintrag();
		$ort = isset( $args->theme_location ) ? (string) $args->theme_location : '';
		if ( ! $url || false !== strpos( $items, $url ) || ( $ort && ! in_array( $ort, array( 'primary', 'main', 'menu-1', 'header', 'main-menu', 'primary-menu', 'mobile', 'mobile-menu', 'expanded', 'handheld' ), true ) ) ) {
			return $items;
		}
		return $items . '<li class="menu-item hkl-menu-login"><a href="' . esc_url( $url ) . '">' . esc_html( $text ) . '</a></li>';
	}

	/** Login-Link automatisch in den Navigationsblock (Block-Themes). */
	public static function navigation_login( $html, $block ) {
		static $fertig = false;
		if ( $fertig || empty( $block['blockName'] ) || 'core/navigation' !== $block['blockName'] ) {
			return $html;
		}
		$fertig = true; // nur im ersten Navigationsblock (Kopfzeile), nicht im Fussbereich
		list( $url, $text ) = self::login_eintrag();
		$pos = strrpos( $html, '</ul>' );
		if ( ! $url || false !== strpos( $html, $url ) || false === $pos ) {
			return $html;
		}
		$li     = '<li class="wp-block-navigation-item wp-block-navigation-link hkl-menu-login"><a class="wp-block-navigation-item__content" href="' . esc_url( $url ) . '"><span class="wp-block-navigation-item__label">' . esc_html( $text ) . '</span></a></li>';
		return substr( $html, 0, $pos ) . $li . substr( $html, $pos );
	}

	public static function metabox() {
		add_meta_box( 'hkl_privat', 'Mitgliederbereich', array( __CLASS__, 'metabox_html' ), 'page', 'side', 'high' );
	}

	public static function metabox_html( $post ) {
		wp_nonce_field( 'hkl_privat', 'hkl_privat_nonce' );
		?>
		<label><input type="checkbox" name="hkl_nur_mitglieder" value="1" <?php checked( (bool) get_post_meta( $post->ID, self::META_PRIVAT, true ) ); ?>> 🔒 Nur für eingeloggte Mitglieder</label>
		<p class="description">Besucher werden zum Login geschickt, und die Seite verschwindet für sie aus dem Menü. Einzelne Abschnitte einer öffentlichen Seite schützt du mit [hkl_nur_mitglieder] … [/hkl_nur_mitglieder].</p>
		<?php
	}

	public static function metabox_speichern( $post_id ) {
		if ( ! isset( $_POST['hkl_privat_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['hkl_privat_nonce'] ), 'hkl_privat' ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		update_post_meta( $post_id, self::META_PRIVAT, empty( $_POST['hkl_nur_mitglieder'] ) ? '' : '1' );
	}

	public static function post_states( $states, $post ) {
		if ( 'page' === $post->post_type && get_post_meta( $post->ID, self::META_PRIVAT, true ) ) {
			$states['hkl_privat'] = '🔒 Nur Mitglieder';
		}
		return $states;
	}

	/** [hkl_nur_mitglieder]Inhalt[/hkl_nur_mitglieder] – optional hinweis="nein" blendet den Login-Hinweis aus. */
	public static function shortcode_nur_mitglieder( $atts, $content = '' ) {
		$atts = shortcode_atts( array( 'hinweis' => 'ja' ), $atts, 'hkl_nur_mitglieder' );
		if ( self::ist_mitglied() ) {
			return do_shortcode( $content );
		}
		return 'nein' === $atts['hinweis'] ? '' : self::login_hinweis();
	}
}
