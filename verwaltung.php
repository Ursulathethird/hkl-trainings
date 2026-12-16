<?php
/**
 * Terminverwaltung im Frontend: Der Vorstand erfasst, bearbeitet, sagt ab und löscht Termine
 * direkt im Kalender ([hkl_kalender]), ohne ins WordPress-Backend zu wechseln.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class HKL_Verwaltung {

	const MAX_SERIE = 120;

	public static function init() {
		add_action( 'admin_post_hkl_termin_speichern', array( __CLASS__, 'handle_speichern' ) );
		add_action( 'admin_post_hkl_termin_aktion', array( __CLASS__, 'handle_aktion' ) );
		add_action( 'admin_post_hkl_gast', array( __CLASS__, 'handle_gast' ) );
		add_action( 'admin_post_hkl_vs_teilnahme', array( __CLASS__, 'handle_teilnahme' ) );
	}

	/** Vorstand meldet ein Mitglied an oder ab. */
	public static function handle_teilnahme() {
		global $wpdb;
		$id = isset( $_POST['termin_id'] ) ? (int) $_POST['termin_id'] : 0;
		if ( ! self::darf() || ! $id || HKL_Trainings::CPT !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) ) {
			wp_die( 'Keine Berechtigung.' );
		}
		check_admin_referer( 'hkl_vs_teiln_' . $id );
		$uid = isset( $_POST['user_id'] ) ? (int) $_POST['user_id'] : 0;
		$t   = HKL_Trainings::table();
		if ( isset( $_POST['was'] ) && 'abmelden' === $_POST['was'] ) {
			$wpdb->delete( $t, array( 'training_id' => $id, 'user_id' => $uid ), array( '%d', '%d' ) ); // phpcs:ignore WordPress.DB
			self::zurueck( 'vs_abgemeldet', 0, 'hkl-t-' . $id );
		}
		$m = HKL_Trainings::get_meta( $id );
		if ( $m['abgesagt'] ) {
			self::zurueck( 'geschlossen', 0, 'hkl-t-' . $id );
		}
		$u = $uid ? get_userdata( $uid ) : false;
		if ( ! $u || ! user_can( $u, HKL_Trainings::CAP ) ) {
			self::zurueck( 'vs_wer_fehlt', 0, 'hkl-t-' . $id );
		}
		$status = isset( $_POST['ausruestung'] ) ? sanitize_key( $_POST['ausruestung'] ) : '';
		if ( ! isset( HKL_Trainings::stati()[ $status ] ) ) {
			$status = HKL_Trainings::user_status( $uid );
		}
		if ( ! $status ) {
			$status = 'keine';
		}
		$da = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t} WHERE training_id = %d AND user_id = %d", $id, $uid ) ); // phpcs:ignore WordPress.DB
		if ( $da ) {
			$wpdb->update( $t, array( 'ausruestung' => $status ), array( 'id' => (int) $da ), array( '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB
		} else {
			$wpdb->insert( $t, array( 'training_id' => $id, 'user_id' => $uid, 'ausruestung' => $status, 'created_at' => current_time( 'mysql' ) ), array( '%d', '%d', '%s', '%s' ) ); // phpcs:ignore WordPress.DB
		}
		self::zurueck( 'vs_angemeldet', 0, 'hkl-t-' . $id );
	}

	/** ✕ in «Wer kommt?»: Vorstand meldet ein Mitglied ab. */
	public static function mitglied_abmelden_knopf( $id, $uid, $name ) {
		if ( ! self::darf() || ! current_user_can( 'edit_post', $id ) ) {
			return '';
		}
		return ' <form class="hkl-gast-weg" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" onsubmit="return confirm(\'' . esc_js( $name . ' von diesem Training abmelden?' ) . '\')">'
			. '<input type="hidden" name="action" value="hkl_vs_teilnahme"><input type="hidden" name="termin_id" value="' . (int) $id . '"><input type="hidden" name="user_id" value="' . (int) $uid . '"><input type="hidden" name="was" value="abmelden">'
			. wp_nonce_field( 'hkl_vs_teiln_' . $id, '_wpnonce', true, false ) . '<button type="submit" title="Abmelden">✕</button></form>';
	}

	/** Vorstand erfasst oder entfernt einen Gast (Schnuppertraining / Besuch). */
	public static function handle_gast() {
		$id = isset( $_POST['termin_id'] ) ? (int) $_POST['termin_id'] : 0;
		if ( ! self::darf() || ! $id || HKL_Trainings::CPT !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) ) {
			wp_die( 'Keine Berechtigung.' );
		}
		check_admin_referer( 'hkl_gast_' . $id );
		global $wpdb;
		$t = HKL_Trainings::gast_table();
		if ( isset( $_POST['entfernen'] ) ) {
			$wpdb->delete( $t, array( 'id' => (int) $_POST['entfernen'], 'training_id' => $id ) ); // phpcs:ignore WordPress.DB
			self::zurueck( 'gast_entfernt', 0, 'hkl-t-' . $id );
		}
		$name = sanitize_text_field( wp_unslash( isset( $_POST['gast_name'] ) ? $_POST['gast_name'] : '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$wahl = isset( $_POST['gast_wahl'] ) ? sanitize_key( $_POST['gast_wahl'] ) : 'schnupper';
		$opt  = HKL_Trainings::gast_optionen();
		$o    = isset( $opt[ $wahl ] ) ? $opt[ $wahl ] : $opt['schnupper'];
		if ( '' === $name ) {
			self::zurueck( 'gast_name_fehlt', 0, 'hkl-t-' . $id );
		}
		$wpdb->insert( // phpcs:ignore WordPress.DB
			$t,
			array(
				'training_id' => $id,
				'name'        => mb_substr( $name, 0, 100 ),
				'art'         => $o[0],
				'ausruestung' => $o[1],
				'eigene'      => in_array( $o[1], array( 'voll', 'maske' ), true ) ? 1 : 0,
				'erfasst_von' => get_current_user_id(),
				'created_at'  => current_time( 'mysql' ),
			)
		);
		self::zurueck( 'gast_ok', 0, 'hkl-t-' . $id );
	}

	/** Kleiner ✕-Knopf in «Wer kommt?» (nur Vorstand). */
	public static function gast_entfernen_knopf( $id, $gast_id ) {
		if ( ! self::darf() || ! current_user_can( 'edit_post', $id ) ) {
			return '';
		}
		return ' <form class="hkl-gast-weg" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" onsubmit="return confirm(\'Gast entfernen?\')">'
			. '<input type="hidden" name="action" value="hkl_gast"><input type="hidden" name="termin_id" value="' . (int) $id . '"><input type="hidden" name="entfernen" value="' . (int) $gast_id . '">'
			. wp_nonce_field( 'hkl_gast_' . $id, '_wpnonce', true, false ) . '<button type="submit" value="gast_weg" title="Gast entfernen">✕</button></form>';
	}

	public static function darf() {
		return is_user_logged_in() && current_user_can( 'edit_hkl_trainings' );
	}

	private static function zurueck( $msg, $n = 0, $anker = 'hkl-kalender' ) {
		$ziel = wp_get_referer();
		$ziel = $ziel ? $ziel : home_url( '/' );
		$ziel = remove_query_arg( array( 'hkl_msg', 'hkl_n', 'hkl_bearbeiten', 'hkl_neu' ), $ziel );
		$args = array( 'hkl_msg' => $msg );
		if ( $n ) {
			$args['hkl_n'] = (int) $n;
		}
		wp_safe_redirect( add_query_arg( $args, $ziel ) . '#' . $anker );
		exit;
	}

	/* ------------------------------------------------------------------ *
	 * Speichern (neu, Serie oder bearbeiten)
	 * ------------------------------------------------------------------ */

	public static function handle_speichern() {
		check_admin_referer( 'hkl_termin_speichern' );
		if ( ! self::darf() ) {
			self::zurueck( 'keinrecht' );
		}
		$p    = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$id   = isset( $p['termin_id'] ) ? (int) $p['termin_id'] : 0;
		$typ  = ( isset( $p['typ'] ) && 'event' === $p['typ'] ) ? 'event' : 'training';
		$titel = sanitize_text_field( isset( $p['titel'] ) ? $p['titel'] : '' );
		if ( '' === $titel ) {
			$titel = 'event' === $typ ? 'Event' : 'Training';
		}
		$daten = array(
			'datum'    => isset( $p['datum'] ) ? (string) $p['datum'] : '',
			'beginn'   => isset( $p['beginn'] ) ? (string) $p['beginn'] : '',
			'ende'     => isset( $p['ende'] ) ? (string) $p['ende'] : '',
			'ort'      => isset( $p['ort'] ) ? (string) $p['ort'] : '',
			'hinweis'  => isset( $p['hinweis'] ) ? (string) $p['hinweis'] : '',
			'abgesagt' => false,
			'typ'      => $typ,
			'link'     => 'event' === $typ && isset( $p['link'] ) ? (string) $p['link'] : '',
			'bis'      => 'event' === $typ && isset( $p['bis'] ) ? (string) $p['bis'] : '',
			'halle'    => isset( $p['halle'] ) ? (int) $p['halle'] : 0,
			'speziell' => ! empty( $p['speziell'] ),
		);
		// Neue Turnhalle direkt aus dem Formular anlegen.
		if ( isset( $p['halle'] ) && 'neu' === $p['halle'] && current_user_can( HKL_Trainings::CAP_VERW ) ) {
			$name = sanitize_text_field( isset( $p['halle_name'] ) ? $p['halle_name'] : '' );
			if ( '' !== $name ) {
				$t = term_exists( $name, HKL_Trainings::TAX );
				$t = $t ? $t : wp_insert_term( $name, HKL_Trainings::TAX );
				if ( ! is_wp_error( $t ) ) {
					$tid   = (int) $t['term_id'];
					$farbe = sanitize_hex_color( isset( $p['halle_farbe'] ) ? $p['halle_farbe'] : '' );
					update_term_meta( $tid, 'hkl_farbe', $farbe ? $farbe : HKL_Trainings::FARBE_STD );
					update_term_meta( $tid, 'hkl_adresse', sanitize_text_field( isset( $p['halle_adresse'] ) ? $p['halle_adresse'] : '' ) );
					$daten['halle'] = $tid;
				}
			}
		}
		$start = DateTimeImmutable::createFromFormat( '!Y-m-d', $daten['datum'], wp_timezone() );
		if ( ! $start ) {
			self::zurueck( 'termin_fehler', 0, 'hkl-erfassen' );
		}

		// Bearbeiten eines bestehenden Termins.
		if ( $id ) {
			if ( HKL_Trainings::CPT !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) ) {
				self::zurueck( 'keinrecht' );
			}
			$alt               = HKL_Trainings::get_meta( $id );
			$daten['abgesagt'] = $alt['abgesagt'];
			wp_update_post( array( 'ID' => $id, 'post_title' => $titel ) );
			HKL_Trainings::save_meta( $id, $daten );
			$umfang = isset( $p['umfang'] ) ? sanitize_key( $p['umfang'] ) : 'diesen';
			if ( 'training' === $typ && in_array( $umfang, array( 'alle', 'folgende' ), true ) ) {
				$n = HKL_Trainings::serie_anwenden( $id, $daten, $titel, $alt['datum'], $umfang );
				self::zurueck( 'termin_serie_gespeichert', $n, 'hkl-t-' . $id );
			}
			self::zurueck( 'termin_gespeichert', 0, 'hkl-t-' . $id );
		}

		// Neu: einmalig oder als Serie.
		$wdh      = isset( $p['wiederholung'] ) ? sanitize_key( $p['wiederholung'] ) : 'keine';
		$schritt  = array( 'woechentlich' => 7, 'zweiwoechentlich' => 14 );
		$daten_liste = array( $start );
		if ( 'training' === $typ && isset( $schritt[ $wdh ] ) ) {
			$bis = DateTimeImmutable::createFromFormat( '!Y-m-d', isset( $p['wdh_bis'] ) ? (string) $p['wdh_bis'] : '', wp_timezone() );
			$max = $start->modify( '+1 year' );
			if ( ! $bis || $bis < $start ) {
				self::zurueck( 'termin_fehler_serie', 0, 'hkl-erfassen' );
			}
			$bis = $bis > $max ? $max : $bis;
			for ( $d = $start->modify( '+' . $schritt[ $wdh ] . ' days' ); $d <= $bis && count( $daten_liste ) < self::MAX_SERIE; $d = $d->modify( '+' . $schritt[ $wdh ] . ' days' ) ) {
				$daten_liste[] = $d;
			}
		}
		// Ausnahmen: In der Vorschau abgewählte Daten weglassen.
		if ( count( $daten_liste ) > 1 && ! empty( $p['wdh_liste'] ) ) {
			$gewaehlt    = isset( $p['wdh_daten'] ) ? array_map( 'strval', (array) $p['wdh_daten'] ) : array();
			$daten_liste = array_values(
				array_filter(
					$daten_liste,
					function ( $d ) use ( $gewaehlt ) {
						return in_array( $d->format( 'Y-m-d' ), $gewaehlt, true );
					}
				)
			);
			if ( ! $daten_liste ) {
				self::zurueck( 'termin_fehler_serie', 0, 'hkl-erfassen' );
			}
		}
		$daten['serie'] = count( $daten_liste ) > 1 ? HKL_Trainings::neue_serie() : '';
		$n = 0;
		foreach ( $daten_liste as $d ) {
			$neu = wp_insert_post(
				array(
					'post_type'   => HKL_Trainings::CPT,
					'post_status' => current_user_can( 'publish_hkl_trainings' ) ? 'publish' : 'pending',
					'post_title'  => $titel,
				)
			);
			if ( $neu && ! is_wp_error( $neu ) ) {
				$daten['datum'] = $d->format( 'Y-m-d' );
				HKL_Trainings::save_meta( $neu, $daten );
				$n++;
			}
		}
		self::zurueck( 'termin_erstellt', $n );
	}

	/* ------------------------------------------------------------------ *
	 * Absagen / Reaktivieren / Löschen
	 * ------------------------------------------------------------------ */

	public static function handle_aktion() {
		$id = isset( $_POST['termin_id'] ) ? (int) $_POST['termin_id'] : 0;
		check_admin_referer( 'hkl_termin_aktion_' . $id );
		if ( ! self::darf() || HKL_Trainings::CPT !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) ) {
			self::zurueck( 'keinrecht' );
		}
		$was = isset( $_POST['was'] ) ? sanitize_key( $_POST['was'] ) : '';
		if ( 'absagen' === $was ) {
			update_post_meta( $id, '_hkl_abgesagt', '1' );
			self::zurueck( 'termin_abgesagt', 0, 'hkl-t-' . $id );
		}
		if ( 'reaktivieren' === $was ) {
			update_post_meta( $id, '_hkl_abgesagt', '' );
			self::zurueck( 'termin_aktiviert', 0, 'hkl-t-' . $id );
		}
		if ( in_array( $was, array( 'serie_loeschen', 'serie_loeschen_folgende' ), true ) ) {
			$n = HKL_Trainings::serie_loeschen( $id, 'serie_loeschen' === $was ? 'alle' : 'folgende' );
			self::zurueck( 'serie_geloescht', $n );
		}
		if ( 'loeschen' === $was && current_user_can( 'delete_post', $id ) ) {
			wp_trash_post( $id );
			self::zurueck( 'termin_geloescht' );
		}
		self::zurueck( 'keinrecht' );
	}

	/* ------------------------------------------------------------------ *
	 * Darstellung
	 * ------------------------------------------------------------------ */

	public static function styles() {
		return '<style>
.hkl-verwaltung{border:1px dashed #9e9e9e;border-radius:8px;padding:10px 14px;margin:0 0 1.2em;background:#fafafa}
.hkl-verwaltung summary{cursor:pointer;font-weight:700}
.hkl-erfassen-form{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:10px 16px;margin-top:12px}
.hkl-erfassen-form label{display:flex;flex-direction:column;font-size:.9em;gap:3px}
.hkl-erfassen-form .hkl-voll{grid-column:1/-1}
.hkl-erfassen-form input,.hkl-erfassen-form select{padding:6px;font-size:1em;max-width:100%}
.hkl-erfassen-form .hkl-reihe{display:flex;gap:8px;align-items:center}
.hkl-erfassen-form fieldset{border:0;padding:0;margin:0;display:flex;gap:16px;flex-wrap:wrap}
.hkl-erfassen-form fieldset label{flex-direction:row;align-items:center;font-size:1em}
.hkl-erfassen-form button{padding:8px 16px;font-weight:600}
.hkl-erfassen-form label.hkl-check{flex-direction:row}
.hkl-erfassen-form .hkl-umfang{flex-direction:column;gap:4px;border:1px solid #f0c36d;background:#fff8e1;border-radius:6px;padding:8px 12px}
.hkl-erfassen-form .hkl-umfang legend{font-weight:600;padding:0 4px}
.hkl-wdh-vorschau{border:1px solid #ddd;border-radius:6px;padding:8px 12px;background:#fff}
.hkl-wdh-liste{display:grid;grid-template-columns:repeat(auto-fill,minmax(170px,1fr));gap:2px 12px;margin-top:6px;max-height:260px;overflow:auto}
.hkl-erfassen-form .hkl-wdh-liste label{flex-direction:row;align-items:center;gap:6px;font-size:.92em}
.hkl-tools{display:flex;flex-wrap:wrap;gap:6px;align-items:center;margin-top:10px;padding-top:8px;border-top:1px dashed #ddd;font-size:.9em}
.hkl-tools form{display:inline}
.hkl-tools details{flex-basis:100%}
.hkl-tools ul{margin:.4em 0 0 1.2em;padding:0}
</style>';
	}

	/** Formular «Termin erfassen» bzw. «Termin bearbeiten» (oberhalb des Kalenders). */
	public static function panel() {
		if ( ! self::darf() ) {
			return '';
		}
		$edit_id = isset( $_GET['hkl_bearbeiten'] ) ? (int) $_GET['hkl_bearbeiten'] : 0; // phpcs:ignore WordPress.Security.NonceVerification
		if ( $edit_id && ( HKL_Trainings::CPT !== get_post_type( $edit_id ) || ! current_user_can( 'edit_post', $edit_id ) ) ) {
			$edit_id = 0;
		}
		$m     = $edit_id ? HKL_Trainings::get_meta( $edit_id ) : array( 'typ' => 'training', 'datum' => '', 'beginn' => '', 'ende' => '', 'ort' => '', 'hinweis' => '', 'link' => '', 'bis' => '', 'speziell' => false, 'serie' => '' );
		$h     = $edit_id ? HKL_Trainings::halle( $edit_id ) : null;
		$titel = $edit_id ? get_the_title( $edit_id ) : '';
		$neu_t = isset( $_GET['hkl_neu'] ) ? sanitize_text_field( wp_unslash( $_GET['hkl_neu'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! $edit_id && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $neu_t ) ) {
			$m['datum'] = $neu_t;
		} else {
			$neu_t = '';
		}

		$html  = self::styles();
		$html .= '<details class="hkl-verwaltung" id="hkl-erfassen"' . ( $edit_id || $neu_t ? ' open' : '' ) . '>';
		$html .= '<summary>' . ( $edit_id ? '✏️ Termin bearbeiten' : '➕ Termin erfassen (Vorstand)' ) . '</summary>';
		$html .= '<form class="hkl-erfassen-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		$html .= '<input type="hidden" name="action" value="hkl_termin_speichern"><input type="hidden" name="termin_id" value="' . (int) $edit_id . '">';
		$html .= wp_nonce_field( 'hkl_termin_speichern', '_wpnonce', true, false );

		$html .= '<fieldset class="hkl-voll"><label><input type="radio" name="typ" value="training"' . checked( $m['typ'], 'training', false ) . '> Training</label>';
		$html .= '<label><input type="radio" name="typ" value="event"' . checked( $m['typ'], 'event', false ) . '> Event / Turnier</label></fieldset>';

		$html .= '<label>Titel<input type="text" name="titel" value="' . esc_attr( $titel ) . '" placeholder="z.B. Langschwert, Swiss Open"' . HKL_Titel_Vorschlag::attr() . '></label>' . HKL_Titel_Vorschlag::js();
		$html .= '<label>Datum<input type="date" name="datum" value="' . esc_attr( $m['datum'] ) . '" required></label>';
		$html .= '<label>Zeit<span class="hkl-reihe"><input type="time" name="beginn" value="' . esc_attr( $m['beginn'] ) . '"> bis <input type="time" name="ende" value="' . esc_attr( $m['ende'] ) . '"></span></label>';
		$html .= '<label>Turnhalle' . HKL_Trainings::hallen_select( 'halle', $h ? $h->term_id : 0 ) . '</label>';
		$html .= '<label data-hkl-halle-neu>Name der neuen Turnhalle<input type="text" name="halle_name" placeholder="z.B. Turnhalle Tribschen"></label>';
		$html .= '<label data-hkl-halle-neu>Adresse<input type="text" name="halle_adresse" placeholder="Strasse, PLZ Ort"></label>';
		$html .= '<label data-hkl-halle-neu>Farbe im Kalender<input type="color" name="halle_farbe" value="#1565c0" style="height:38px"></label>';
		$html .= '<label>Anderer Ort<input type="text" name="ort" value="' . esc_attr( $m['ort'] ) . '" placeholder="falls keine Turnhalle"></label>';

		if ( ! $edit_id ) {
			$html .= '<label data-hkl-nur="training">Wiederholen<select name="wiederholung">'
				. '<option value="keine">Nein, einmalig</option>'
				. '<option value="woechentlich">Jede Woche</option>'
				. '<option value="zweiwoechentlich">Alle 2 Wochen</option></select></label>';
			$html .= '<label data-hkl-nur="training">Wiederholen bis<input type="date" name="wdh_bis"></label>';
			$html .= '<div class="hkl-voll hkl-wdh-vorschau" data-hkl-nur="training" hidden><input type="hidden" name="wdh_liste" value=""><strong>Diese Termine werden erstellt</strong> <span class="hkl-wdh-anz"></span><br><small>Häkchen entfernen, um einzelne Daten auszulassen (z. B. Feiertage oder Ferien).</small><div class="hkl-wdh-liste"></div></div>';
		}

		$html .= '<label data-hkl-nur="event">Letzter Tag (mehrtägig)<input type="date" name="bis" value="' . esc_attr( $m['bis'] ) . '"></label>';
		$html .= '<label data-hkl-nur="event">Website Veranstalter<input type="url" name="link" value="' . esc_attr( $m['link'] ) . '" placeholder="https://…"></label>';
		$html .= '<label class="hkl-voll hkl-check"><span><input type="checkbox" name="speziell" value="1"' . checked( ! empty( $m['speziell'] ), true, false ) . '> ⭐ Speziell (im Kalender gold eingerahmt mit Stern)</span></label>';
		if ( $edit_id && '' !== $m['serie'] && 'training' === $m['typ'] ) {
			$anz   = count( HKL_Trainings::serie_termine( $m['serie'] ) );
			$html .= '<fieldset class="hkl-voll hkl-umfang"><legend>Dieser Termin gehört zu einer Serie (' . (int) $anz . ' Termine). Änderung speichern für:</legend>'
				. '<label><input type="radio" name="umfang" value="diesen" checked> nur diesen Termin</label>'
				. '<label><input type="radio" name="umfang" value="folgende"> diesen und alle folgenden</label>'
				. '<label><input type="radio" name="umfang" value="alle"> alle Termine der Serie</label></fieldset>';
		}
		$html .= '<label class="hkl-voll">Hinweis (öffentlich)<input type="text" name="hinweis" value="' . esc_attr( $m['hinweis'] ) . '" placeholder="z.B. Schwerpunkt Ringen, Anmeldung beim Veranstalter bis …"></label>';
		$html .= '<div class="hkl-voll"><button type="submit">' . ( $edit_id ? 'Änderungen speichern' : 'Termin speichern' ) . '</button>';
		if ( $edit_id ) {
			$html .= ' <a href="' . esc_url( remove_query_arg( 'hkl_bearbeiten' ) ) . '#hkl-t-' . (int) $edit_id . '">Abbrechen</a>';
		}
		if ( current_user_can( HKL_Trainings::CAP_VERW ) ) {
			$html .= ' · <a href="' . esc_url( admin_url( 'edit-tags.php?taxonomy=' . HKL_Trainings::TAX . '&post_type=' . HKL_Trainings::CPT ) ) . '">Turnhallen verwalten</a>';
		}
		$html .= '</div></form></details>';

		// Vorschau der Serientermine mit Ausnahmen.
		$html .= '<script>(function(){var f=document.querySelector("#hkl-erfassen form");if(!f||!f.wiederholung)return;var box=f.querySelector(".hkl-wdh-vorschau"),liste=box.querySelector(".hkl-wdh-liste"),anz=box.querySelector(".hkl-wdh-anz"),aus={};'
			. 'var tg=["So","Mo","Di","Mi","Do","Fr","Sa"],mt=["Jan.","Feb.","März","Apr.","Mai","Juni","Juli","Aug.","Sep.","Okt.","Nov.","Dez."];'
			. 'function iso(d){return d.getFullYear()+"-"+("0"+(d.getMonth()+1)).slice(-2)+"-"+("0"+d.getDate()).slice(-2);}'
			. 'function zeichne(){var t=(f.querySelector("input[name=typ]:checked")||{}).value,s={woechentlich:7,zweiwoechentlich:14}[f.wiederholung.value],a=f.datum.value,b=f.wdh_bis.value;liste.innerHTML="";'
			. 'if(t!=="training"||!s||!a||!b||b<a){box.hidden=true;f.wdh_liste.value="";return;}var d=new Date(a+"T12:00:00"),e=new Date(b+"T12:00:00"),max=new Date(d);max.setFullYear(max.getFullYear()+1);if(e>max)e=max;var n=0,k=0;'
			. 'while(d<=e&&n<' . (int) self::MAX_SERIE . '){var v=iso(d),l=document.createElement("label"),c=document.createElement("input");c.type="checkbox";c.name="wdh_daten[]";c.value=v;c.checked=!aus[v];c.onchange=function(){aus[this.value]=!this.checked;zaehle();};l.appendChild(c);l.appendChild(document.createTextNode(" "+tg[d.getDay()]+", "+d.getDate()+". "+mt[d.getMonth()]+" "+d.getFullYear()));liste.appendChild(l);n++;d.setDate(d.getDate()+s);}'
			. 'box.hidden=false;box.style.display="";f.wdh_liste.value="1";zaehle();}'
			. 'function zaehle(){var c=liste.querySelectorAll("input:checked").length,t=liste.querySelectorAll("input").length;anz.textContent="("+c+" von "+t+")";}'
			. '["change","input"].forEach(function(ev){f.addEventListener(ev,function(e){if(e.target&&e.target.name==="wdh_daten[]")return;zeichne();});});zeichne();})();</script>';

		// Felder je nach Art ein-/ausblenden.
		$html .= '<script>(function(){var f=document.querySelector("#hkl-erfassen form");if(!f)return;function u(){var t=(f.querySelector("input[name=typ]:checked")||{}).value||"training";f.querySelectorAll("[data-hkl-nur]").forEach(function(e){e.style.display=e.getAttribute("data-hkl-nur")===t?"":"none";});var h=f.querySelector("select[name=halle]"),n=h&&h.value==="neu";f.querySelectorAll("[data-hkl-halle-neu]").forEach(function(e){e.style.display=n?"":"none";});}f.addEventListener("change",u);u();})();</script>';
		return $html;
	}

	/** Werkzeuge pro Termin (Bearbeiten, Absagen, Löschen, Teilnehmende). */
	public static function card_tools( $id ) {
		if ( ! self::darf() || ! current_user_can( 'edit_post', $id ) ) {
			return '';
		}
		$m     = HKL_Trainings::get_meta( $id );
		$nonce = wp_nonce_field( 'hkl_termin_aktion_' . $id, '_wpnonce', true, false );
		$form  = function ( $was, $label, $confirm = '' ) use ( $id, $nonce ) {
			return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . ( $confirm ? ' onsubmit="return confirm(\'' . esc_js( $confirm ) . '\')"' : '' ) . '>'
				. '<input type="hidden" name="action" value="hkl_termin_aktion"><input type="hidden" name="termin_id" value="' . (int) $id . '">'
				. $nonce . '<button type="submit" name="was" value="' . esc_attr( $was ) . '">' . esc_html( $label ) . '</button></form>';
		};
		$html  = '<div class="hkl-tools"><strong>Vorstand:</strong>';
		$html .= '<a href="' . esc_url( add_query_arg( 'hkl_bearbeiten', $id ) ) . '#hkl-erfassen">Bearbeiten</a>';
		$html .= $m['abgesagt'] ? $form( 'reaktivieren', 'Wieder ansetzen' ) : $form( 'absagen', 'Absagen', 'Diesen Termin absagen? Er erscheint dann durchgestrichen im Kalender, und niemand kann sich mehr anmelden.' );
		if ( current_user_can( 'delete_post', $id ) ) {
			$html .= $form( 'loeschen', 'Löschen', 'Diesen Termin wirklich löschen?' );
			if ( '' !== $m['serie'] ) {
				$anz   = count( HKL_Trainings::serie_termine( $m['serie'] ) );
				$html .= $form( 'serie_loeschen_folgende', 'Ab hier löschen', 'Diesen und alle folgenden Termine dieser Serie löschen?' );
				$html .= $form( 'serie_loeschen', 'Ganze Serie löschen (' . $anz . ')', 'Wirklich alle ' . $anz . ' Termine dieser Serie löschen? Sie landen im Papierkorb und lassen sich dort wiederherstellen.' );
			}
		}
		if ( ! $m['abgesagt'] ) {
			$arten = '';
			foreach ( HKL_Trainings::gast_optionen() as $k => $o ) {
				$arten .= '<option value="' . esc_attr( $k ) . '">' . esc_html( $o[2] ) . '</option>';
			}
			static $mitglieder = null;
			if ( null === $mitglieder ) {
				$mitglieder = get_users( array( 'capability' => HKL_Trainings::CAP, 'orderby' => 'display_name', 'order' => 'ASC', 'fields' => array( 'ID', 'display_name' ) ) );
			}
			$schon = array();
			foreach ( HKL_Trainings::registrations_for( $id ) as $r ) {
				$schon[ (int) $r->user_id ] = true;
			}
			$wer = '';
			foreach ( $mitglieder as $u ) {
				if ( ! isset( $schon[ (int) $u->ID ] ) ) {
					$wer .= '<option value="' . (int) $u->ID . '">' . esc_html( $u->display_name ) . '</option>';
				}
			}
			$ausr = '<option value="">Ausrüstung wie im Profil</option>';
			foreach ( HKL_Trainings::stati() as $k => $st ) {
				$ausr .= '<option value="' . esc_attr( $k ) . '">' . esc_html( $st['kurz'] ) . '</option>';
			}
			if ( $wer ) {
				$html .= '<details class="hkl-gast-neu"><summary>➕ Mitglied anmelden</summary><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
					. '<input type="hidden" name="action" value="hkl_vs_teilnahme"><input type="hidden" name="termin_id" value="' . (int) $id . '"><input type="hidden" name="was" value="anmelden">' . wp_nonce_field( 'hkl_vs_teiln_' . $id, '_wpnonce', true, false )
					. '<select name="user_id" aria-label="Mitglied" required><option value="">Mitglied wählen …</option>' . $wer . '</select>'
					. '<select name="ausruestung" aria-label="Ausrüstung">' . $ausr . '</select>'
					. '<button type="submit">Anmelden</button></form></details>';
			}
			$html .= '<details class="hkl-gast-neu"><summary>➕ Gast hinzufügen</summary><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'
				. '<input type="hidden" name="action" value="hkl_gast"><input type="hidden" name="termin_id" value="' . (int) $id . '">' . wp_nonce_field( 'hkl_gast_' . $id, '_wpnonce', true, false )
				. '<input type="text" name="gast_name" placeholder="Name des Gastes" required maxlength="100">'
				. '<select name="gast_wahl" aria-label="Art und Ausrüstung">' . $arten . '</select>'
				. '<button type="submit" value="gast">Gast eintragen</button></form></details>';
		}
		return $html . '</div>';
	}
}
