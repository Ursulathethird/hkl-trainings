<?php
/**
 * Plugin Name: HKL Trainings
 * Description: Öffentlicher Trainingskalender mit Anmeldung für Mitglieder und Anzeige des Ausrüstungsstatus (Historische Kampfkunst Luzern).
 * Version:     2.38.0
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author:      Historische Kampfkunst Luzern
 * License:     GPL-2.0-or-later
 * Text Domain: hkl-trainings
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class HKL_Trainings {

	const VERSION   = '2.38.0';
	const CPT       = 'hkl_training';
	const CAP       = 'hkl_anmelden';
	const ROLE      = 'hkl_mitglied';
	const USER_META = 'hkl_ausruestung';
	const TAX       = 'hkl_halle';
	const ROLE_VS   = 'hkl_vorstand';
	const CAP_VERW  = 'hkl_verwalten';
	const FARBE_EVENT = '#6a1b9a';
	const FARBE_STD   = '#455a64';

	/** Rechte für Kalendereinträge (capability_type hkl_training). */
	public static function termin_caps() {
		return array(
			'edit_hkl_trainings', 'edit_others_hkl_trainings', 'edit_published_hkl_trainings', 'edit_private_hkl_trainings',
			'publish_hkl_trainings', 'read_private_hkl_trainings',
			'delete_hkl_trainings', 'delete_others_hkl_trainings', 'delete_published_hkl_trainings', 'delete_private_hkl_trainings',
		);
	}

	/** Reihenfolge = Reihenfolge der Anzeige. */
	/** Alle Icon-Arten im Kalender: die drei Ausrüstungen plus Gäste (blaue Feder). */
	public static function anzeige_stati() {
		return self::stati() + array(
			'gast' => array(
				'label' => 'Gast im Schnuppertraining (braucht Leihmaterial)',
				'kurz'  => 'Gast',
				'farbe' => '#1565c0',
			),
		);
	}

	public static function stati() {
		return array(
			'voll'   => array(
				'label' => 'Volle Schutzausrüstung',
				'kurz'  => 'Volle Ausrüstung',
				'farbe' => '#2e7d32',
			),
			'maske'  => array(
				'label' => 'Nur Maske und Handschuhe',
				'kurz'  => 'Maske + Handschuhe',
				'farbe' => '#e3a600',
			),
			'keine'  => array(
				'label' => 'Keine Ausrüstung (brauche Leihausrüstung)',
				'kurz'  => 'Braucht Leihausrüstung',
				'farbe' => '#c62828',
			),
		);
	}

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'hkl_anmeldungen';
	}

	public static function gast_table() {
		global $wpdb;
		return $wpdb->prefix . 'hkl_gaeste';
	}

	public static function gaeste_for( $training_id ) {
		global $wpdb;
		$t = self::gast_table();
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE training_id = %d ORDER BY created_at ASC", $training_id ) ); // phpcs:ignore WordPress.DB
	}

	public static function gast_arten() {
		return array( 'schnupper' => 'Schnuppertraining', 'besuch' => 'Besuch' );
	}

	/** Auswahl beim Erfassen: Schlüssel => [Art, Ausrüstung, Beschriftung]. */
	public static function gast_optionen() {
		return array(
			'schnupper' => array( 'schnupper', '', 'Schnuppertraining (braucht Leihmaterial)' ),
			'voll'      => array( 'besuch', 'voll', 'Komplette Schutzausrüstung' ),
			'maske'     => array( 'besuch', 'maske', 'Nur Maske und Handschuhe' ),
			'keine'     => array( 'besuch', 'keine', 'Keine Ausrüstung (braucht Leihmaterial)' ),
		);
	}

	/** Icon eines Gastes: Schnuppertraining = blaue Feder, sonst seine Ausrüstung. */
	public static function gast_icon( $g ) {
		if ( 'schnupper' === $g->art ) {
			return 'gast';
		}
		if ( ! empty( $g->ausruestung ) && isset( self::stati()[ $g->ausruestung ] ) ) {
			return $g->ausruestung;
		}
		return ! empty( $g->eigene ) ? 'voll' : 'gast';
	}

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_cpt' ) );
		add_action( 'init', array( __CLASS__, 'maybe_upgrade' ), 20 );
		add_action( self::TAX . '_add_form_fields', array( __CLASS__, 'halle_felder_neu' ) );
		add_action( self::TAX . '_edit_form_fields', array( __CLASS__, 'halle_felder_bearbeiten' ) );
		add_action( 'created_' . self::TAX, array( __CLASS__, 'halle_speichern' ) );
		add_action( 'edited_' . self::TAX, array( __CLASS__, 'halle_speichern' ) );
		add_filter( 'manage_edit-' . self::TAX . '_columns', array( __CLASS__, 'halle_spalten' ) );
		add_filter( 'manage_' . self::TAX . '_custom_column', array( __CLASS__, 'halle_spalte_inhalt' ), 10, 3 );
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_meta_boxes' ) );
		add_action( 'save_post_' . self::CPT, array( __CLASS__, 'save_training' ), 10, 2 );
		add_action( 'before_delete_post', array( __CLASS__, 'on_delete_post' ) );
		add_action( 'delete_user', array( __CLASS__, 'on_delete_user' ) );
		add_filter( 'manage_' . self::CPT . '_posts_columns', array( __CLASS__, 'admin_columns' ) );
		add_action( 'manage_' . self::CPT . '_posts_custom_column', array( __CLASS__, 'admin_column_content' ), 10, 2 );
		add_filter( 'manage_edit-' . self::CPT . '_sortable_columns', array( __CLASS__, 'sortable_columns' ) );
		add_action( 'pre_get_posts', array( __CLASS__, 'admin_order' ) );
		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ) );
		add_action( 'admin_post_hkl_serie', array( __CLASS__, 'handle_serie' ) );
		add_action( 'admin_post_hkl_umbenennen', array( __CLASS__, 'handle_umbenennen' ) );
		add_action( 'admin_post_hkl_serie_loeschen', array( __CLASS__, 'handle_serie_loeschen' ) );

		add_action( 'admin_post_hkl_anmeldung', array( __CLASS__, 'handle_anmeldung' ) );
		add_action( 'admin_post_nopriv_hkl_anmeldung', array( __CLASS__, 'handle_nopriv' ) );
		add_action( 'admin_post_hkl_ausruestung', array( __CLASS__, 'handle_ausruestung' ) );

		add_action( 'show_user_profile', array( __CLASS__, 'profile_field' ) );
		add_action( 'edit_user_profile', array( __CLASS__, 'profile_field' ) );
		add_action( 'personal_options_update', array( __CLASS__, 'profile_save' ) );
		add_action( 'edit_user_profile_update', array( __CLASS__, 'profile_save' ) );

		add_filter( 'show_admin_bar', array( __CLASS__, 'hide_admin_bar' ) );

		add_shortcode( 'hkl_kalender', array( __CLASS__, 'shortcode_kalender' ) );
		add_shortcode( 'hkl_ausruestung', array( __CLASS__, 'shortcode_ausruestung' ) );
	}

	/* ------------------------------------------------------------------ *
	 * Installation
	 * ------------------------------------------------------------------ */

	public static function activate() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$table   = self::table();
		dbDelta(
			"CREATE TABLE {$table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				training_id bigint(20) unsigned NOT NULL,
				user_id bigint(20) unsigned NOT NULL,
				ausruestung varchar(20) NOT NULL,
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY training_user (training_id,user_id),
				KEY user_id (user_id)
			) {$charset};"
		);
		$gt = self::gast_table();
		dbDelta(
			"CREATE TABLE {$gt} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				training_id bigint(20) unsigned NOT NULL,
				name varchar(100) NOT NULL,
				art varchar(20) NOT NULL,
				eigene tinyint(1) NOT NULL DEFAULT 0,
				ausruestung varchar(20) NOT NULL DEFAULT '',
				erfasst_von bigint(20) unsigned NOT NULL DEFAULT 0,
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY training_id (training_id)
			) {$charset};"
		);

		self::setup_roles();
		HKL_Konto::seite_anlegen();
		HKL_Zahlungen::install();
		HKL_Inhalte::register();
		HKL_Bereich::seiten_anlegen();
		HKL_Beitritt::install();
		HKL_Verein::install();
		HKL_Inhalte::install();
		HKL_Kasse::install();
		HKL_Abgleich::install();
		update_option( 'hkl_trainings_version', self::VERSION );

		self::register_cpt();
		if ( ! get_option( 'hkl_serien_zugeordnet' ) ) {
			self::serien_zuordnen();
			update_option( 'hkl_serien_zugeordnet', '1' );
		}
		flush_rewrite_rules();
	}

	/** Rollen «Mitglied» und «Vorstand» anlegen bzw. aktualisieren. */
	public static function setup_roles() {
		if ( ! get_role( self::ROLE ) ) {
			add_role( self::ROLE, 'Mitglied', array( 'read' => true, self::CAP => true ) );
		}
		if ( ! get_role( self::ROLE_VS ) ) {
			add_role( self::ROLE_VS, 'Vorstand', array( 'read' => true ) );
		}
		// Mitglieder & Beiträge (HKL_Zahlungen::CAP) hat nur noch der Kassier (und der Administrator).
		$vorstand_caps = array_merge( array( 'read', self::CAP, self::CAP_VERW, 'list_users' ), self::termin_caps(), HKL_News::caps(), HKL_Inhalte::caps() );
		foreach ( array( self::ROLE_VS, 'administrator' ) as $r ) {
			$role = get_role( $r );
			if ( $role ) {
				foreach ( $vorstand_caps as $c ) {
					$role->add_cap( $c );
				}
			}
		}
		HKL_Kasse::rollen( $vorstand_caps );
	}

	/** Nach einem Plugin-Update (ZIP ersetzt) Rollen und Tabelle nachziehen. */
	public static function maybe_upgrade() {
		if ( get_option( 'hkl_trainings_version' ) !== self::VERSION ) {
			self::activate();
		}
	}

	/* ------------------------------------------------------------------ *
	 * Trainings (Beitragstyp)
	 * ------------------------------------------------------------------ */

	public static function register_cpt() {
		register_post_type(
			self::CPT,
			array(
				'labels'          => array(
					'name'               => 'Kalender',
					'singular_name'      => 'Termin',
					'menu_name'          => 'Kalender',
					'add_new'            => 'Termin erfassen',
					'add_new_item'       => 'Neuen Termin erfassen (Training oder Event)',
					'edit_item'          => 'Termin bearbeiten',
					'all_items'          => 'Alle Termine',
					'search_items'       => 'Termine suchen',
					'not_found'          => 'Keine Termine gefunden',
					'not_found_in_trash' => 'Keine Termine im Papierkorb',
				),
				'public'          => false,
				'show_ui'         => true,
				'show_in_menu'    => true,
				'menu_icon'       => 'dashicons-calendar-alt',
				'menu_position'   => 25,
				'supports'        => array( 'title' ),
				'capability_type' => array( 'hkl_training', 'hkl_trainings' ),
				'map_meta_cap'    => true,
			)
		);
		register_taxonomy(
			self::TAX,
			self::CPT,
			array(
				'labels'            => array(
					'name'          => 'Turnhallen',
					'singular_name' => 'Turnhalle',
					'menu_name'     => 'Turnhallen',
					'add_new_item'  => 'Neue Turnhalle hinzufügen',
					'edit_item'     => 'Turnhalle bearbeiten',
					'search_items'  => 'Turnhallen suchen',
					'not_found'     => 'Keine Turnhallen gefunden',
					'back_to_items' => '← Zurück zu den Turnhallen',
				),
				'public'            => false,
				'show_ui'           => true,
				'show_in_menu'      => true,
				'show_admin_column' => false,
				'hierarchical'      => false,
				'meta_box_cb'       => false,
				'rewrite'           => false,
				'capabilities'      => array(
					'manage_terms' => self::CAP_VERW,
					'edit_terms'   => self::CAP_VERW,
					'delete_terms' => self::CAP_VERW,
					'assign_terms' => 'edit_hkl_trainings',
				),
			)
		);
	}

	/* ---------------------------- Turnhallen ---------------------------- */

	public static function halle( $post_id ) {
		$terms = get_the_terms( $post_id, self::TAX );
		return ( $terms && ! is_wp_error( $terms ) ) ? $terms[0] : null;
	}

	public static function halle_farbe( $term_id ) {
		$f = (string) get_term_meta( $term_id, 'hkl_farbe', true );
		return $f ? $f : self::FARBE_STD;
	}

	/** Schriftfarbe passend zur Hintergrundfarbe: dunkel auf hellen Farben (z. B. Gelb), sonst weiss. */
	public static function text_farbe( $hex ) {
		$h = ltrim( (string) $hex, '#' );
		if ( 3 === strlen( $h ) ) {
			$h = $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2];
		}
		if ( 6 !== strlen( $h ) || ! ctype_xdigit( $h ) ) {
			return '#fff';
		}
		$l = 0.299 * hexdec( substr( $h, 0, 2 ) ) + 0.587 * hexdec( substr( $h, 2, 2 ) ) + 0.114 * hexdec( substr( $h, 4, 2 ) );
		return $l > 165 ? '#1f1f1f' : '#fff';
	}

	/** Inline-Stil mit Kalenderfarbe und passender Schriftfarbe. */
	public static function farb_stil( $post_id ) {
		$f = self::farbe( $post_id );
		return '--hkl-farbe:' . $f . ';--hkl-text:' . self::text_farbe( $f );
	}

	public static function farbe( $post_id ) {
		if ( 'event' === self::get_meta( $post_id )['typ'] ) {
			return self::FARBE_EVENT;
		}
		$h = self::halle( $post_id );
		return $h ? self::halle_farbe( $h->term_id ) : self::FARBE_STD;
	}

	public static function halle_felder_neu() {
		wp_nonce_field( 'hkl_halle', 'hkl_halle_nonce' );
		?>
		<div class="form-field"><label for="hkl_farbe">Farbe im Kalender</label>
			<input type="color" id="hkl_farbe" name="hkl_farbe" value="#1565c0" style="width:80px;height:36px"></div>
		<div class="form-field"><label for="hkl_adresse">Adresse</label>
			<input type="text" id="hkl_adresse" name="hkl_adresse" placeholder="Strasse, PLZ Ort"><p>Wird im Kalender öffentlich angezeigt.</p></div>
		<?php
	}

	public static function halle_felder_bearbeiten( $term ) {
		wp_nonce_field( 'hkl_halle', 'hkl_halle_nonce' );
		?>
		<tr class="form-field"><th><label for="hkl_farbe">Farbe im Kalender</label></th>
			<td><input type="color" id="hkl_farbe" name="hkl_farbe" value="<?php echo esc_attr( self::halle_farbe( $term->term_id ) ); ?>" style="width:80px;height:36px"></td></tr>
		<tr class="form-field"><th><label for="hkl_adresse">Adresse</label></th>
			<td><input type="text" id="hkl_adresse" name="hkl_adresse" value="<?php echo esc_attr( get_term_meta( $term->term_id, 'hkl_adresse', true ) ); ?>"></td></tr>
		<?php
	}

	public static function halle_speichern( $term_id ) {
		if ( ! isset( $_POST['hkl_halle_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['hkl_halle_nonce'] ), 'hkl_halle' ) || ! current_user_can( self::CAP_VERW ) ) {
			return;
		}
		$farbe = isset( $_POST['hkl_farbe'] ) ? sanitize_hex_color( wp_unslash( $_POST['hkl_farbe'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		update_term_meta( $term_id, 'hkl_farbe', $farbe ? $farbe : self::FARBE_STD );
		update_term_meta( $term_id, 'hkl_adresse', sanitize_text_field( wp_unslash( isset( $_POST['hkl_adresse'] ) ? $_POST['hkl_adresse'] : '' ) ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	}

	public static function halle_spalten( $cols ) {
		unset( $cols['description'], $cols['slug'], $cols['posts'] );
		$cols['hkl_farbe']   = 'Farbe';
		$cols['hkl_adresse'] = 'Adresse';
		return $cols;
	}

	public static function halle_spalte_inhalt( $out, $col, $term_id ) {
		if ( 'hkl_farbe' === $col ) {
			return '<span style="display:inline-block;width:28px;height:18px;border-radius:4px;background:' . esc_attr( self::halle_farbe( $term_id ) ) . '"></span>';
		}
		if ( 'hkl_adresse' === $col ) {
			return esc_html( get_term_meta( $term_id, 'hkl_adresse', true ) );
		}
		return $out;
	}

	/** Auswahlliste der Turnhallen. */
	public static function hallen_select( $name, $selected_id, $id = '' ) {
		$hallen = get_terms( array( 'taxonomy' => self::TAX, 'hide_empty' => false ) );
		$html   = '<select name="' . esc_attr( $name ) . '"' . ( $id ? ' id="' . esc_attr( $id ) . '"' : '' ) . '><option value="0">– keine / anderer Ort –</option>';
		foreach ( (array) $hallen as $h ) {
			$html .= '<option value="' . (int) $h->term_id . '"' . selected( (int) $selected_id, (int) $h->term_id, false ) . '>' . esc_html( $h->name ) . '</option>';
		}
		if ( current_user_can( self::CAP_VERW ) ) {
			$html .= '<option value="neu">➕ Neue Turnhalle erfassen …</option>';
		}
		return $html . '</select>';
	}

	public static function get_meta( $post_id ) {
		return array(
			'datum'    => (string) get_post_meta( $post_id, '_hkl_datum', true ),
			'beginn'   => (string) get_post_meta( $post_id, '_hkl_beginn', true ),
			'ende'     => (string) get_post_meta( $post_id, '_hkl_ende', true ),
			'ort'      => (string) get_post_meta( $post_id, '_hkl_ort', true ),
			'hinweis'  => (string) get_post_meta( $post_id, '_hkl_hinweis', true ),
			'abgesagt' => (bool) get_post_meta( $post_id, '_hkl_abgesagt', true ),
			'typ'      => 'event' === get_post_meta( $post_id, '_hkl_typ', true ) ? 'event' : 'training',
			'link'     => (string) get_post_meta( $post_id, '_hkl_link', true ),
			'bis'      => (string) get_post_meta( $post_id, '_hkl_datum_bis', true ),
			'speziell' => (bool) get_post_meta( $post_id, '_hkl_speziell', true ),
			'serie'    => (string) get_post_meta( $post_id, '_hkl_serie', true ),
		);
	}

	/* ------------------------------------------------------------------ *
	 * Serien
	 * ------------------------------------------------------------------ */

	public static function neue_serie() {
		return substr( md5( wp_generate_uuid4() ), 0, 12 );
	}

	/** Alle Termine einer Serie (ohne Papierkorb), nach Datum sortiert. */
	public static function serie_termine( $serie ) {
		if ( '' === (string) $serie ) {
			return array();
		}
		return get_posts(
			array(
				'post_type'   => self::CPT,
				'post_status' => array( 'publish', 'pending', 'draft', 'future', 'private' ),
				'numberposts' => -1,
				'fields'      => 'ids',
				'meta_key'    => '_hkl_start', // phpcs:ignore WordPress.DB.SlowDBQuery
				'orderby'     => 'meta_value',
				'order'       => 'ASC',
				'meta_query'  => array( array( 'key' => '_hkl_serie', 'value' => (string) $serie ) ), // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
	}

	/**
	 * Änderung eines Termins auf weitere Termine der Serie übertragen.
	 * $umfang: 'alle' oder 'folgende' (dieser und alle späteren). Ein geändertes Datum verschiebt die anderen Termine um gleich viele Tage.
	 */
	public static function serie_anwenden( $id, $daten, $titel, $alt_datum, $umfang ) {
		$m = self::get_meta( $id );
		if ( '' === $m['serie'] || ! in_array( $umfang, array( 'alle', 'folgende' ), true ) ) {
			return 0;
		}
		$tz    = wp_timezone();
		$a     = DateTimeImmutable::createFromFormat( '!Y-m-d', (string) $alt_datum, $tz );
		$b     = DateTimeImmutable::createFromFormat( '!Y-m-d', (string) $daten['datum'], $tz );
		$delta = ( $a && $b ) ? (int) round( ( $b->getTimestamp() - $a->getTimestamp() ) / DAY_IN_SECONDS ) : 0;
		$n     = 0;
		foreach ( self::serie_termine( $m['serie'] ) as $tid ) {
			if ( (int) $tid === (int) $id || ! current_user_can( 'edit_post', $tid ) ) {
				continue;
			}
			$tm = self::get_meta( $tid );
			if ( 'folgende' === $umfang && $tm['datum'] < (string) $alt_datum ) {
				continue;
			}
			$d = $tm['datum'];
			if ( $delta && $d ) {
				$dt = DateTimeImmutable::createFromFormat( '!Y-m-d', $d, $tz );
				$d  = $dt ? $dt->modify( ( $delta > 0 ? '+' : '' ) . $delta . ' days' )->format( 'Y-m-d' ) : $d;
			}
			$neu             = $daten;
			$neu['datum']    = $d;
			$neu['abgesagt'] = $tm['abgesagt'];
			$neu['bis']      = '';
			wp_update_post( array( 'ID' => $tid, 'post_title' => $titel ) );
			self::save_meta( $tid, $neu );
			$n++;
		}
		return $n;
	}

	/** Ganze Serie (oder diesen und alle folgenden Termine) in den Papierkorb legen. */
	public static function serie_loeschen( $id, $umfang = 'alle' ) {
		$m = self::get_meta( $id );
		if ( '' === $m['serie'] ) {
			return 0;
		}
		$n = 0;
		foreach ( self::serie_termine( $m['serie'] ) as $tid ) {
			if ( 'folgende' === $umfang && self::get_meta( $tid )['datum'] < $m['datum'] ) {
				continue;
			}
			if ( current_user_can( 'delete_post', $tid ) && wp_trash_post( $tid ) ) {
				$n++;
			}
		}
		return $n;
	}

	/** Bestehende Termine ohne Serien-Kennung zu Serien zusammenfassen (gleicher Titel, Wochentag, Beginn und Ort). */
	public static function serien_zuordnen() {
		$ids    = get_posts( array( 'post_type' => self::CPT, 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) );
		$gruppe = array();
		foreach ( $ids as $id ) {
			$m = self::get_meta( $id );
			if ( '' !== $m['serie'] || 'event' === $m['typ'] || ! $m['datum'] ) {
				continue;
			}
			$h   = self::halle( $id );
			$key = get_post_field( 'post_title', $id ) . '|' . gmdate( 'N', strtotime( $m['datum'] ) ) . '|' . $m['beginn'] . '|' . ( $h ? $h->term_id : $m['ort'] );
			$gruppe[ $key ][] = $id;
		}
		foreach ( $gruppe as $liste ) {
			if ( count( $liste ) < 2 ) {
				continue;
			}
			$s = self::neue_serie();
			foreach ( $liste as $id ) {
				update_post_meta( $id, '_hkl_serie', $s );
			}
		}
	}

	/** Startzeit als DateTimeImmutable in der Zeitzone der Website (oder null). */
	public static function start_dt( $post_id ) {
		$m = self::get_meta( $post_id );
		if ( ! $m['datum'] ) {
			return null;
		}
		$zeit = $m['beginn'] ? $m['beginn'] : '00:00';
		$dt   = DateTimeImmutable::createFromFormat( 'Y-m-d H:i', $m['datum'] . ' ' . $zeit, wp_timezone() );
		return $dt ? $dt : null;
	}

	public static function is_open( $post_id ) {
		$m = self::get_meta( $post_id );
		if ( $m['abgesagt'] || 'publish' !== get_post_status( $post_id ) ) {
			return false;
		}
		$start = self::start_dt( $post_id );
		return $start && $start->getTimestamp() > time();
	}

	public static function save_meta( $post_id, $data ) {
		$datum  = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $data['datum'] ) ? $data['datum'] : '';
		$beginn = preg_match( '/^\d{2}:\d{2}$/', $data['beginn'] ) ? $data['beginn'] : '';
		$ende   = preg_match( '/^\d{2}:\d{2}$/', $data['ende'] ) ? $data['ende'] : '';
		update_post_meta( $post_id, '_hkl_datum', $datum );
		update_post_meta( $post_id, '_hkl_beginn', $beginn );
		update_post_meta( $post_id, '_hkl_ende', $ende );
		update_post_meta( $post_id, '_hkl_ort', sanitize_text_field( $data['ort'] ) );
		update_post_meta( $post_id, '_hkl_hinweis', sanitize_text_field( $data['hinweis'] ) );
		update_post_meta( $post_id, '_hkl_abgesagt', empty( $data['abgesagt'] ) ? '' : '1' );
		$typ = isset( $data['typ'] ) && 'event' === $data['typ'] ? 'event' : 'training';
		update_post_meta( $post_id, '_hkl_typ', $typ );
		update_post_meta( $post_id, '_hkl_link', isset( $data['link'] ) ? esc_url_raw( $data['link'], array( 'http', 'https' ) ) : '' );
		$bis = isset( $data['bis'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $data['bis'] ) && $data['bis'] > $datum ? $data['bis'] : '';
		update_post_meta( $post_id, '_hkl_datum_bis', $bis );
		if ( isset( $data['speziell'] ) ) {
			update_post_meta( $post_id, '_hkl_speziell', $data['speziell'] ? '1' : '' );
		}
		if ( isset( $data['serie'] ) ) {
			update_post_meta( $post_id, '_hkl_serie', (string) $data['serie'] );
		}
		if ( isset( $data['halle'] ) ) {
			$halle = (int) $data['halle'];
			wp_set_object_terms( $post_id, $halle ? array( $halle ) : array(), self::TAX );
		}
		// Sortierschlüssel, z.B. "2027-01-12 19:00".
		update_post_meta( $post_id, '_hkl_start', $datum ? $datum . ' ' . ( $beginn ? $beginn : '00:00' ) : '' );
	}

	public static function add_meta_boxes() {
		add_meta_box( 'hkl_training_daten', 'Datum, Zeit und Ort', array( __CLASS__, 'metabox_daten' ), self::CPT, 'normal', 'high' );
		add_meta_box( 'hkl_training_anmeldungen', 'Anmeldungen', array( __CLASS__, 'metabox_anmeldungen' ), self::CPT, 'normal', 'default' );
	}

	public static function metabox_daten( $post ) {
		$m = self::get_meta( $post->ID );
		wp_nonce_field( 'hkl_training_save', 'hkl_training_nonce' );
		?>
		<?php $h = self::halle( $post->ID ); ?>
		<table class="form-table">
			<tr><th>Art</th>
				<td><label><input type="radio" name="hkl[typ]" value="training" <?php checked( $m['typ'], 'training' ); ?>> Training</label> &nbsp;
					<label><input type="radio" name="hkl[typ]" value="event" <?php checked( $m['typ'], 'event' ); ?>> Event / Turnier</label></td></tr>
			<tr><th><label for="hkl_datum">Datum</label></th>
				<td><input type="date" id="hkl_datum" name="hkl[datum]" value="<?php echo esc_attr( $m['datum'] ); ?>" required>
					bis <input type="date" name="hkl[bis]" value="<?php echo esc_attr( $m['bis'] ); ?>"> <span class="description">(nur bei mehrtägigen Events)</span></td></tr>
			<tr><th><label for="hkl_beginn">Zeit</label></th>
				<td><input type="time" id="hkl_beginn" name="hkl[beginn]" value="<?php echo esc_attr( $m['beginn'] ); ?>"> bis
					<input type="time" id="hkl_ende" name="hkl[ende]" value="<?php echo esc_attr( $m['ende'] ); ?>"></td></tr>
			<tr><th><label for="hkl_halle">Turnhalle</label></th>
				<td><?php echo self::hallen_select( 'hkl[halle]', $h ? $h->term_id : 0, 'hkl_halle' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
					<p class="description">Bestimmt die Farbe des Trainings im Kalender.</p></td></tr>
			<tr><th><label for="hkl_ort">Anderer Ort</label></th>
				<td><input type="text" class="regular-text" id="hkl_ort" name="hkl[ort]" value="<?php echo esc_attr( $m['ort'] ); ?>" placeholder="z.B. Stadthalle Bern (für Events)"></td></tr>
			<tr><th><label for="hkl_link">Website Veranstalter</label></th>
				<td><input type="url" class="regular-text" id="hkl_link" name="hkl[link]" value="<?php echo esc_attr( $m['link'] ); ?>" placeholder="https://…"> <span class="description">(für Events und Turniere)</span></td></tr>
			<tr><th><label for="hkl_hinweis">Hinweis (öffentlich)</label></th>
				<td><input type="text" class="large-text" id="hkl_hinweis" name="hkl[hinweis]" value="<?php echo esc_attr( $m['hinweis'] ); ?>" placeholder="z.B. Schwerpunkt Langschwert, Probetraining möglich"></td></tr>
			<tr><th>Status</th>
				<td><label><input type="checkbox" name="hkl[abgesagt]" value="1" <?php checked( $m['abgesagt'] ); ?>> Training ist abgesagt</label><br>
					<label><input type="hidden" name="hkl[speziell_feld]" value="1"><input type="checkbox" name="hkl[speziell]" value="1" <?php checked( $m['speziell'] ); ?>> ⭐ Speziell (im Kalender gold eingerahmt mit Stern)</label></td></tr>
			<?php if ( '' !== $m['serie'] && 'training' === $m['typ'] ) : ?>
				<?php $anz = count( self::serie_termine( $m['serie'] ) ); ?>
			<tr><th>Serie</th>
				<td><p>Dieser Termin gehört zu einer Serie mit <?php echo (int) $anz; ?> Terminen. Änderung speichern für:</p>
					<label><input type="radio" name="hkl[umfang]" value="diesen" checked> nur diesen Termin</label><br>
					<label><input type="radio" name="hkl[umfang]" value="folgende"> diesen und alle folgenden</label><br>
					<label><input type="radio" name="hkl[umfang]" value="alle"> alle Termine der Serie</label>
					<p><a class="button button-link-delete" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=hkl_serie_loeschen&id=' . $post->ID ), 'hkl_serie_loeschen_' . $post->ID ) ); ?>" onclick="return confirm('Wirklich alle <?php echo (int) $anz; ?> Termine dieser Serie löschen? Sie landen im Papierkorb.')">Ganze Serie löschen</a></p></td></tr>
			<?php endif; ?>
		</table>
		<?php
	}

	public static function metabox_anmeldungen( $post ) {
		$rows = self::registrations_for( $post->ID );
		if ( ! $rows ) {
			echo '<p>Noch keine Anmeldungen.</p>';
			return;
		}
		$stati = self::stati();
		echo '<p>' . self::icons_html( self::counts_from_rows( $rows ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<table class="widefat striped"><thead><tr><th>Name</th><th>Ausrüstung</th><th>Angemeldet am</th></tr></thead><tbody>';
		foreach ( $rows as $r ) {
			$user  = get_userdata( (int) $r->user_id );
			$name  = $user ? $user->display_name : 'Gelöschter Benutzer';
			$label = isset( $stati[ $r->ausruestung ] ) ? $stati[ $r->ausruestung ]['label'] : $r->ausruestung;
			printf(
				'<tr><td>%s</td><td>%s %s</td><td>%s</td></tr>',
				esc_html( $name ),
				self::icon_svg( $r->ausruestung ), // phpcs:ignore WordPress.Security.EscapeOutput
				esc_html( $label ),
				esc_html( wp_date( 'd.m.Y H:i', strtotime( get_gmt_from_date( $r->created_at ) ) ) )
			);
		}
		echo '</tbody></table>';
	}

	public static function save_training( $post_id, $post ) {
		if ( ! isset( $_POST['hkl_training_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['hkl_training_nonce'] ), 'hkl_training_save' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$in = isset( $_POST['hkl'] ) && is_array( $_POST['hkl'] ) ? wp_unslash( $_POST['hkl'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		static $laeuft = false;
		if ( $laeuft ) {
			return; // wp_update_post für andere Serientermine löst diesen Hook erneut aus
		}
		$alt_datum = self::get_meta( $post_id )['datum'];
		$daten     = array(
				'datum'    => isset( $in['datum'] ) ? (string) $in['datum'] : '',
				'beginn'   => isset( $in['beginn'] ) ? (string) $in['beginn'] : '',
				'ende'     => isset( $in['ende'] ) ? (string) $in['ende'] : '',
				'ort'      => isset( $in['ort'] ) ? (string) $in['ort'] : '',
				'hinweis'  => isset( $in['hinweis'] ) ? (string) $in['hinweis'] : '',
				'abgesagt' => ! empty( $in['abgesagt'] ),
				'typ'      => isset( $in['typ'] ) ? (string) $in['typ'] : 'training',
				'link'     => isset( $in['link'] ) ? (string) $in['link'] : '',
				'bis'      => isset( $in['bis'] ) ? (string) $in['bis'] : '',
				'halle'    => isset( $in['halle'] ) ? (int) $in['halle'] : 0,
		);
		if ( isset( $in['speziell_feld'] ) ) {
			$daten['speziell'] = ! empty( $in['speziell'] );
		}
		self::save_meta( $post_id, $daten );
		$umfang = isset( $in['umfang'] ) ? sanitize_key( $in['umfang'] ) : '';
		if ( in_array( $umfang, array( 'alle', 'folgende' ), true ) && 'training' === $daten['typ'] ) {
			$laeuft = true;
			self::serie_anwenden( $post_id, $daten, get_post_field( 'post_title', $post_id ), $alt_datum, $umfang );
			$laeuft = false;
		}
	}

	public static function handle_serie_loeschen() {
		$id = isset( $_GET['id'] ) ? (int) $_GET['id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification
		check_admin_referer( 'hkl_serie_loeschen_' . $id );
		if ( self::CPT !== get_post_type( $id ) || ! current_user_can( 'delete_post', $id ) ) {
			wp_die( 'Keine Berechtigung.', 403 );
		}
		self::serie_loeschen( $id, 'alle' );
		wp_safe_redirect( admin_url( 'edit.php?post_type=' . self::CPT ) );
		exit;
	}

	public static function on_delete_post( $post_id ) {
		global $wpdb;
		if ( self::CPT === get_post_type( $post_id ) ) {
			$wpdb->delete( self::table(), array( 'training_id' => (int) $post_id ), array( '%d' ) );
		}
	}

	public static function on_delete_user( $user_id ) {
		global $wpdb;
		$wpdb->delete( self::table(), array( 'user_id' => (int) $user_id ), array( '%d' ) );
	}

	public static function admin_columns( $cols ) {
		$neu = array();
		foreach ( $cols as $k => $v ) {
			if ( 'date' === $k ) {
				continue;
			}
			$neu[ $k ] = $v;
			if ( 'title' === $k ) {
				$neu['hkl_start']       = 'Datum';
				$neu['hkl_typ']         = 'Art';
				$neu['hkl_ort']         = 'Ort';
				$neu['hkl_anmeldungen'] = 'Anmeldungen';
			}
		}
		return $neu;
	}

	public static function admin_column_content( $col, $post_id ) {
		$m = self::get_meta( $post_id );
		if ( 'hkl_start' === $col ) {
			$start = self::start_dt( $post_id );
			echo $start ? esc_html( self::datum_de( $start->getTimestamp(), '{tg}, {d.m.Y}' ) . ( $m['beginn'] ? ', ' . $m['beginn'] : '' ) ) : '–';
			if ( $m['abgesagt'] ) {
				echo ' <strong style="color:#c62828">(abgesagt)</strong>';
			}
		} elseif ( 'hkl_typ' === $col ) {
			printf( '<span style="display:inline-block;width:10px;height:10px;border-radius:50%%;background:%s"></span> %s', esc_attr( self::farbe( $post_id ) ), 'event' === $m['typ'] ? 'Event' : 'Training' );
		} elseif ( 'hkl_ort' === $col ) {
			$h = self::halle( $post_id );
			echo esc_html( $h ? $h->name : $m['ort'] );
		} elseif ( 'hkl_anmeldungen' === $col ) {
			$counts = self::counts_for( array( $post_id ) );
			echo self::icons_html( isset( $counts[ $post_id ] ) ? $counts[ $post_id ] : array(), true ); // phpcs:ignore WordPress.Security.EscapeOutput
		}
	}

	public static function sortable_columns( $cols ) {
		$cols['hkl_start'] = 'hkl_start';
		return $cols;
	}

	public static function admin_order( $q ) {
		if ( ! is_admin() || ! $q->is_main_query() || self::CPT !== $q->get( 'post_type' ) ) {
			return;
		}
		$orderby = $q->get( 'orderby' );
		if ( ! $orderby || 'hkl_start' === $orderby ) {
			$q->set( 'meta_key', '_hkl_start' );
			$q->set( 'orderby', 'meta_value' );
			if ( ! $q->get( 'order' ) || ! $orderby ) {
				$q->set( 'order', isset( $_GET['order'] ) ? ( 'asc' === strtolower( sanitize_key( $_GET['order'] ) ) ? 'ASC' : 'DESC' ) : 'DESC' ); // phpcs:ignore WordPress.Security.NonceVerification
			}
		}
	}

	/* ------------------------------------------------------------------ *
	 * Serien-Generator (z.B. jeden Dienstag 19:00–21:00)
	 * ------------------------------------------------------------------ */

	public static function admin_menu() {
		add_submenu_page( 'edit.php?post_type=' . self::CPT, 'Trainingsserie erstellen', 'Serie erstellen', 'edit_others_hkl_trainings', 'hkl-serie', array( __CLASS__, 'page_serie' ) );
	}

	public static function page_serie() {
		$tage = array( 1 => 'Montag', 2 => 'Dienstag', 3 => 'Mittwoch', 4 => 'Donnerstag', 5 => 'Freitag', 6 => 'Samstag', 7 => 'Sonntag' );
		?>
		<div class="wrap">
			<h1>Trainingsserie erstellen</h1>
			<?php if ( isset( $_GET['erstellt'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
				<div class="notice notice-success"><p><?php echo esc_html( (int) $_GET['erstellt'] ); // phpcs:ignore WordPress.Security.NonceVerification ?> Trainings wurden erstellt.</p></div>
			<?php endif; ?>
			<p>Erstellt für jeden passenden Wochentag im Zeitraum ein Training. Einzelne Termine kannst du danach normal bearbeiten, absagen oder löschen. Feiertage werden nicht automatisch ausgelassen.</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="hkl_serie">
				<?php wp_nonce_field( 'hkl_serie' ); ?>
				<table class="form-table">
					<tr><th><label for="titel">Titel</label></th><td><input type="text" class="regular-text" id="titel" name="titel" value="Training" required<?php echo HKL_Titel_Vorschlag::attr(); // phpcs:ignore ?>><?php echo HKL_Titel_Vorschlag::js(); // phpcs:ignore ?></td></tr>
					<tr><th><label for="wochentag">Wochentag</label></th><td><select id="wochentag" name="wochentag">
						<?php foreach ( $tage as $n => $t ) : ?>
							<option value="<?php echo (int) $n; ?>"><?php echo esc_html( $t ); ?></option>
						<?php endforeach; ?>
					</select></td></tr>
					<tr><th>Zeit</th><td><input type="time" name="beginn" required> bis <input type="time" name="ende"></td></tr>
					<tr><th><label for="halle">Turnhalle</label></th><td><?php echo self::hallen_select( 'halle', 0, 'halle' ); // phpcs:ignore WordPress.Security.EscapeOutput ?></td></tr>
					<tr><th>Zeitraum</th><td><input type="date" name="von" required> bis <input type="date" name="bis" required></td></tr>
					<tr><th>Speziell</th><td><label><input type="checkbox" name="speziell" value="1"> ⭐ Alle Termine als speziell markieren</label></td></tr>
					<tr id="hkl-vorschau-zeile" hidden><th>Termine <span id="hkl-vorschau-anz"></span></th><td><input type="hidden" name="liste" value=""><p class="description">Häkchen entfernen, um einzelne Daten auszulassen (z. B. Feiertage oder Ferien).</p><div id="hkl-vorschau" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:2px 12px;max-height:320px;overflow:auto;margin-top:6px"></div></td></tr>
				</table>
				<script>(function(){var f=document.currentScript.closest('form'),z=document.getElementById('hkl-vorschau-zeile'),l=document.getElementById('hkl-vorschau'),a=document.getElementById('hkl-vorschau-anz'),aus={};
				var tg=['So','Mo','Di','Mi','Do','Fr','Sa'],mt=['Jan.','Feb.','März','Apr.','Mai','Juni','Juli','Aug.','Sep.','Okt.','Nov.','Dez.'];
				function iso(d){return d.getFullYear()+'-'+('0'+(d.getMonth()+1)).slice(-2)+'-'+('0'+d.getDate()).slice(-2);}
				function zaehle(){a.textContent='('+l.querySelectorAll('input:checked').length+' von '+l.querySelectorAll('input').length+')';}
				function zeichne(){var v=f.von.value,b=f.bis.value,w=+f.wochentag.value%7;l.innerHTML='';if(!v||!b||b<v){z.hidden=true;f.liste.value='';return;}
				var d=new Date(v+'T12:00:00'),e=new Date(b+'T12:00:00'),n=0;while(d<=e&&n<120){if(d.getDay()===w){var k=iso(d),la=document.createElement('label'),c=document.createElement('input');c.type='checkbox';c.name='daten[]';c.value=k;c.checked=!aus[k];c.onchange=function(){aus[this.value]=!this.checked;zaehle();};la.appendChild(c);la.appendChild(document.createTextNode(' '+tg[d.getDay()]+', '+d.getDate()+'. '+mt[d.getMonth()]+' '+d.getFullYear()));l.appendChild(la);n++;}d.setDate(d.getDate()+1);}
				z.hidden=false;f.liste.value='1';zaehle();}
				['change','input'].forEach(function(ev){f.addEventListener(ev,function(e){if(e.target.name==='daten[]')return;zeichne();});});zeichne();})();</script>
				<?php submit_button( 'Serie erstellen' ); ?>
			</form>
			<?php
			global $wpdb;
			$titel_liste = $wpdb->get_results( $wpdb->prepare( "SELECT post_title, COUNT(*) AS n FROM {$wpdb->posts} WHERE post_type = %s AND post_status NOT IN ('trash','auto-draft') GROUP BY post_title ORDER BY post_title", self::CPT ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			?>
			<h2 id="umbenennen">Termine umbenennen</h2>
			<?php if ( isset( $_GET['umbenannt'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
				<div class="notice notice-success"><p><?php echo esc_html( (int) $_GET['umbenannt'] ); // phpcs:ignore WordPress.Security.NonceVerification ?> Termine wurden umbenannt.</p></div>
			<?php endif; ?>
			<p>Gibt allen Terminen mit demselben Titel auf einmal einen neuen Namen, z. B. einer ganzen Serie. Anmeldungen und alle anderen Angaben bleiben erhalten.</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="hkl_umbenennen">
				<?php wp_nonce_field( 'hkl_umbenennen' ); ?>
				<table class="form-table">
					<tr><th><label for="alt">Bisheriger Titel</label></th><td><select id="alt" name="alt" required>
						<?php foreach ( (array) $titel_liste as $t ) : ?>
							<option value="<?php echo esc_attr( $t->post_title ); ?>"><?php echo esc_html( $t->post_title . ' (' . (int) $t->n . ')' ); ?></option>
						<?php endforeach; ?>
					</select></td></tr>
					<tr><th><label for="neu">Neuer Titel</label></th><td><input type="text" class="regular-text" id="neu" name="neu" required></td></tr>
				</table>
				<?php submit_button( 'Alle umbenennen', 'secondary' ); ?>
			</form>
		</div>
		<?php
	}

	public static function handle_umbenennen() {
		if ( ! current_user_can( 'edit_others_hkl_trainings' ) ) {
			wp_die( 'Keine Berechtigung.', 403 );
		}
		check_admin_referer( 'hkl_umbenennen' );
		$alt = isset( $_POST['alt'] ) ? sanitize_text_field( wp_unslash( $_POST['alt'] ) ) : '';
		$neu = isset( $_POST['neu'] ) ? sanitize_text_field( wp_unslash( $_POST['neu'] ) ) : '';
		$n   = 0;
		if ( '' !== $alt && '' !== $neu && $alt !== $neu ) {
			$ids = get_posts( array( 'post_type' => self::CPT, 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids', 'title' => $alt ) );
			foreach ( $ids as $id ) {
				if ( get_the_title( $id ) !== $alt && get_post_field( 'post_title', $id ) !== $alt ) {
					continue;
				}
				if ( ! is_wp_error( wp_update_post( array( 'ID' => $id, 'post_title' => $neu ) ) ) ) {
					$n++;
				}
			}
		}
		wp_safe_redirect( admin_url( 'edit.php?post_type=' . self::CPT . '&page=hkl-serie&umbenannt=' . $n . '#umbenennen' ) );
		exit;
	}

	public static function handle_serie() {
		if ( ! current_user_can( 'edit_others_hkl_trainings' ) ) {
			wp_die( 'Keine Berechtigung.' );
		}
		check_admin_referer( 'hkl_serie' );
		$p     = wp_unslash( $_POST );
		$titel = sanitize_text_field( isset( $p['titel'] ) ? $p['titel'] : 'Training' );
		$tag   = isset( $p['wochentag'] ) ? max( 1, min( 7, (int) $p['wochentag'] ) ) : 1;
		$tz    = wp_timezone();
		$von   = DateTimeImmutable::createFromFormat( '!Y-m-d', isset( $p['von'] ) ? (string) $p['von'] : '', $tz );
		$bis   = DateTimeImmutable::createFromFormat( '!Y-m-d', isset( $p['bis'] ) ? (string) $p['bis'] : '', $tz );
		if ( ! $von || ! $bis || $bis < $von ) {
			wp_die( 'Bitte einen gültigen Zeitraum angeben.' );
		}
		$anzahl  = 0;
		$serie   = self::neue_serie();
		$mit_lst = ! empty( $p['liste'] );
		$gewahlt = isset( $p['daten'] ) ? array_map( 'strval', (array) $p['daten'] ) : array();
		for ( $d = $von; $d <= $bis && $anzahl < 120; $d = $d->modify( '+1 day' ) ) {
			if ( (int) $d->format( 'N' ) !== $tag || ( $mit_lst && ! in_array( $d->format( 'Y-m-d' ), $gewahlt, true ) ) ) {
				continue;
			}
			$id = wp_insert_post(
				array(
					'post_type'   => self::CPT,
					'post_status' => 'publish',
					'post_title'  => $titel,
				)
			);
			if ( $id && ! is_wp_error( $id ) ) {
				self::save_meta(
					$id,
					array(
						'datum'    => $d->format( 'Y-m-d' ),
						'beginn'   => isset( $p['beginn'] ) ? (string) $p['beginn'] : '',
						'ende'     => isset( $p['ende'] ) ? (string) $p['ende'] : '',
						'ort'      => '',
						'hinweis'  => '',
						'abgesagt' => false,
						'typ'      => 'training',
						'halle'    => isset( $p['halle'] ) ? (int) $p['halle'] : 0,
						'speziell' => ! empty( $p['speziell'] ),
						'serie'    => $serie,
					)
				);
				$anzahl++;
			}
		}
		wp_safe_redirect( admin_url( 'edit.php?post_type=' . self::CPT . '&page=hkl-serie&erstellt=' . $anzahl ) );
		exit;
	}

	/* ------------------------------------------------------------------ *
	 * Anmeldungen (Datenzugriff)
	 * ------------------------------------------------------------------ */

	public static function registrations_for( $training_id ) {
		global $wpdb;
		$t = self::table();
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE training_id = %d ORDER BY created_at ASC", $training_id ) ); // phpcs:ignore WordPress.DB
	}

	public static function counts_from_rows( $rows ) {
		$c = array();
		foreach ( $rows as $r ) {
			$c[ $r->ausruestung ] = ( isset( $c[ $r->ausruestung ] ) ? $c[ $r->ausruestung ] : 0 ) + 1;
		}
		return $c;
	}

	/** @return array training_id => [status => anzahl] */
	public static function counts_for( $ids ) {
		global $wpdb;
		$ids = array_filter( array_map( 'intval', $ids ) );
		if ( ! $ids ) {
			return array();
		}
		$t    = self::table();
		$in   = implode( ',', $ids );
		$rows = $wpdb->get_results( "SELECT training_id, ausruestung, COUNT(*) AS n FROM {$t} WHERE training_id IN ({$in}) GROUP BY training_id, ausruestung" ); // phpcs:ignore WordPress.DB
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$out[ (int) $r->training_id ][ $r->ausruestung ] = (int) $r->n;
		}
		$g     = self::gast_table();
		$gaeste = $wpdb->get_results( "SELECT training_id, art, ausruestung, eigene, COUNT(*) AS n FROM {$g} WHERE training_id IN ({$in}) GROUP BY training_id, art, ausruestung, eigene" ); // phpcs:ignore WordPress.DB
		foreach ( (array) $gaeste as $r ) {
			$k = self::gast_icon( $r );
			$t = (int) $r->training_id;
			$out[ $t ][ $k ] = ( isset( $out[ $t ][ $k ] ) ? $out[ $t ][ $k ] : 0 ) + (int) $r->n;
		}
		return $out;
	}

	/** @return array training_id => ausruestung (nur für den angegebenen Benutzer) */
	public static function user_registrations( $user_id, $ids ) {
		global $wpdb;
		$ids = array_filter( array_map( 'intval', $ids ) );
		if ( ! $user_id || ! $ids ) {
			return array();
		}
		$t    = self::table();
		$in   = implode( ',', $ids );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT training_id, ausruestung FROM {$t} WHERE user_id = %d AND training_id IN ({$in})", $user_id ) ); // phpcs:ignore WordPress.DB
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$out[ (int) $r->training_id ] = $r->ausruestung;
		}
		return $out;
	}

	public static function user_status( $user_id ) {
		$s = get_user_meta( $user_id, self::USER_META, true );
		return isset( self::stati()[ $s ] ) ? $s : '';
	}

	/* ------------------------------------------------------------------ *
	 * Formular-Verarbeitung
	 * ------------------------------------------------------------------ */

	private static function back( $msg, $anker = 'hkl-kalender' ) {
		$ziel = wp_get_referer();
		$ziel = $ziel ? $ziel : home_url( '/' );
		$ziel = remove_query_arg( 'hkl_msg', $ziel );
		wp_safe_redirect( add_query_arg( 'hkl_msg', $msg, $ziel ) . '#' . $anker );
		exit;
	}

	public static function handle_nopriv() {
		$ziel = wp_get_referer();
		wp_safe_redirect( HKL_Konto::login_url( $ziel ? $ziel : home_url( "/" ) ) );
		exit;
	}

	/** Deutsches Datum, unabhängig von der Spracheinstellung der Website. */
	public static function datum_de( $ts, $format ) {
		$tage   = array( 'Sonntag', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag' );
		$monate = array( '', 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember' );
		$w      = (int) wp_date( 'w', $ts );
		$n      = (int) wp_date( 'n', $ts );
		return strtr(
			$format,
			array(
				'{tag}'   => $tage[ $w ],
				'{tg}'    => mb_substr( $tage[ $w ], 0, 2 ),
				'{monat}' => $monate[ $n ],
				'{j}'     => wp_date( 'j', $ts ),
				'{d.m.Y}' => wp_date( 'd.m.Y', $ts ),
				'{Y}'     => wp_date( 'Y', $ts ),
			)
		);
	}

	public static function handle_anmeldung() {
		global $wpdb;
		$training_id = isset( $_POST['training_id'] ) ? (int) $_POST['training_id'] : 0;
		check_admin_referer( 'hkl_anmeldung_' . $training_id );
		if ( ! current_user_can( self::CAP ) ) {
			self::back( 'keinrecht' );
		}
		if ( self::CPT !== get_post_type( $training_id ) || ! self::is_open( $training_id ) ) {
			self::back( 'geschlossen' );
		}
		$user_id = get_current_user_id();
		$was     = isset( $_POST['was'] ) ? sanitize_key( $_POST['was'] ) : '';

		if ( 'abmelden' === $was ) {
			$wpdb->delete( self::table(), array( 'training_id' => $training_id, 'user_id' => $user_id ), array( '%d', '%d' ) );
			self::back( 'abgemeldet', 'hkl-t-' . $training_id );
		}

		// Ein-Klick-Anmeldung aus dem Monatsraster: danach im Raster bleiben.
		$anker  = ( isset( $_POST['anker'] ) && 'raster' === $_POST['anker'] ) ? 'hkl-raster' : 'hkl-t-' . $training_id;
		$status = isset( $_POST['ausruestung'] ) ? sanitize_key( $_POST['ausruestung'] ) : '';
		if ( ! isset( self::stati()[ $status ] ) ) {
			$status = self::user_status( $user_id );
		}
		if ( ! $status ) {
			self::back( 'status' );
		}
		if ( ! self::user_status( $user_id ) ) {
			// Erste Wahl wird als Standard im Profil gespeichert.
			update_user_meta( $user_id, self::USER_META, $status );
		}
		$t   = self::table();
		$neu = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t} WHERE training_id = %d AND user_id = %d", $training_id, $user_id ) ); // phpcs:ignore WordPress.DB
		if ( $neu ) {
			$wpdb->update( $t, array( 'ausruestung' => $status ), array( 'id' => (int) $neu ), array( '%s' ), array( '%d' ) );
			self::back( 'geaendert', $anker );
		}
		$wpdb->insert(
			$t,
			array(
				'training_id' => $training_id,
				'user_id'     => $user_id,
				'ausruestung' => $status,
				'created_at'  => current_time( 'mysql' ),
			),
			array( '%d', '%d', '%s', '%s' )
		);
		self::back( 'angemeldet', $anker );
	}

	public static function handle_ausruestung() {
		check_admin_referer( 'hkl_ausruestung' );
		if ( ! is_user_logged_in() ) {
			auth_redirect();
		}
		$status = isset( $_POST['ausruestung'] ) ? sanitize_key( $_POST['ausruestung'] ) : '';
		if ( isset( self::stati()[ $status ] ) ) {
			update_user_meta( get_current_user_id(), self::USER_META, $status );
		}
		self::back( 'gespeichert' );
	}

	/* ------------------------------------------------------------------ *
	 * Profil im WordPress-Backend
	 * ------------------------------------------------------------------ */

	public static function profile_field( $user ) {
		$akt = self::user_status( $user->ID );
		?>
		<h2>Fechtausrüstung</h2>
		<table class="form-table"><tr><th>Eigene Ausrüstung</th><td>
			<?php wp_nonce_field( 'hkl_profil', 'hkl_profil_nonce' ); ?>
			<?php foreach ( self::stati() as $k => $s ) : ?>
				<label style="display:block;margin-bottom:4px"><input type="radio" name="hkl_ausruestung" value="<?php echo esc_attr( $k ); ?>" <?php checked( $akt, $k ); ?>> <?php echo esc_html( $s['label'] ); ?></label>
			<?php endforeach; ?>
		</td></tr></table>
		<?php
	}

	public static function profile_save( $user_id ) {
		if ( ! current_user_can( 'edit_user', $user_id ) || ! isset( $_POST['hkl_profil_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['hkl_profil_nonce'] ), 'hkl_profil' ) ) {
			return;
		}
		$status = isset( $_POST['hkl_ausruestung'] ) ? sanitize_key( $_POST['hkl_ausruestung'] ) : '';
		if ( isset( self::stati()[ $status ] ) ) {
			update_user_meta( $user_id, self::USER_META, $status );
		}
	}

	public static function hide_admin_bar( $show ) {
		if ( is_user_logged_in() && ! current_user_can( 'edit_posts' ) && ! current_user_can( 'edit_hkl_trainings' ) && ! current_user_can( 'edit_hkl_newss' ) ) {
			return false;
		}
		return $show;
	}

	/* ------------------------------------------------------------------ *
	 * Darstellung
	 * ------------------------------------------------------------------ */

	public static function icon_svg( $status ) {
		$stati = self::anzeige_stati();
		if ( ! isset( $stati[ $status ] ) ) {
			return '';
		}
		$paths = array(
			// Weisser Brustharnisch im grünen Kreis = volle Schutzausrüstung.
			'voll'  => '<circle cx="12" cy="12" r="11.2" fill="currentColor" stroke="#fff" stroke-width="1"/><svg x="4.6" y="4.6" width="14.8" height="14.8" viewBox="100 90 1000 1080"><path d="M250 190 425 125Q600 325 775 125L950 190V250C880 400 930 440 1045 495L1050 550Q1050 750 990 880L1025 970V1025Q600 1150 175 1025V970L210 880Q150 750 150 550L155 495C270 440 320 400 250 250Z" fill="#fff"/><path d="M600 270V870M250 860Q600 960 950 860M200 968Q600 1060 1000 968" fill="none" stroke="currentColor" stroke-width="55" stroke-linecap="round"/></svg>',
			// Weisse Fechtmaske im gelben Kreis = nur Maske und Handschuhe.
			'maske' => '<circle cx="12" cy="12" r="11.2" fill="currentColor" stroke="#fff" stroke-width="1"/><svg x="3.3" y="3.3" width="17.4" height="17.4" viewBox="235 140 470 630"><path d="M400 160C470 155 540 165 580 180L680 212 640 232 615 225C640 270 645 330 640 380L650 385 640 520C625 620 560 700 420 745 395 720 380 660 360 590 300 560 265 470 270 370 275 240 330 165 400 160Z" fill="#fff"/><ellipse cx="402" cy="372" rx="76" ry="168" transform="rotate(-6 402 372)" fill="currentColor"/><path d="M520 388 648 384" stroke="currentColor" stroke-width="22" stroke-linecap="round"/></svg>',
			// Weisser Kleiderbügel im roten Kreis = braucht Leihausrüstung.
			'keine' => '<circle cx="12" cy="12" r="11.2" fill="currentColor" stroke="#fff" stroke-width="1"/><path d="M10.2 7.3a1.8 1.8 0 1 1 2.6 1.6c-.5.3-.8.7-.8 1.2v.6m0 0-6.3 4.6c-.5.4-.2 1.2.4 1.2h11.8c.6 0 .9-.8.4-1.2L12 10.7" fill="none" stroke="#fff" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>',
			// Weisse Feder im blauen Kreis = Gast (Schnuppertraining oder Besuch) ohne eigene Ausrüstung.
			'gast'  => '<circle cx="12" cy="12" r="11.2" fill="currentColor" stroke="#fff" stroke-width="1"/><path d="M17.6 5.2C12.6 5.4 8.9 8.6 8.2 13.6L7.9 16l2.3-.5c4.6-1 7.4-4.9 7.4-10.3z" fill="#fff"/><path d="M6.4 18.4 15 8.6" fill="none" stroke="currentColor" stroke-width="1.1" stroke-linecap="round"/><path d="M6.2 18.6 8.6 15.9" fill="none" stroke="#fff" stroke-width="1.4" stroke-linecap="round"/>',
		);
		return sprintf(
			'<svg class="hkl-icon hkl-icon-%1$s" viewBox="0 0 24 24" width="22" height="22" style="color:%2$s" role="img" aria-label="%3$s"><title>%3$s</title>%4$s</svg>',
			esc_attr( $status ),
			esc_attr( $stati[ $status ]['farbe'] ),
			esc_attr( $stati[ $status ]['kurz'] ),
			str_replace( 'currentColor', $stati[ $status ]['farbe'], $paths[ $status ] ) // feste Farbe, damit Theme-/Kästchenfarben nichts überschreiben
		);
	}

	/** Icons in der Anzahl der Anmeldungen pro Kategorie. */
	/** Namen der Angemeldeten pro Ausrüstungs-Icon (für Tooltips). */
	public static function namen_for( $id ) {
		$out = array();
		foreach ( self::registrations_for( $id ) as $r ) {
			$u = get_userdata( (int) $r->user_id );
			$out[ $r->ausruestung ][] = $u ? $u->display_name : 'Gelöschter Benutzer';
		}
		foreach ( self::gaeste_for( $id ) as $g ) {
			$out[ self::gast_icon( $g ) ][] = $g->name . ' (Gast)';
		}
		return $out;
	}

	/** Namen sehen nur Mitglieder, die selbst angemeldet sind, und der Vorstand (wie bei «Wer kommt?»). */
	private static function namen_ctx( $id, $ctx ) {
		if ( empty( $ctx['mitgl'] ) || ! ( isset( $ctx['meine'][ $id ] ) || current_user_can( self::CAP_VERW ) ) ) {
			return null;
		}
		return self::namen_for( $id );
	}

	private static function tipp( $n, $kurz, $namen, $k ) {
		$t = $n . '× ' . $kurz;
		if ( is_array( $namen ) && ! empty( $namen[ $k ] ) ) {
			$t .= ': ' . implode( ', ', $namen[ $k ] );
		}
		return $t;
	}

	public static function icons_html( $counts, $kompakt = false, $namen = null ) {
		$total = array_sum( $counts );
		if ( ! $total ) {
			return '<span class="hkl-leer">Noch keine Anmeldungen</span>';
		}
		$html = '<span class="hkl-icons">';
		foreach ( self::anzeige_stati() as $k => $s ) {
			$n = isset( $counts[ $k ] ) ? (int) $counts[ $k ] : 0;
			if ( ! $n ) {
				continue;
			}
			$html .= '<span class="hkl-gruppe" title="' . esc_attr( self::tipp( $n, $s['kurz'], $namen, $k ) ) . '">';
			$html .= '<span class="hkl-zahl">' . $n . '×</span>' . self::icon_svg( $k );
			$html .= '</span>';
		}
		$html .= '<span class="hkl-total">' . $total . ' angemeldet</span></span>';
		return $html;
	}

	private static function styles() {
		static $done = false;
		if ( $done ) {
			return '';
		}
		$done = true;
		return '<style>
.hkl-kalender{box-sizing:border-box;width:min(1400px,calc(100vw - 32px))!important;max-width:none!important;position:relative;left:50%;transform:translateX(-50%)}
.hkl-kalender.hkl-zentriert{left:auto!important;transform:none!important}
.hkl-kalender .hkl-info-zeile{text-align:center}
.hkl-kalender .hkl-info-unten{display:flex;justify-content:flex-end;margin:.6em 0 0}
.hkl-kalender .hkl-ansicht{display:flex;justify-content:flex-end;gap:0;margin:0 0 .6em}
.hkl-kalender .hkl-ansicht a{border:1px solid #1565c0;color:#1565c0!important;padding:4px 12px;font-size:.9em;text-decoration:none!important;background:#fff}
.hkl-kalender .hkl-ansicht a:first-child{border-radius:16px 0 0 16px}
.hkl-kalender .hkl-ansicht a:last-child{border-radius:0 16px 16px 0;border-left:0}
.hkl-kalender .hkl-ansicht a.aktiv{background:#1565c0;color:#fff!important}
.hkl-kalender .hkl-tag[data-tag]{cursor:pointer}
.hkl-kalender .hkl-tag[data-tag]:hover{background:#f3f8fd}
.hkl-kalender .hkl-tag.hkl-gewaehlt{background:#e3f0fc;box-shadow:inset 0 0 0 2px #1565c0}
.hkl-kalender a.hkl-chip.hkl-gewaehlt{outline:3px solid #1565c0;outline-offset:1px}
.hkl-kalender .hkl-detail{margin:.8em 0 1.5em}
.hkl-kalender .hkl-detail-leer{color:#666!important;font-size:.92em;text-align:center;margin:.4em 0}
.hkl-kalender .hkl-tag-kopf{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin:0 0 .6em}
.hkl-kalender .hkl-tag-kopf button{padding:5px 12px;font-size:.9em}
.hkl-kalender .hkl-form button[value=anmelden],.hkl-kalender .hkl-form button[value=abmelden]{background:#2e7d32!important;color:#fff!important;border:1px solid #2e7d32!important;font-weight:700;padding:8px 18px}
.hkl-kalender .hkl-li-wrap{margin:0 0 4px}
.hkl-kalender button.hkl-li{display:grid!important;grid-template-columns:6.5em 3.5em 1fr auto;gap:8px;align-items:center;width:100%!important;max-width:none!important;box-sizing:border-box;text-align:left;background:#fff!important;color:#1f1f1f!important;border:1px solid #e0e0e0!important;border-left:6px solid var(--hkl-farbe)!important;border-radius:6px;padding:8px 10px;font:inherit;font-size:.95em;cursor:pointer;text-transform:none;letter-spacing:0}
.hkl-kalender button.hkl-li:hover{background:#f5f9fd!important}
.hkl-kalender .hkl-li-wrap.hkl-offen>button.hkl-li{background:#e3f0fc!important;border-color:#1565c0!important;border-left-color:var(--hkl-farbe)!important;font-weight:600}
.hkl-kalender .hkl-li-speziell{box-shadow:0 0 0 2px #d4a017,0 0 0 3.5px #1f1f1f}
.hkl-kalender .hkl-li-stern{color:#ffc400!important;-webkit-text-stroke:1px #1f1f1f;paint-order:stroke fill;font-size:1.2em}
.hkl-kalender .hkl-li-n{font-size:.85em;color:#555!important;white-space:nowrap}
.hkl-kalender .hkl-li-abgesagt .hkl-li-titel{text-decoration:line-through;color:#888!important}
.hkl-kalender .hkl-li-det{margin:4px 0 10px 12px}
@media (max-width:600px){.hkl-kalender button.hkl-li{grid-template-columns:5.5em 3em 1fr auto;font-size:.9em;gap:6px}}
.hkl-kalender .hkl-info-unten{align-items:flex-start}
.hkl-kalender .hkl-info-unten .hkl-info{display:flex!important;flex-direction:column;align-items:flex-end}
.hkl-kalender .hkl-info-unten .hkl-info .hkl-info-pop{position:static!important;margin-top:6px;max-height:none!important;overflow:visible!important;text-align:left}
.hkl-kalender .hkl-training,.hkl-kalender .hkl-verwaltung,.hkl-kalender .hkl-meldung{max-width:none}
.hkl-monat{margin:1.6em 0 .6em;font-size:1.2em}
.hkl-training{border:1px solid #ddd;border-left:6px solid var(--hkl-farbe,#455a64);border-radius:8px;padding:12px 14px;margin:0 0 10px;background:#fff}
.hkl-training.hkl-event{background:#faf5fc}
.hkl-typ{display:inline-block;color:var(--hkl-text,#fff);background:var(--hkl-farbe);border-radius:4px;padding:0 7px;font-size:.8em;font-weight:600;letter-spacing:.02em}
.hkl-link a{font-weight:600}
.hkl-punkt{display:inline-block;width:12px;height:12px;border-radius:50%;margin-right:5px;vertical-align:-1px}
.hkl-training.hkl-abgesagt{opacity:.6}
.hkl-kopf{display:flex;flex-wrap:wrap;gap:4px 14px;align-items:baseline}
.hkl-datum{font-weight:700}
.hkl-titel{font-weight:600}
.hkl-ort,.hkl-hinweis{color:#555;font-size:.92em}
.hkl-icons{display:flex;flex-wrap:wrap;align-items:center;gap:2px 10px;margin-top:8px}
.hkl-gruppe{display:inline-flex;flex-wrap:wrap;gap:2px;align-items:center}
.hkl-icon{display:inline-block;vertical-align:middle;flex:none}
.hkl-zahl{font-weight:600;margin-right:2px}
.hkl-total,.hkl-leer{color:#666;font-size:.9em}
.hkl-login{font-size:.85em;text-align:right;margin-top:1em}
.hkl-kalender .hkl-nav{display:flex!important;align-items:center;justify-content:center;gap:14px;margin:1em 0 .6em}
.hkl-nav-titel{margin:0!important;min-width:9em;text-align:center;font-size:1.6em}
.hkl-kalender .hkl-nav-btn{display:inline-flex;align-items:center;justify-content:center;width:34px;height:34px;border-radius:50%;border:1px solid currentColor;text-decoration:none;font-size:1.3em;line-height:1}
.hkl-nav-heute{font-size:.9em}
.hkl-kalender .hkl-raster{display:grid!important;grid-template-columns:repeat(7,minmax(0,1fr));border:1px solid #ccc;border-radius:8px;overflow:hidden;background:#fff;color:#1f1f1f!important;margin-bottom:1.5em}
.hkl-kalender .hkl-raster *{color:inherit}
.hkl-wt{background:#eceff1;font-weight:700;font-size:.9em;text-align:center;padding:8px 0;border-bottom:1px solid #ccc}
.hkl-tag{min-height:128px;border-right:1px solid #e3e3e3;border-bottom:1px solid #e3e3e3;padding:3px 4px;display:flex;flex-direction:column;gap:3px;min-width:0}
.hkl-tag:nth-child(7n){border-right:0}
.hkl-tag.hkl-fremd{background:#f6f6f6}
.hkl-tag.hkl-fremd .hkl-tagnr{color:#aaa!important}
.hkl-tag.hkl-vorbei .hkl-chip{opacity:.55}
.hkl-tagnr{font-size:.8em;font-weight:600;align-self:flex-end;width:24px;height:24px;display:flex;align-items:center;justify-content:center;border-radius:50%}
.hkl-tag.hkl-heute .hkl-tagnr{background:#c62828;color:#fff!important}
.hkl-kalender a.hkl-chip{display:block;background:var(--hkl-farbe);color:var(--hkl-text,#fff)!important;border-radius:4px;padding:2px 5px;font-size:.86em;line-height:1.3;text-decoration:none!important;white-space:normal;overflow:hidden;overflow-wrap:anywhere;-webkit-hyphens:auto;hyphens:auto}
.hkl-kalender a.hkl-chip *{color:var(--hkl-text,#fff)!important}
.hkl-chip-zeit{font-weight:700}
.hkl-chip-n{display:inline-block;background:rgba(255,255,255,.3);border-radius:8px;padding:0 5px;font-weight:700}
.hkl-kalender a.hkl-chip.hkl-chip-abgesagt{background:#9e9e9e!important;opacity:.85}
.hkl-kalender a.hkl-chip.hkl-chip-abgesagt,.hkl-kalender a.hkl-chip.hkl-chip-abgesagt *{text-decoration:line-through!important;text-decoration-thickness:2px!important}
.hkl-chip-ich{box-shadow:inset 0 0 0 2px #fff,0 0 0 1px var(--hkl-farbe)}
.hkl-kalender a.hkl-chip.hkl-chip-speziell{position:relative!important;overflow:visible!important;padding-right:14px;box-shadow:inset 0 0 0 1px #fff,0 0 0 2.5px #d4a017,0 0 0 4px #1f1f1f;margin:4px 4px 5px}
.hkl-kalender a.hkl-chip .hkl-chip-in{display:block;overflow:hidden}
.hkl-kalender a.hkl-chip.hkl-chip-speziell.hkl-chip-ich{box-shadow:inset 0 0 0 2px #fff,0 0 0 2.5px #d4a017,0 0 0 4px #1f1f1f}
.hkl-kalender .hkl-stern,.hkl-kalender a.hkl-chip .hkl-stern{position:absolute!important;top:-11px;right:-9px;z-index:3;color:#ffc400!important;font-size:21px;line-height:1;-webkit-text-stroke:1.2px #1f1f1f;paint-order:stroke fill;text-shadow:0 1px 2px rgba(0,0,0,.45);pointer-events:none}
.hkl-kalender .hkl-training.hkl-speziell{position:relative!important;border:3px solid #d4a017;border-left:6px solid var(--hkl-farbe,#455a64);box-shadow:0 0 0 1.5px #1f1f1f}
.hkl-kalender .hkl-training.hkl-speziell .hkl-stern{top:-14px!important;right:-10px!important;left:auto!important;font-size:30px;-webkit-text-stroke:1.5px #1f1f1f}
.hkl-kalender .hkl-chip-ok{display:inline-flex!important;align-items:center;justify-content:center;width:1.25em;height:1.25em;border-radius:50%;background:#2e7d32;color:#fff!important;font-weight:700;font-size:.95em;line-height:1;margin-right:4px;box-shadow:0 0 0 2px #fff;vertical-align:-.1em}
.hkl-kalender a.hkl-chip[data-hkl-anm]{cursor:pointer}
.hkl-kalender a.hkl-chip.hkl-sendet{opacity:.7}
.hkl-kalender .hkl-chip-icons{display:flex!important;flex-wrap:wrap;gap:1px 5px;margin-top:3px;align-items:center}
.hkl-kalender .hkl-chip-icons .hkl-ci-g{display:inline-flex!important;flex-wrap:wrap;align-items:center;gap:1px}
.hkl-kalender .hkl-chip-icons .hkl-icon{width:19px;height:19px}
.hkl-kalender a.hkl-chip .hkl-ci-tot{display:inline-flex!important;align-items:center;gap:2px;background:#fff;color:#1f1f1f!important;border-radius:9px;padding:0 6px 0 4px;font-weight:700;font-size:.9em;line-height:1.45;margin-right:2px}
.hkl-kalender a.hkl-chip .hkl-ci-tot *{color:#1f1f1f!important}
.hkl-kalender a.hkl-chip .hkl-ci-tot svg{width:11px;height:11px}
.hkl-kalender .hkl-chip-icons b{font-size:.9em;margin-right:1px}
.hkl-kalender .hkl-info{display:inline-block;position:relative!important;margin:0 0 .8em}
.hkl-kalender .hkl-info>summary{list-style:none;cursor:pointer;display:inline-flex;align-items:center;gap:6px;font-size:.9em;border:1px solid currentColor;border-radius:16px;padding:3px 12px 3px 4px}
.hkl-kalender .hkl-info>summary::-webkit-details-marker{display:none}
.hkl-kalender .hkl-info-i{display:inline-flex!important;align-items:center;justify-content:center;width:20px;height:20px;border-radius:50%;background:#1565c0;color:#fff!important;font-weight:700;font-style:italic;font-family:Georgia,serif}
.hkl-kalender .hkl-info .hkl-info-pop{position:absolute!important;z-index:30;top:calc(100% + 6px);left:0;min-width:270px;background:#fff;color:#1f1f1f!important;border:1px solid #ddd;border-radius:10px;box-shadow:0 6px 24px rgba(0,0,0,.18);padding:12px 14px}
.hkl-kalender .hkl-info-pop *{color:inherit}
.hkl-kalender .hkl-info-z{display:flex;align-items:center;gap:10px;margin:8px 0}
.hkl-kalender .hkl-info-z .hkl-icon{width:28px;height:28px}
.hkl-kalender .hkl-info-pop small{color:#666!important}
.hkl-kalender .hkl-info-pop strong{display:block;margin:10px 0 2px}
.hkl-kalender .hkl-info-pop strong:first-child{margin-top:0}
.hkl-kalender .hkl-info-z .hkl-punkt{width:16px;height:16px;flex:none;margin:0}
.hkl-kalender .hkl-info-l{margin:4px 0 0 18px;padding:0;font-size:.92em}
.hkl-kalender .hkl-info-l li{margin:3px 0}
.hkl-kalender .hkl-info-l .hkl-icon{width:18px;height:18px;vertical-align:-4px}
.hkl-kalender .hkl-info .hkl-info-pop{max-width:min(360px,calc(100vw - 40px));max-height:70vh;overflow:auto}
.hkl-tipp{font-size:.88em;color:#555;margin:.2em 0 .6em}.hkl-tipp .hkl-icon{width:18px;height:18px}
.hkl-training{scroll-margin-top:80px}
.hkl-training:target{box-shadow:0 0 0 3px var(--hkl-farbe)}
@media (max-width:640px){
.hkl-tag{min-height:58px;padding:2px}
.hkl-kalender a.hkl-chip{font-size:.65em;padding:1px 3px}
.hkl-kalender a.hkl-chip.hkl-chip-speziell{margin:4px 1px 3px;padding:1px 2px;box-shadow:inset 0 0 0 1px #fff,0 0 0 2px #d4a017,0 0 0 3px #1f1f1f}
.hkl-kalender a.hkl-chip .hkl-stern{font-size:16px;top:-9px;right:-6px}
.hkl-chip-titel,.hkl-chip-n{display:none!important}
.hkl-kalender .hkl-chip-icons{flex-direction:column;align-items:flex-start;gap:0}
.hkl-kalender .hkl-chip-icons .hkl-icon{width:11px;height:11px}
.hkl-kalender .hkl-chip-icons b{font-size:.85em}
.hkl-kalender a.hkl-chip{white-space:nowrap;text-align:center}
.hkl-tagnr{width:20px;height:20px;font-size:.75em}
}
/* Schutz gegen Theme-Stile (z.B. dunkle Themes mit weisser Schrift) */
.hkl-kalender .hkl-training{color:#1f1f1f!important;background-color:#fff}
.hkl-kalender .hkl-training.hkl-event{background-color:#faf5fc}
.hkl-kalender *{position:static!important;float:none!important;transform:none!important}
.hkl-kalender .hkl-training *{color:inherit}
.hkl-kalender .hkl-training .hkl-ort,.hkl-kalender .hkl-training .hkl-hinweis,.hkl-kalender .hkl-training .hkl-total,.hkl-kalender .hkl-training .hkl-leer{color:#555!important}
.hkl-kalender .hkl-training .hkl-du{color:#2e7d32!important}
.hkl-kalender .hkl-training a{color:#1565c0!important}
.hkl-kalender .hkl-training .hkl-typ,.hkl-kalender .hkl-training .hkl-heute-l{font-size:.85em;color:#555!important}
.hkl-teiln{margin-top:8px;font-size:.92em}.hkl-teiln summary{cursor:pointer;font-weight:600}.hkl-teiln ul{margin:.4em 0 0 1.2em;padding:0}
.hkl-badge{color:#fff!important}
.hkl-kalender .hkl-kopf{display:flex!important;flex-wrap:wrap;gap:4px 14px;align-items:baseline;width:auto!important;height:auto!important}
.hkl-kalender .hkl-kopf>span{display:inline!important;visibility:visible!important;opacity:1!important;font-size:1em;line-height:1.4}
.hkl-kalender .hkl-training .hkl-icon{color:inherit}
.hkl-kalender .hkl-verwaltung{color:#1f1f1f!important}
.hkl-kalender .hkl-verwaltung *{color:inherit}
.hkl-kalender .hkl-meldung{color:#1f1f1f!important}
.hkl-legende{display:flex;flex-wrap:wrap;gap:6px 18px;font-size:.9em;margin:.5em 0 1em}
.hkl-legende span{display:inline-flex;align-items:center;gap:5px}
.hkl-form{display:flex;flex-wrap:wrap;gap:6px;align-items:center;margin-top:10px}
.hkl-form select{max-width:100%}
.hkl-du{font-size:.9em;color:#2e7d32;font-weight:600}
.hkl-meldung{padding:10px 14px;border-radius:6px;background:#eef6ee;border:1px solid #b9dcb9;margin:0 0 1em}
.hkl-meldung.hkl-fehler{background:#fdecea;border-color:#f5c2bd}
.hkl-badge{display:inline-block;background:#c62828;color:#fff;border-radius:4px;padding:0 6px;font-size:.85em}
/* Knöpfe: klare Farben, unabhängig vom Theme */
.hkl-kalender button,.hkl-kalender input[type=submit]{font:inherit!important;font-size:.92em!important;font-weight:600!important;line-height:1.3!important;background:#1565c0!important;color:#fff!important;border:2px solid #1565c0!important;border-radius:6px!important;padding:6px 14px!important;cursor:pointer;text-shadow:none!important;box-shadow:none!important;min-height:0!important;width:auto!important}
.hkl-kalender button:hover,.hkl-kalender input[type=submit]:hover{filter:brightness(.88)}
.hkl-kalender button:focus-visible{outline:3px solid #ffb300!important;outline-offset:2px}
.hkl-kalender button[value=anmelden]{background:#2e7d32!important;border-color:#2e7d32!important}
.hkl-kalender button[value=abmelden],.hkl-kalender button[value=loeschen],.hkl-kalender button[value=serie_loeschen],.hkl-kalender button[value=serie_loeschen_folgende]{background:#fff!important;color:#c62828!important;border-color:#c62828!important}
.hkl-kalender button[value=absagen]{background:#e65100!important;border-color:#e65100!important}
.hkl-kalender button[value=reaktivieren]{background:#2e7d32!important;border-color:#2e7d32!important}
.hkl-kalender .hkl-tools{display:flex;flex-wrap:wrap;gap:6px;align-items:center}
.hkl-kalender .hkl-tools form{margin:0}
.hkl-kalender .hkl-tools a{display:inline-block;font-weight:600;font-size:.92em;border:2px solid #1565c0;border-radius:6px;padding:4px 12px;text-decoration:none!important;background:#fff}
.hkl-kalender .hkl-nav-btn{background:#1565c0!important;color:#fff!important;border-color:#1565c0!important}
.hkl-kalender .hkl-info>summary{background:#fff!important;color:#1f1f1f!important;border-color:#1565c0!important;font-weight:600}
.hkl-kalender .hkl-training.hkl-abgesagt{opacity:1;background:#f5f5f5!important}
.hkl-kalender .hkl-training.hkl-abgesagt .hkl-datum,.hkl-kalender .hkl-training.hkl-abgesagt .hkl-zeit,.hkl-kalender .hkl-training.hkl-abgesagt .hkl-titel{text-decoration:line-through!important;color:#777!important}
.hkl-kalender .hkl-gast-neu{flex-basis:100%;margin-top:4px}
.hkl-kalender .hkl-gast-neu summary{cursor:pointer;font-weight:600;color:#1565c0!important;font-size:.92em}
.hkl-kalender .hkl-gast-neu form{display:flex;flex-wrap:wrap;gap:6px;align-items:center;margin-top:6px}
.hkl-kalender .hkl-gast-neu select{padding:5px 8px;border:1px solid #bbb;border-radius:6px;background:#fff;color:#1f1f1f;max-width:100%}
.hkl-kalender .hkl-gast-neu input[type=text]{padding:5px 8px;border:1px solid #bbb;border-radius:6px;background:#fff;color:#1f1f1f}
.hkl-kalender form.hkl-gast-weg{display:inline;margin:0}
.hkl-kalender form.hkl-gast-weg button{padding:0 7px!important;font-size:.8em!important;background:#fff!important;color:#c62828!important;border:1px solid #c62828!important}
.hkl-kalender .hkl-abgesagt-hinweis{margin-top:8px;font-weight:600;color:#c62828!important}
</style>';
	}

	private static function meldung() {
		$texte = array(
			'angemeldet'  => array( 'Du bist angemeldet.', false ),
			'abgemeldet'  => array( 'Du bist abgemeldet.', false ),
			'geaendert'   => array( 'Deine Ausrüstung für dieses Training wurde geändert.', false ),
			'gespeichert' => array( 'Dein Ausrüstungsstatus wurde gespeichert.', false ),
			'termin_erstellt'     => array( '%d Termin(e) erstellt.', false ),
			'termin_gespeichert'  => array( 'Der Termin wurde gespeichert.', false ),
			'termin_serie_gespeichert' => array( 'Der Termin und %d weitere Termine der Serie wurden gespeichert.', false ),
			'serie_geloescht'     => array( '%d Termine der Serie wurden gelöscht (im Backend unter Papierkorb wiederherstellbar).', false ),
			'termin_abgesagt'     => array( 'Der Termin ist jetzt als abgesagt markiert.', false ),
			'gast_ok'             => array( 'Der Gast ist eingetragen.', false ),
			'vs_angemeldet'       => array( 'Das Mitglied ist angemeldet.', false ),
			'vs_abgemeldet'       => array( 'Das Mitglied ist abgemeldet.', false ),
			'vs_wer_fehlt'        => array( 'Bitte ein Mitglied auswählen.', true ),
			'gast_entfernt'       => array( 'Der Gast wurde entfernt.', false ),
			'gast_name_fehlt'     => array( 'Bitte einen Namen für den Gast eingeben.', true ),
			'termin_aktiviert'    => array( 'Der Termin findet wieder statt.', false ),
			'termin_geloescht'    => array( 'Der Termin wurde gelöscht (im Backend unter Papierkorb wiederherstellbar).', false ),
			'termin_fehler'       => array( 'Bitte ein gültiges Datum angeben.', true ),
			'termin_fehler_serie' => array( 'Bitte für die Wiederholung ein Enddatum nach dem ersten Termin angeben.', true ),
			'willkommen'  => array( 'Willkommen! Dein Konto ist aktiviert. Du kannst dich jetzt für Trainings anmelden.', false ),
			'status'      => array( 'Bitte wähle zuerst deinen Ausrüstungsstatus.', true ),
			'geschlossen' => array( 'Für dieses Training ist keine Anmeldung (mehr) möglich.', true ),
			'keinrecht'   => array( 'Dein Benutzerkonto ist nicht für Trainingsanmeldungen freigeschaltet. Bitte melde dich beim Vorstand.', true ),
		);
		$k = isset( $_GET['hkl_msg'] ) ? sanitize_key( $_GET['hkl_msg'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! isset( $texte[ $k ] ) ) {
			return '';
		}
		$n = isset( $_GET['hkl_n'] ) ? (int) $_GET['hkl_n'] : 0; // phpcs:ignore WordPress.Security.NonceVerification
		return '<div class="hkl-meldung' . ( $texte[ $k ][1] ? ' hkl-fehler' : '' ) . '" role="status">' . esc_html( sprintf( $texte[ $k ][0], $n ) ) . '</div>';
	}

	/** Info-Knopf mit Popup: Turnhallen-Farben, Ausrüstungs-Icons und (im Mitgliederbereich) Anleitung zur Anmeldung. */
	private static function legende( $mit_ausruestung, $ctx = array() ) {
		$teile  = '';
		$hallen = get_terms( array( 'taxonomy' => self::TAX, 'hide_empty' => false ) );
		if ( $hallen && ! is_wp_error( $hallen ) ) {
			$teile .= '<strong>Turnhallen</strong>';
			foreach ( $hallen as $h ) {
				$adr    = (string) get_term_meta( $h->term_id, 'hkl_adresse', true );
				$teile .= '<div class="hkl-info-z"><span class="hkl-punkt" style="background:' . esc_attr( self::halle_farbe( $h->term_id ) ) . '"></span><span>' . esc_html( $h->name ) . ( $adr ? '<br><small>' . esc_html( $adr ) . '</small>' : '' ) . '</span></div>';
			}
			$teile .= '<div class="hkl-info-z"><span class="hkl-punkt" style="background:' . self::FARBE_EVENT . '"></span><span>Events / Turniere</span></div>';
		}
		if ( $mit_ausruestung ) {
			$teile .= '<strong>Ausrüstung der Angemeldeten</strong>';
			foreach ( self::anzeige_stati() as $k => $st ) {
				$teile .= '<div class="hkl-info-z">' . self::icon_svg( $k ) . '<span>' . esc_html( $st['label'] ) . '</span></div>';
			}
			$teile .= '<small>Die Zahl vor dem Icon zeigt, wie viele Personen so ausgerüstet kommen, z.B. 2× Maske. Besuchende Gäste zählen bei ihrer Ausrüstung mit.</small>';
		}
		if ( ! empty( $ctx['darf'] ) ) {
			$teile .= '<strong>Anmelden</strong><ul class="hkl-info-l">';
			if ( ! empty( $ctx['standard'] ) ) {
				$teile .= '<li>Training anklicken = sofort angemeldet mit deiner Standardausrüstung (' . self::icon_svg( $ctx['standard'] ) . ' ' . esc_html( self::stati()[ $ctx['standard'] ]['kurz'] ) . ').</li>';
				$teile .= '<li>Ein grüner Haken <span class="hkl-chip-ok" style="box-shadow:none">✓</span> zeigt deine Anmeldungen.</li>';
				$teile .= '<li>Angemeldetes Training nochmals anklicken: Details, andere Ausrüstung für diesen Tag oder abmelden.</li>';
			} else {
				$teile .= '<li>Lege unter «Mein Konto» deine Standardausrüstung fest, dann meldest du dich mit einem Klick aufs Training an.</li><li>Bis dahin: Training anklicken und in den Details anmelden.</li>';
			}
			$teile .= '</ul>';
		}
		if ( '' === $teile ) {
			return '';
		}
		$html  = '<details class="hkl-info"><summary aria-label="Info zum Kalender"><span class="hkl-info-i">i</span> Info</summary><div class="hkl-info-pop" role="dialog">' . $teile . '</div></details>';
		$html .= '<script>document.addEventListener("click",function(e){document.querySelectorAll("details.hkl-info[open]").forEach(function(d){if(!d.contains(e.target))d.removeAttribute("open");});});</script>';
		return $html;
	}

	private static function status_select( $name, $selected, $standard = '' ) {
		$html = '<select name="' . esc_attr( $name ) . '" aria-label="Ausrüstung">';
		foreach ( self::stati() as $k => $s ) {
			$html .= '<option value="' . esc_attr( $k ) . '"' . selected( $selected, $k, false ) . '>' . esc_html( $s['label'] . ( $standard === $k ? ' (mein Standard)' : '' ) ) . '</option>';
		}
		return $html . '</select>';
	}

	/** [hkl_kalender] – Monatsansicht (Standard) oder [hkl_kalender ansicht="liste" wochen="8"]. */
	public static function shortcode_kalender( $atts ) {
		$atts    = shortcode_atts( array( 'ansicht' => 'monat', 'wochen' => 8, 'event_wochen' => 52, 'icons_oeffentlich' => 'ja', 'bereich' => 'oeffentlich' ), $atts, 'hkl_kalender' );
		$mitgl   = 'mitglieder' === strtolower( (string) $atts['bereich'] );
		if ( $mitgl && ! HKL_Bereich::ist_mitglied() ) {
			return HKL_Bereich::login_hinweis();
		}
		$tz      = wp_timezone();
		$heute   = new DateTimeImmutable( 'today', $tz );
		$ans     = isset( $_GET['hkl_ansicht'] ) ? sanitize_key( wp_unslash( $_GET['hkl_ansicht'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$monat_v = in_array( $ans, array( 'monat', 'liste' ), true ) ? 'monat' === $ans : 'liste' !== strtolower( (string) $atts['ansicht'] );

		if ( $monat_v ) {
			$wahl = isset( $_GET['hkl_monat'] ) ? sanitize_text_field( wp_unslash( $_GET['hkl_monat'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
			$erst = preg_match( '/^\d{4}-\d{2}$/', $wahl ) ? DateTimeImmutable::createFromFormat( '!Y-m-d', $wahl . '-01', $tz ) : null;
			$erst = $erst ? $erst : $heute->modify( 'first day of this month' );
			$letzt   = $erst->modify( 'last day of this month' );
			$raster0 = $erst->modify( '-' . ( (int) $erst->format( 'N' ) - 1 ) . ' days' );
			$raster1 = $letzt->modify( '+' . ( 7 - (int) $letzt->format( 'N' ) ) . ' days' );
			$von     = $raster0->modify( '-14 days' ); // mehrtägige Events, die vorher beginnen
			$bis     = $raster1;
		} else {
			$wochen  = max( 1, min( 104, (int) $atts['wochen'] ) );
			$ev_woch = max( $wochen, min( 104, (int) $atts['event_wochen'] ) );
			$bis_tr  = $heute->modify( '+' . $wochen . ' weeks' )->setTime( 23, 59 );
			$von     = $heute;
			$bis     = $heute->modify( '+' . $ev_woch . ' weeks' );
		}

		$q = new WP_Query(
			array(
				'post_type'      => self::CPT,
				'post_status'    => 'publish',
				'posts_per_page' => 300,
				'no_found_rows'  => true,
				'meta_key'       => '_hkl_start', // phpcs:ignore WordPress.DB.SlowDBQuery
				'orderby'        => 'meta_value',
				'order'          => 'ASC',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery
					array(
						'key'     => '_hkl_start',
						'value'   => array( $von->format( 'Y-m-d 00:00' ), $bis->format( 'Y-m-d 23:59' ) ),
						'compare' => 'BETWEEN',
						'type'    => 'CHAR',
					),
				),
			)
		);
		$posts = $q->posts;
		if ( ! $monat_v ) {
			// Liste: Trainings nur im kurzen Zeitraum, Events/Turniere weiter voraus.
			$posts = array_values(
				array_filter(
					$posts,
					function ( $p ) use ( $bis_tr ) {
						$st = HKL_Trainings::start_dt( $p->ID );
						return 'event' === HKL_Trainings::get_meta( $p->ID )['typ'] || ( $st && $st <= $bis_tr );
					}
				)
			);
		}
		$ids     = wp_list_pluck( $posts, 'ID' );
		$user_id = get_current_user_id();
		// Öffentlicher Kalender: nur Termine und Icons, keine Formulare, keine Namen.
		$darf    = $mitgl && $user_id && current_user_can( self::CAP );
		$ctx     = array(
			'counts'   => self::counts_for( $ids ),
			'darf'     => $darf,
			'mitgl'    => $mitgl,
			'meine'    => $darf ? self::user_registrations( $user_id, $ids ) : array(),
			'standard' => $darf ? self::user_status( $user_id ) : '',
			'icons'    => $mitgl || 'nein' !== strtolower( (string) $atts['icons_oeffentlich'] ),
		);

		$html  = '<!-- HKL Trainings ' . self::VERSION . ' -->' . self::styles();
		$html .= '<div class="hkl-kalender" id="hkl-kalender">';
		$html .= self::meldung();
		$basis_a = remove_query_arg( array( 'hkl_msg', 'hkl_n', 'hkl_bearbeiten', 'hkl_neu', 'hkl_ansicht' ) );
		$html   .= '<div class="hkl-ansicht" role="group" aria-label="Ansicht">'
			. '<a href="' . esc_url( add_query_arg( 'hkl_ansicht', 'monat', $basis_a ) . '#hkl-kalender' ) . '"' . ( $monat_v ? ' class="aktiv" aria-current="true"' : '' ) . '>📅 Monat</a>'
			. '<a href="' . esc_url( remove_query_arg( 'hkl_monat', add_query_arg( 'hkl_ansicht', 'liste', $basis_a ) ) . '#hkl-kalender' ) . '"' . ( ! $monat_v ? ' class="aktiv" aria-current="true"' : '' ) . '>☰ Liste</a></div>';
		$ctx['panel'] = $mitgl ? HKL_Verwaltung::panel() : '';
		if ( $mitgl && ! $monat_v ) {
			$html .= $ctx['panel'];
		} elseif ( ! $mitgl && HKL_Bereich::ist_mitglied() && HKL_Bereich::seite_url( 'kalender' ) && HKL_Bereich::seite_url( 'kalender' ) !== get_permalink() ) {
			$html .= '<p class="hkl-login" style="text-align:left">Du bist eingeloggt: <a href="' . esc_url( HKL_Bereich::seite_url( 'kalender' ) ) . '">Zur Trainingsanmeldung im Mitgliederbereich →</a></p>';
		}
		if ( $mitgl && $user_id && ! $darf ) {
			$html .= '<p>Dein Benutzerkonto ist noch nicht für Trainingsanmeldungen freigeschaltet.</p>';
		}
		$ctx['legende'] = self::legende( $ctx['icons'], $ctx );
		if ( ! $monat_v ) {
			$html .= $ctx['legende'];
		}

		if ( $monat_v ) {
			$html .= self::monatsraster( $posts, $erst, $raster0, $raster1, $heute, $ctx );
		} elseif ( ! $posts ) {
			$html .= '<p>In den nächsten ' . (int) $wochen . ' Wochen sind keine Termine eingetragen.</p>';
		} else {
			$monat = '';
			foreach ( $posts as $post ) {
				$start = self::start_dt( $post->ID );
				if ( ! $start ) {
					continue;
				}
				$mon = self::datum_de( $start->getTimestamp(), '{monat} {Y}' );
				if ( $mon !== $monat ) {
					$html .= '<h3 class="hkl-monat">' . esc_html( $mon ) . '</h3>';
					$monat = $mon;
				}
				$html .= self::listen_zeile( $post->ID, $ctx );
			}
		}

		if ( ! $monat_v ) {
			$html .= '<script>(function(){var z=document.querySelectorAll(".hkl-li-wrap");function auf(w,scroll){z.forEach(function(x){if(x!==w){x.classList.remove("hkl-offen");x.querySelector(".hkl-li-det").hidden=true;x.querySelector(".hkl-li").setAttribute("aria-expanded","false");}});var o=!w.classList.contains("hkl-offen");w.classList.toggle("hkl-offen",o);w.querySelector(".hkl-li-det").hidden=!o;w.querySelector(".hkl-li").setAttribute("aria-expanded",o?"true":"false");if(o&&scroll)w.scrollIntoView({behavior:"smooth",block:"nearest"});}'
				. 'z.forEach(function(w){w.querySelector(".hkl-li").addEventListener("click",function(){auf(w,true);});});var h=location.hash.match(/^#hkl-t-(\\d+)$/);if(h){var w=document.querySelector(".hkl-li-wrap[data-id=\""+h[1]+"\"]");if(w)auf(w,true);}})();</script>';
		}

		// Genau in der Mitte des Fensters ausrichten, egal wie das Theme den Inhalt einrückt.
		$html .= '<script>(function(){var k=document.getElementById("hkl-kalender");if(!k||k.closest(".hm-inhalt"))return;function z(){k.classList.add("hkl-zentriert");k.style.marginLeft="0px";var r=k.getBoundingClientRect(),w=document.documentElement.clientWidth;k.style.marginLeft=Math.round((w-r.width)/2-r.left)+"px";}z();window.addEventListener("resize",z);window.addEventListener("load",z);})();</script>';
		return $html . '</div>';
	}

	/** Schlichte Zeile der Listenansicht; Details erst nach Klick. */
	private static function listen_zeile( $id, $ctx ) {
		$m     = self::get_meta( $id );
		$start = self::start_dt( $id );
		$n     = isset( $ctx['counts'][ $id ] ) ? array_sum( $ctx['counts'][ $id ] ) : 0;
		$ich   = isset( $ctx['meine'][ $id ] );
		$html  = '<div class="hkl-li-wrap' . ( $m['abgesagt'] ? ' hkl-li-abgesagt' : '' ) . '" data-id="' . (int) $id . '">';
		$html .= '<button type="button" class="hkl-li' . ( $m['speziell'] ? ' hkl-li-speziell' : '' ) . '" aria-expanded="false" style="' . esc_attr( self::farb_stil( $id ) ) . '">';
		$html .= '<span class="hkl-li-dat">' . esc_html( self::datum_de( $start->getTimestamp(), '{tg}, {j}.' ) . wp_date( 'n.', $start->getTimestamp() ) ) . '</span>';
		$html .= '<span class="hkl-li-zeit">' . esc_html( $m['beginn'] ) . '</span>';
		$html .= '<span class="hkl-li-titel">' . ( $ich ? '<span class="hkl-chip-ok" aria-label="angemeldet">✓</span>' : '' ) . esc_html( get_the_title( $id ) ) . ( $m['abgesagt'] ? ' <small>(abgesagt)</small>' : '' ) . ( $m['speziell'] ? ' <span class="hkl-li-stern">★</span>' : '' ) . '</span>';
		$html .= $ctx['icons'] && ! $m['abgesagt'] ? '<span class="hkl-li-n" title="' . (int) $n . ' angemeldet">👤 ' . (int) $n . '</span>' : '<span></span>';
		$html .= '</button><div class="hkl-li-det" hidden>' . self::karte( $id, $ctx ) . '</div></div>';
		return $html;
	}

	/** Ausrüstungs-Icons im Kalenderkästchen: pro Art «2×» + ein Icon, Reihenfolge Vollmontur, Maske, Leihausrüstung. */
	private static function chip_icons( $counts, $namen = null ) {
		$tot = array_sum( array_map( 'intval', $counts ) );
		$h   = '<span class="hkl-ci-tot" title="' . esc_attr( $tot . ' Teilnehmende insgesamt' ) . '"><svg viewBox="0 0 24 24" width="12" height="12" aria-hidden="true"><circle cx="12" cy="7.5" r="4" fill="currentColor"/><path d="M4 21c0-4.4 3.6-7.5 8-7.5s8 3.1 8 7.5z" fill="currentColor"/></svg>' . $tot . '</span>';
		foreach ( self::anzeige_stati() as $k => $st ) {
			$n = isset( $counts[ $k ] ) ? (int) $counts[ $k ] : 0;
			if ( $n ) {
				$h .= '<span class="hkl-ci-g" title="' . esc_attr( self::tipp( $n, $st['kurz'], $namen, $k ) ) . '"><b>' . $n . '×</b>' . self::icon_svg( $k ) . '</span>';
			}
		}
		return '<span class="hkl-chip-icons">' . $h . '</span>';
	}

	/** Monatsraster Mo–So plus Detailkarten der Termine des Monats. */
	private static function monatsraster( $posts, $erst, $raster0, $raster1, $heute, $ctx ) {
		// Termine pro Tag einsortieren (mehrtägige Events an jedem Tag).
		$pro_tag = array();
		$im_monat = array();
		foreach ( $posts as $p ) {
			$st = self::start_dt( $p->ID );
			if ( ! $st ) {
				continue;
			}
			$m   = self::get_meta( $p->ID );
			$tag = $st->setTime( 0, 0 );
			$end = $tag;
			if ( $m['bis'] ) {
				$e = DateTimeImmutable::createFromFormat( '!Y-m-d', $m['bis'], wp_timezone() );
				if ( $e && $e > $tag ) {
					$end = $e;
				}
			}
			for ( $d = $tag; $d <= $end; $d = $d->modify( '+1 day' ) ) {
				$pro_tag[ $d->format( 'Y-m-d' ) ][] = $p->ID;
			}
			if ( $tag->format( 'Y-m' ) === $erst->format( 'Y-m' ) || ( $tag < $erst && $end >= $erst ) ) {
				$im_monat[] = $p->ID;
			}
		}

		$basis = remove_query_arg( array( 'hkl_msg', 'hkl_n', 'hkl_bearbeiten' ) );
		$vor   = add_query_arg( 'hkl_monat', $erst->modify( '-1 month' )->format( 'Y-m' ), $basis ) . '#hkl-kalender';
		$nach  = add_query_arg( 'hkl_monat', $erst->modify( '+1 month' )->format( 'Y-m' ), $basis ) . '#hkl-kalender';
		$jetzt = remove_query_arg( 'hkl_monat', $basis ) . '#hkl-kalender';

		$html  = '<div class="hkl-nav">';
		$html .= '<a class="hkl-nav-btn" href="' . esc_url( $vor ) . '" aria-label="Vorheriger Monat">‹</a>';
		$html .= '<h3 class="hkl-nav-titel">' . esc_html( self::datum_de( $erst->getTimestamp(), '{monat} {Y}' ) ) . '</h3>';
		$html .= '<a class="hkl-nav-btn" href="' . esc_url( $nach ) . '" aria-label="Nächster Monat">›</a>';
		if ( $erst->format( 'Y-m' ) !== $heute->format( 'Y-m' ) ) {
			$html .= '<a class="hkl-nav-heute" href="' . esc_url( $jetzt ) . '">Heute</a>';
		}
		$html .= '</div>';

		$im_raster = array();
		$html     .= '<div class="hkl-raster" id="hkl-raster" role="grid" lang="de">';
		foreach ( array( 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So' ) as $wt ) {
			$html .= '<div class="hkl-wt" role="columnheader">' . $wt . '</div>';
		}
		for ( $d = $raster0; $d <= $raster1; $d = $d->modify( '+1 day' ) ) {
			$key   = $d->format( 'Y-m-d' );
			$klass = 'hkl-tag';
			if ( $d->format( 'm' ) !== $erst->format( 'm' ) ) {
				$klass .= ' hkl-fremd';
			}
			if ( $key === $heute->format( 'Y-m-d' ) ) {
				$klass .= ' hkl-heute';
			}
			if ( $d < $heute ) {
				$klass .= ' hkl-vorbei';
			}
			$html .= '<div class="' . $klass . '" role="gridcell" data-tag="' . esc_attr( $key ) . '" data-label="' . esc_attr( self::datum_de( $d->getTimestamp(), '{tag}, {j}. {monat}' ) ) . '"><span class="hkl-tagnr">' . (int) $d->format( 'j' ) . '</span>';
			foreach ( isset( $pro_tag[ $key ] ) ? $pro_tag[ $key ] : array() as $id ) {
				$m     = self::get_meta( $id );
				$n     = isset( $ctx['counts'][ $id ] ) ? array_sum( $ctx['counts'][ $id ] ) : 0;
				$titel = get_the_title( $id );
				$ich   = isset( $ctx['meine'][ $id ] );
				$tipp  = $ich ? ' – Du bist angemeldet' : '';
				$im_raster[ $id ][] = $key;
				$html .= '<a class="hkl-chip' . ( $m['abgesagt'] ? ' hkl-chip-abgesagt' : '' ) . ( $ich ? ' hkl-chip-ich' : '' ) . ( $m['speziell'] ? ' hkl-chip-speziell' : '' ) . '" href="#hkl-t-' . (int) $id . '" data-id="' . (int) $id . '" style="' . esc_attr( self::farb_stil( $id ) ) . '" title="' . esc_attr( ( $m['beginn'] ? $m['beginn'] . ' ' : '' ) . $titel . ( $m['abgesagt'] ? ' (abgesagt)' : '' ) . $tipp ) . '"'
					. '>';
				$html .= $m['speziell'] ? '<span class="hkl-stern" aria-label="Spezieller Termin">★</span><span class="hkl-chip-in">' : '';
				$html .= $ich ? '<span class="hkl-chip-ok" aria-label="angemeldet">✓</span>' : '';
				$html .= $m['beginn'] ? '<span class="hkl-chip-zeit">' . esc_html( $m['beginn'] ) . '</span> ' : '';
				$html .= '<span class="hkl-chip-titel">' . esc_html( $titel ) . '</span>';
				if ( $ctx['icons'] && ! $m['abgesagt'] ) {
					$html .= self::chip_icons( $n ? $ctx['counts'][ $id ] : array(), $n ? self::namen_ctx( $id, $ctx ) : null );
				}
				$html .= ( $m['speziell'] ? '</span>' : '' ) . '</a>';
			}
			$html .= '</div>';
		}
		$html .= '</div>';
		if ( ! empty( $ctx['legende'] ) ) {
			$html .= '<div class="hkl-info-unten">' . $ctx['legende'] . '</div>';
		}

		// Detailbereich direkt unter dem Kalender: Termin- oder Tagesdetails, beim Vorstand auch das Formular.
		$edit  = ! empty( $ctx['panel'] );
		$html .= '<div class="hkl-detail" id="hkl-detail" data-edit="' . ( $edit ? '1' : '0' ) . '" data-basis="' . esc_attr( add_query_arg( 'hkl_monat', $erst->format( 'Y-m' ), $basis ) ) . '">';
		$html .= '<p class="hkl-detail-leer">' . ( $edit ? 'Tippe auf einen Termin, um die Details zu sehen, oder auf einen Tag, um dort einen Termin zu erfassen oder zu bearbeiten.' : 'Tippe auf einen Termin oder einen Tag, um die Details zu sehen.' ) . '</p>';
		$html .= '<div class="hkl-tag-kopf" hidden><strong class="hkl-tag-titel"></strong><span class="hkl-tag-leer" hidden> – keine Termine an diesem Tag.</span>' . ( $edit ? ' <button type="button" class="hkl-neu-knopf">➕ Termin an diesem Tag erfassen</button>' : '' ) . '</div>';
		foreach ( $im_raster as $id => $tage ) {
			$bearb = $edit && current_user_can( 'edit_post', $id ) ? add_query_arg( array( 'hkl_bearbeiten' => $id, 'hkl_monat' => $erst->format( 'Y-m' ) ), $basis ) . '#hkl-erfassen' : '';
			$html .= '<div class="hkl-dk" data-id="' . (int) $id . '" data-tage="' . esc_attr( implode( ' ', array_unique( $tage ) ) ) . '"' . ( $bearb ? ' data-bearb="' . esc_attr( $bearb ) . '"' : '' ) . ' hidden>' . self::karte( $id, $ctx ) . '</div>';
		}
		$html .= $edit ? $ctx['panel'] : '';
		$html .= '</div>';
		$html .= '<script>(function(){var k=document.getElementById("hkl-kalender"),det=document.getElementById("hkl-detail");if(!k||!det)return;'
			. 'var leer=det.querySelector(".hkl-detail-leer"),kopf=det.querySelector(".hkl-tag-kopf"),pan=document.getElementById("hkl-erfassen"),edit=det.getAttribute("data-edit")==="1",aktTag="";'
			. 'var panAktiv=!!(pan&&pan.hasAttribute("open"));if(pan&&!panAktiv)pan.hidden=true;if(panAktiv)leer.hidden=true;'
			. 'function zu(){det.querySelectorAll(".hkl-dk").forEach(function(e){e.hidden=true;});k.querySelectorAll(".hkl-gewaehlt").forEach(function(e){e.classList.remove("hkl-gewaehlt");});kopf.hidden=true;leer.hidden=true;if(pan&&!panAktiv)pan.hidden=true;}'
			. 'function zeig(){det.scrollIntoView({behavior:"smooth",block:"nearest"});}'
			. 'function karte(id){var e=det.querySelector(".hkl-dk[data-id=\""+id+"\"]");if(!e)return;zu();e.hidden=false;k.querySelectorAll("a.hkl-chip[data-id=\""+id+"\"]").forEach(function(c){c.classList.add("hkl-gewaehlt");});zeig();}'
			. 'function neu(t){if(!pan)return;var f=pan.querySelector("form");if(f&&+f.termin_id.value){location.href=det.getAttribute("data-basis")+"&hkl_neu="+t+"#hkl-erfassen";return;}zu();pan.hidden=false;pan.open=true;if(f){f.datum.value=t;f.datum.dispatchEvent(new Event("change",{bubbles:true}));}zeig();}'
			. 'function tag(td){var t=td.getAttribute("data-tag"),n=[];det.querySelectorAll(".hkl-dk").forEach(function(e){if((" "+e.getAttribute("data-tage")+" ").indexOf(" "+t+" ")>=0)n.push(e);});'
			. 'if(edit&&!n.length){neu(t);td.classList.add("hkl-gewaehlt");return;}if(edit&&n.length===1&&n[0].getAttribute("data-bearb")){location.href=n[0].getAttribute("data-bearb");return;}'
			. 'zu();aktTag=t;td.classList.add("hkl-gewaehlt");kopf.querySelector(".hkl-tag-titel").textContent=td.getAttribute("data-label");kopf.querySelector(".hkl-tag-leer").hidden=!!n.length;kopf.hidden=false;n.forEach(function(e){e.hidden=false;});zeig();}'
			. 'var nk=kopf.querySelector(".hkl-neu-knopf");if(nk)nk.addEventListener("click",function(){neu(aktTag);});'
			. 'k.querySelectorAll("a.hkl-chip[data-id]").forEach(function(a){a.addEventListener("click",function(e){e.preventDefault();e.stopPropagation();karte(a.getAttribute("data-id"));});});'
			. 'k.querySelectorAll(".hkl-tag[data-tag]").forEach(function(td){td.addEventListener("click",function(){tag(td);});});'
			. 'var h=location.hash.match(/^#hkl-t-(\\d+)$/);if(h)karte(h[1]);})();</script>';
		return $html;
	}

	/** Detailkarte eines Termins (inkl. Anmeldung und Vorstandswerkzeugen). */
	private static function karte( $id, $ctx ) {
		$m     = self::get_meta( $id );
		$start = self::start_dt( $id );
		if ( ! $start ) {
			return '';
		}
		$zeit  = $m['beginn'] ? $m['beginn'] . ( $m['ende'] ? '–' . $m['ende'] : '' ) . ' Uhr' : '';
		$event = 'event' === $m['typ'];
		$halle = self::halle( $id );
		$datum = self::datum_de( $start->getTimestamp(), '{tag}, {j}. {monat}' );
		if ( $m['bis'] ) {
			$bis_ts = DateTimeImmutable::createFromFormat( '!Y-m-d', $m['bis'], wp_timezone() );
			if ( $bis_ts ) {
				$datum = self::datum_de( $start->getTimestamp(), '{tg}, {j}. {monat}' ) . ' – ' . self::datum_de( $bis_ts->getTimestamp(), '{tg}, {j}. {monat}' );
			}
		}
		$darf = $ctx['darf'];

		$html  = '<div id="hkl-t-' . (int) $id . '" class="hkl-training' . ( $event ? ' hkl-event' : '' ) . ( $m['abgesagt'] ? ' hkl-abgesagt' : '' ) . ( $m['speziell'] ? ' hkl-speziell' : '' ) . '" style="' . esc_attr( self::farb_stil( $id ) ) . '">' . ( $m['speziell'] ? '<span class="hkl-stern" aria-label="Spezieller Termin">★</span>' : '' );
		$html .= '<div class="hkl-kopf">';
		if ( $event ) {
			$html .= '<span class="hkl-typ">Event</span>';
		}
		$html .= '<span class="hkl-datum">' . esc_html( $datum ) . '</span>';
		if ( $zeit ) {
			$html .= '<span class="hkl-zeit">' . esc_html( $zeit ) . '</span>';
		}
		$html .= '<span class="hkl-titel">' . esc_html( get_the_title( $id ) ) . '</span>';
		if ( $m['abgesagt'] ) {
			$html .= '<span class="hkl-badge">abgesagt</span>';
		}
		$html .= '</div>';
		$ort = $m['ort'];
		if ( $halle && ! $ort ) {
			$adr = (string) get_term_meta( $halle->term_id, 'hkl_adresse', true );
			$ort = $halle->name . ( $adr ? ', ' . $adr : '' );
		}
		if ( $ort ) {
			$html .= '<div class="hkl-ort">' . ( $halle && ! $m['ort'] ? '<span class="hkl-punkt" style="background:' . esc_attr( self::farbe( $id ) ) . '"></span>' : '' ) . esc_html( $ort ) . '</div>';
		}
		if ( $m['link'] ) {
			$html .= '<div class="hkl-link"><a href="' . esc_url( $m['link'] ) . '" target="_blank" rel="noopener">Website des Veranstalters ↗</a></div>';
		}
		if ( $m['hinweis'] ) {
			$html .= '<div class="hkl-hinweis">' . esc_html( $m['hinweis'] ) . '</div>';
		}
		if ( $ctx['icons'] && ! $m['abgesagt'] ) {
			$html .= self::icons_html( isset( $ctx['counts'][ $id ] ) ? $ctx['counts'][ $id ] : array(), false, self::namen_ctx( $id, $ctx ) );
		}

		if ( $m['abgesagt'] ) {
			$html .= '<div class="hkl-abgesagt-hinweis">Dieser Termin ist abgesagt. Eine Anmeldung ist nicht möglich.</div>';
		} elseif ( $darf && self::is_open( $id ) ) {
			$ist   = isset( $ctx['meine'][ $id ] ) ? $ctx['meine'][ $id ] : '';
			$html .= '<form class="hkl-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			$html .= '<input type="hidden" name="action" value="hkl_anmeldung"><input type="hidden" name="training_id" value="' . (int) $id . '">';
			$html .= wp_nonce_field( 'hkl_anmeldung_' . $id, '_wpnonce', true, false );
			if ( $ist ) {
				$html .= '<span class="hkl-du">✓ Du bist angemeldet</span>';
				$html .= '<span class="hkl-heute-l">Ausrüstung an diesem Tag:</span>' . self::status_select( 'ausruestung', $ist, $ctx['standard'] );
				$html .= '<button type="submit" name="was" value="aendern">Ändern</button>';
				$html .= '<button type="submit" name="was" value="abmelden">Abmelden</button>';
			} else {
				$html .= '<span class="hkl-heute-l">Ausrüstung an diesem Tag:</span>' . self::status_select( 'ausruestung', $ctx['standard'] ? $ctx['standard'] : 'voll', $ctx['standard'] );
				$html .= '<button type="submit" name="was" value="anmelden">' . ( $event ? 'Ich nehme teil' : 'Anmelden' ) . '</button>';
			}
			$html .= '</form>';
		} elseif ( $darf && isset( $ctx['meine'][ $id ] ) ) {
			$html .= '<div class="hkl-du">✓ Du warst angemeldet</div>';
		}
		// Namen nur für Teilnehmende dieses Termins und für den Vorstand.
		if ( ! $m['abgesagt'] && ! empty( $ctx['mitgl'] ) && ( isset( $ctx['meine'][ $id ] ) || current_user_can( self::CAP_VERW ) ) ) {
			$rows   = self::registrations_for( $id );
			$gaeste = self::gaeste_for( $id );
			if ( $rows || $gaeste ) {
				$arten = self::gast_arten();
				$html .= '<details class="hkl-teiln"><summary>Wer kommt? (' . ( count( $rows ) + count( $gaeste ) ) . ')</summary><ul>';
				foreach ( $rows as $r ) {
					$u     = get_userdata( (int) $r->user_id );
					$html .= '<li>' . self::icon_svg( $r->ausruestung ) . ' ' . esc_html( $u ? $u->display_name : 'Gelöschter Benutzer' ) . HKL_Verwaltung::mitglied_abmelden_knopf( $id, (int) $r->user_id, $u ? $u->display_name : 'Mitglied' ) . '</li>';
				}
				foreach ( $gaeste as $g ) {
					$ik    = self::gast_icon( $g );
					$html .= '<li>' . self::icon_svg( $ik ) . ' ' . esc_html( $g->name ) . ' <small>(Gast, ' . esc_html( isset( $arten[ $g->art ] ) ? $arten[ $g->art ] : $g->art ) . ( 'gast' !== $ik ? ', ' . esc_html( self::stati()[ $ik ]['kurz'] ) : '' ) . ')</small>' . HKL_Verwaltung::gast_entfernen_knopf( $id, (int) $g->id ) . '</li>';
				}
				$html .= '</ul></details>';
			}
		}
		if ( ! empty( $ctx['mitgl'] ) ) {
			$html .= HKL_Verwaltung::card_tools( $id );
		}
		return $html . '</div>';
	}

	public static function status_form( $akt ) {
		$html  = '<form class="hkl-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		$html .= '<input type="hidden" name="action" value="hkl_ausruestung">';
		$html .= wp_nonce_field( 'hkl_ausruestung', '_wpnonce', true, false );
		$html .= self::status_select( 'ausruestung', $akt ? $akt : 'voll' );
		$html .= '<button type="submit">Speichern</button></form>';
		return $html;
	}

	/** [hkl_ausruestung] – Mitglieder setzen ihren Standard-Ausrüstungsstatus. */
	public static function shortcode_ausruestung() {
		$html = self::styles() . '<div class="hkl-kalender" id="hkl-kalender">' . self::meldung();
		if ( ! is_user_logged_in() ) {
			return $html . '<p>Bitte zuerst <a href="' . esc_url( HKL_Konto::login_url( get_permalink() ) ) . '">einloggen</a>.</p></div>';
		}
		$akt   = self::user_status( get_current_user_id() );
		$html .= '<p>Meine Fechtausrüstung (wird bei jeder Anmeldung vorausgewählt und lässt sich pro Training ändern):</p>';
		$html .= self::status_form( $akt );
		return $html . '</div>';
	}
}

require_once __DIR__ . '/einladungen.php';
require_once __DIR__ . '/news.php';
require_once __DIR__ . '/verwaltung.php';
require_once __DIR__ . '/konto.php';
require_once __DIR__ . '/bereich.php';
require_once __DIR__ . '/zahlungen.php';
require_once __DIR__ . '/inhalte.php';
require_once __DIR__ . '/beitritt.php';
require_once __DIR__ . '/verein.php';
require_once __DIR__ . '/qr.php';
require_once __DIR__ . '/updater.php';
require_once __DIR__ . '/import.php';
require_once __DIR__ . '/app.php';
require_once __DIR__ . '/kasse.php';
require_once __DIR__ . '/jahresrechnung.php';
require_once __DIR__ . '/titel-vorschlag.php';
require_once __DIR__ . '/abgleich.php';
require_once __DIR__ . '/willkommen.php';
require_once __DIR__ . '/einwilligung.php';
require_once __DIR__ . '/shop-verwaltung.php';
require_once __DIR__ . '/compendium.php';
require_once __DIR__ . '/forum.php';
require_once __DIR__ . '/austritt.php';
defined( 'HKL_TRAININGS_FILE' ) || define( 'HKL_TRAININGS_FILE', __FILE__ );

register_activation_hook( __FILE__, array( 'HKL_Trainings', 'activate' ) );
HKL_Trainings::init();
HKL_Einladungen::init();
HKL_News::init();
HKL_Verwaltung::init();
HKL_Konto::init();
HKL_Bereich::init();
HKL_Zahlungen::init();
HKL_Inhalte::init();
HKL_Beitritt::init();
HKL_Verein::init();
HKL_QR::init();
HKL_Updater::init();
HKL_Import::init();
HKL_App::init();
HKL_Kasse::init();
HKL_Jahresrechnung::init();
HKL_Titel_Vorschlag::init();
HKL_Abgleich::init();
HKL_Willkommen::init();
HKL_Einwilligung::init();
HKL_Shop_Verwaltung::init();
HKL_Compendium::init();
HKL_Forum::init();
HKL_Austritt::init();
// Keine öffentliche Registrierung: Konten entstehen nur über die Einladungslinks.
add_filter( 'option_users_can_register', '__return_zero' );
