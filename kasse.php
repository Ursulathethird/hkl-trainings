<?php
/**
 * Kasse: Rolle «Kassier», Einnahmen und Ausgaben, überfällige Rechnungen,
 * Zahlungsrhythmus der Mitglieder und Jahresrechnung (für die Steuer).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class HKL_Kasse {

	const ROLE        = 'hkl_kassier';
	const META_RHYTH  = 'hkl_rhythmus';
	const OPT_KONTO   = 'hkl_kontostand';  // [jahr => betrag per 31.12.]
	const OPT_SCHULD  = 'hkl_schulden';    // [jahr => betrag per 31.12.]

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'hkl_buchungen';
	}

	public static function init() {
		add_action( 'admin_post_hkl_buchung', array( __CLASS__, 'handle_buchung' ) );
		add_action( 'admin_post_hkl_bilanz', array( __CLASS__, 'handle_bilanz' ) );
		add_action( 'admin_post_hkl_rhythmus', array( __CLASS__, 'handle_rhythmus' ) );
		add_action( 'admin_post_hkl_buchungen_export', array( __CLASS__, 'handle_export' ) );
		add_action( 'template_redirect', array( __CLASS__, 'jahresbericht' ), 1 );
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$t = self::table();
		dbDelta(
			"CREATE TABLE {$t} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				datum date NOT NULL,
				art varchar(10) NOT NULL DEFAULT 'ausgabe',
				kategorie varchar(100) NOT NULL DEFAULT '',
				betrag decimal(10,2) NOT NULL DEFAULT 0,
				beschreibung varchar(255) NOT NULL DEFAULT '',
				erfasst_von bigint(20) unsigned NOT NULL DEFAULT 0,
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY datum (datum)
			) {$wpdb->get_charset_collate()};"
		);
	}

	/** Rolle «Kassier» = alle Vorstandsrechte plus Mitglieder & Beiträge. Der übrige Vorstand verliert die Kasse. */
	public static function rollen( $vorstand_caps ) {
		if ( ! get_role( self::ROLE ) ) {
			add_role( self::ROLE, 'Kassier', array( 'read' => true ) );
		}
		$k = get_role( self::ROLE );
		if ( $k ) {
			foreach ( array_merge( $vorstand_caps, array( HKL_Zahlungen::CAP ) ) as $c ) {
				$k->add_cap( $c );
			}
		}
		$vs = get_role( HKL_Trainings::ROLE_VS );
		if ( $vs && $vs->has_cap( HKL_Zahlungen::CAP ) ) {
			$vs->remove_cap( HKL_Zahlungen::CAP );
		}
		$admin = get_role( 'administrator' );
		if ( $admin ) {
			$admin->add_cap( HKL_Zahlungen::CAP );
		}
	}

	/** Alle Rollen, die als Mitglied zählen. */
	public static function mitglied_rollen() {
		return array( HKL_Trainings::ROLE, HKL_Trainings::ROLE_VS, self::ROLE );
	}

	public static function chf( $b ) {
		return HKL_Zahlungen::chf( $b );
	}

	private static function zahl( $s ) {
		$s = str_replace( array( 'CHF', 'Fr.', "'", '’', ' ' ), '', (string) $s );
		$s = str_replace( ',', '.', $s );
		return is_numeric( $s ) ? round( (float) $s, 2 ) : null;
	}

	private static function zurueck( $msg, $jahr, $anker = 'hkl-kasse' ) {
		$url = wp_get_referer() ? wp_get_referer() : HKL_Verein::seite_url();
		$url = remove_query_arg( array( 'hkl_msg', 'jahr' ), strtok( (string) $url, '#' ) );
		wp_safe_redirect( add_query_arg( array( 'hkl_msg' => $msg, 'jahr' => (int) $jahr ), $url ) . '#' . $anker );
		exit;
	}

	/* ------------------------------------------------------------------ *
	 * Zahlungsrhythmus
	 * ------------------------------------------------------------------ */

	public static function rhythmen() {
		return array(
			'jahr'     => 'Jährlich (ganzer Beitrag im Januar)',
			'semester' => 'Halbjährlich (2 Raten: Januar und Juli)',
			'quartal'  => 'Vierteljährlich (4 Raten: Januar, April, Juli, Oktober)',
		);
	}

	public static function rhythmus( $uid ) {
		$r = (string) get_user_meta( (int) $uid, self::META_RHYTH, true );
		return in_array( $r, array( 'semester', 'quartal' ), true ) ? $r : 'jahr';
	}

	public static function rhythmus_kurz( $r ) {
		return 'quartal' === $r ? 'Quartal' : ( 'semester' === $r ? 'Semester' : 'Jahr' );
	}

	/** Mitglied (oder Kassier für ein Mitglied) speichert den Rhythmus. */
	public static function handle_rhythmus() {
		$uid = isset( $_POST['user_id'] ) ? (int) $_POST['user_id'] : get_current_user_id(); // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! is_user_logged_in() || ( get_current_user_id() !== $uid && ! current_user_can( HKL_Zahlungen::CAP ) ) ) {
			wp_die( 'Keine Berechtigung.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'hkl_rhythmus_' . $uid );
		$r = isset( $_POST['rhythmus'] ) ? sanitize_key( $_POST['rhythmus'] ) : 'jahr';
		$neu = self::rhythmus_setzen( $uid, $r );
		$url = wp_get_referer() ? wp_get_referer() : home_url( '/' );
		wp_safe_redirect( add_query_arg( 'hkl_msg', $neu ? 'rhythmus_neu' : 'rhythmus', remove_query_arg( 'hkl_msg', strtok( $url, '#' ) ) ) . '#hkl-rhythmus' );
		exit;
	}

	/** Auswahl im Bereich «Meine Zahlungen». */
	public static function rhythmus_formular() {
		$uid = get_current_user_id();
		if ( ! $uid || 'aktiv' !== HKL_Verein::status( $uid ) ) {
			return '';
		}
		$akt  = self::rhythmus( $uid );
		$msg  = isset( $_GET['hkl_msg'] ) ? sanitize_key( $_GET['hkl_msg'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$ok   = in_array( $msg, array( 'rhythmus', 'rhythmus_neu' ), true );
		$html = '<details id="hkl-rhythmus" class="hkl-rhythmus" style="margin:0 0 14px;background:#f6f8fa;border-radius:6px;padding:8px 12px"' . ( $ok ? ' open' : '' ) . '><summary>🗓 Mitgliederbeitrag: ' . esc_html( self::rhythmus_kurz( $akt ) === 'Jahr' ? 'jährlich' : ( 'Semester' === self::rhythmus_kurz( $akt ) ? 'halbjährlich' : 'vierteljährlich' ) ) . ' bezahlen (ändern)</summary>';
		if ( $ok ) {
			$html .= '<p class="ok" style="margin:8px 0">' . ( 'rhythmus_neu' === $msg ? 'Gespeichert. Deine offene Beitragsrechnung wurde durch eine neue im gewählten Rhythmus ersetzt. Bereits bezahlte Raten sind angerechnet.' : 'Gespeichert. Die Wahl gilt für alle Beitragsrechnungen, die noch offen sind oder noch kommen.' ) . '</p>';
		}
		$html .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin-top:8px"><input type="hidden" name="action" value="hkl_rhythmus"><input type="hidden" name="user_id" value="' . (int) $uid . '">' . wp_nonce_field( 'hkl_rhythmus_' . $uid, '_wpnonce', true, false );
		foreach ( self::rhythmen() as $k => $l ) {
			$html .= '<label style="display:block;margin:4px 0"><input type="radio" name="rhythmus" value="' . esc_attr( $k ) . '"' . checked( $akt, $k, false ) . '> ' . esc_html( $l ) . '</label>';
		}
		$html .= '<p><small>Der Jahresbeitrag bleibt gleich, er wird nur aufgeteilt. Eine noch offene Beitragsrechnung wird durch eine neue ersetzt, bereits bezahlte Raten werden angerechnet. Hast du die alte Rechnung schon bezahlt, gilt deine Zahlung trotzdem.</small></p><button type="submit" class="hkl-qr-print">Speichern</button></form></details>';
		return $html;
	}

	/**
	 * Beitragsrechnung für ein Jahr erstellen, je nach Rhythmus in Raten.
	 * Merker pro Jahr: hkl_jb_{J}_bis (abgerechnete Monate), hkl_jb_{J}_summe, hkl_jb_{J} (ganz erledigt).
	 */
	public static function beitrag_rate( $user, $jahr, $monat = null ) {
		global $wpdb;
		$uid = $user->ID;
		if ( get_user_meta( $uid, 'hkl_jb_' . $jahr, true ) ) {
			return false;
		}
		$jetzt_jahr = (int) current_time( 'Y' );
		if ( $jahr > $jetzt_jahr && null === $monat ) {
			return false;
		}
		list( $betrag_jahr, $faellig_jahr, $hinweis ) = HKL_Verein::beitrag_fuer( $uid, $jahr );
		$bis       = (int) get_user_meta( $uid, 'hkl_jb_' . $jahr . '_bis', true );
		$summe     = (float) get_user_meta( $uid, 'hkl_jb_' . $jahr . '_summe', true );
		$ab_monat  = self::ab_monat( $uid, $jahr );
		$bis   = max( $bis, $ab_monat - 1 );
		$monat = null !== $monat ? (int) $monat : ( $jahr < $jetzt_jahr ? 12 : (int) current_time( 'n' ) );
		if ( $bis >= $monat || $bis >= 12 ) {
			return false;
		}
		$r = self::rhythmus( $uid );
		$l = 'quartal' === $r ? 3 : ( 'semester' === $r ? 6 : 12 );
		$s = $bis + 1;
		$e = min( 12, max( $s, (int) ceil( $monat / $l ) * $l ) );
		$rest   = max( 0, $betrag_jahr - $summe );
		$betrag = $e >= 12 ? $rest : round( $rest * ( $e - $s + 1 ) / ( 12 - $bis ) * 20 ) / 20;

		$mon = array( 1 => 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember' );
		if ( $s <= $ab_monat && 12 === $e ) {
			$bez = 'Jahresbeitrag ' . (int) $jahr;
		} elseif ( 3 === $e - $s + 1 && 0 === ( $s - 1 ) % 3 ) {
			$bez = 'Mitgliederbeitrag ' . (int) $jahr . ', ' . ( ( $s - 1 ) / 3 + 1 ) . '. Quartal';
		} elseif ( 6 === $e - $s + 1 && ( 1 === $s || 7 === $s ) ) {
			$bez = 'Mitgliederbeitrag ' . (int) $jahr . ', ' . ( 1 === $s ? '1' : '2' ) . '. Semester';
		} else {
			$bez = 'Mitgliederbeitrag ' . (int) $jahr . ', ' . $mon[ $s ] . ( $s !== $e ? '–' . $mon[ $e ] : '' );
		}
		$faellig = ( $s <= $ab_monat ) ? $faellig_jahr : gmdate( 'Y-m-d', strtotime( sprintf( '%04d-%02d-01 +30 days', $jahr, $s ) ) );
		if ( $faellig < current_time( 'Y-m-d' ) && $s > $ab_monat ) {
			$faellig = gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) . ' +30 days' ) );
		}
		if ( 12 !== $l || $s > $ab_monat ) {
			$hinweis = trim( $hinweis . ' · ' . ( 'jahr' === $r ? 'Restbetrag' : 'Rate (' . self::rhythmus_kurz( $r ) . ')' ) . ', Jahresbeitrag ' . self::chf( $betrag_jahr ), ' ·' );
		}
		$t     = HKL_Zahlungen::table();
		$email = strtolower( $user->user_email );
		$da    = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t} WHERE email = %s AND bezeichnung = %s", $email, $bez ) ); // phpcs:ignore WordPress.DB
		if ( ! $da && $betrag > 0 ) {
			$wpdb->insert( $t, array( 'email' => $email, 'bezeichnung' => $bez, 'betrag' => $betrag, 'faellig' => $faellig, 'notiz' => $hinweis, 'referenz' => '', 'updated_at' => current_time( 'mysql' ) ) ); // phpcs:ignore WordPress.DB
		}
		update_user_meta( $uid, 'hkl_jb_' . $jahr . '_bis', $e );
		update_user_meta( $uid, 'hkl_jb_' . $jahr . '_summe', (string) round( $summe + $betrag, 2 ) );
		if ( $e >= 12 ) {
			update_user_meta( $uid, 'hkl_jb_' . $jahr, current_time( 'mysql' ) );
		}
		return true;
	}

	/* ------------------------------------------------------------------ *
	 * Zahlungsrhythmus wechseln, auch wenn schon eine Rechnung offen ist
	 * ------------------------------------------------------------------ */

	const OPT_ERSETZT = 'hkl_ersetzte_rechnungen'; // [posten_id => Daten der ersetzten Rechnung]

	/** Erster Monat, für den im Jahr ein Beitrag geschuldet ist (Eintritt unter dem Jahr). */
	public static function ab_monat( $uid, $jahr ) {
		$ein = HKL_Verein::eintritt( $uid );
		if ( $ein && (int) substr( $ein, 0, 4 ) === (int) $jahr && $ein > $jahr . '-' . get_option( HKL_Verein::OPT_FAELLIG, '01-31' ) && get_option( HKL_Verein::OPT_PRORATA, '1' ) ) {
			return (int) substr( $ein, 5, 2 );
		}
		return 1;
	}

	/** Welche Monate deckt eine Beitragsrechnung ab? [von, bis] oder null, wenn nicht erkennbar. */
	public static function monate( $bez, $uid, $jahr ) {
		$jahr = (int) $jahr;
		if ( 'Jahresbeitrag ' . $jahr === $bez ) {
			return array( self::ab_monat( $uid, $jahr ), 12 );
		}
		$p = 'Mitgliederbeitrag ' . $jahr . ', ';
		if ( 0 !== strpos( $bez, $p ) ) {
			return null;
		}
		$rest = substr( $bez, strlen( $p ) );
		if ( preg_match( '/^([1-4])\. Quartal$/', $rest, $m ) ) {
			return array( ( (int) $m[1] - 1 ) * 3 + 1, (int) $m[1] * 3 );
		}
		if ( preg_match( '/^([12])\. Semester$/', $rest, $m ) ) {
			return '1' === $m[1] ? array( 1, 6 ) : array( 7, 12 );
		}
		$mon = array_flip( array( 1 => 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember' ) );
		$t   = explode( '–', $rest );
		if ( isset( $mon[ $t[0] ] ) && ( 1 === count( $t ) || ( 2 === count( $t ) && isset( $mon[ $t[1] ] ) ) ) ) {
			return array( $mon[ $t[0] ], $mon[ end( $t ) ] );
		}
		return null;
	}

	/** Beitragsrechnungen eines Mitglieds für ein Jahr, mit erkannten Monaten (Felder von/bis). */
	public static function beitrag_zeilen( $uid, $jahr ) {
		global $wpdb;
		$u = get_userdata( (int) $uid );
		if ( ! $u ) {
			return array();
		}
		$t    = HKL_Zahlungen::table();
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE email = %s AND ( bezeichnung = %s OR bezeichnung LIKE %s ) ORDER BY faellig ASC, id ASC", strtolower( $u->user_email ), 'Jahresbeitrag ' . (int) $jahr, $wpdb->esc_like( 'Mitgliederbeitrag ' . (int) $jahr . ',' ) . '%' ) ); // phpcs:ignore WordPress.DB
		foreach ( $rows as $r ) {
			$m      = self::monate( $r->bezeichnung, $uid, $jahr );
			$r->von = $m ? $m[0] : null;
			$r->bis = $m ? $m[1] : null;
		}
		return $rows;
	}

	/** Abrechnungsstand (bis welcher Monat, welche Summe) aus den vorhandenen Rechnungen neu setzen. */
	private static function stand_setzen( $uid, $jahr, $rows ) {
		$bis   = 0;
		$summe = 0.0;
		foreach ( $rows as $r ) {
			$bis    = max( $bis, (int) $r->bis );
			$summe += (float) $r->betrag;
		}
		update_user_meta( $uid, 'hkl_jb_' . (int) $jahr . '_bis', $bis );
		update_user_meta( $uid, 'hkl_jb_' . (int) $jahr . '_summe', (string) round( $summe, 2 ) );
		if ( $bis >= 12 ) {
			update_user_meta( $uid, 'hkl_jb_' . (int) $jahr, current_time( 'mysql' ) );
		} else {
			delete_user_meta( $uid, 'hkl_jb_' . (int) $jahr );
		}
	}

	/** Offene Rechnung aus der Liste nehmen, aber merken: Zahlungen mit ihrer Nummer werden weiter erkannt. */
	public static function ersetzen( $r, $uid, $jahr ) {
		global $wpdb;
		$alle = (array) get_option( self::OPT_ERSETZT, array() );
		foreach ( $alle as $id => $x ) {
			if ( (int) $x['jahr'] < (int) current_time( 'Y' ) - 2 ) {
				unset( $alle[ $id ] );
			}
		}
		$alle[ (int) $r->id ] = array(
			'uid'         => (int) $uid,
			'jahr'        => (int) $jahr,
			'email'       => $r->email,
			'bezeichnung' => $r->bezeichnung,
			'betrag'      => (float) $r->betrag,
			'faellig'     => $r->faellig,
			'notiz'       => $r->notiz,
			'referenz'    => $r->referenz,
			'von'         => (int) $r->von,
			'bis'         => (int) $r->bis,
			'am'          => current_time( 'mysql' ),
		);
		update_option( self::OPT_ERSETZT, $alle, false );
		$wpdb->delete( HKL_Zahlungen::table(), array( 'id' => (int) $r->id ) );
	}

	/** Daten einer ersetzten Rechnung oder null. */
	public static function ersetzt( $id ) {
		$alle = (array) get_option( self::OPT_ERSETZT, array() );
		return isset( $alle[ (int) $id ] ) ? $alle[ (int) $id ] : null;
	}

	/** Ersetzte Rechnungen mit genau diesem Betrag (für die Zuordnung ohne Rechnungsnummer). */
	public static function ersetzt_mit_betrag( $betrag ) {
		$out = array();
		foreach ( (array) get_option( self::OPT_ERSETZT, array() ) as $id => $x ) {
			if ( abs( (float) $x['betrag'] - (float) $betrag ) < 0.005 ) {
				$out[ (int) $id ] = $x;
			}
		}
		return $out;
	}

	/**
	 * Rhythmus speichern. Hat er sich geändert, werden offene Beitragsrechnungen des laufenden
	 * (und schon begonnenen nächsten) Jahres durch neue im neuen Rhythmus ersetzt.
	 * Rückgabe: Anzahl neu ausgestellter Rechnungen.
	 */
	public static function rhythmus_setzen( $uid, $r ) {
		$r = isset( self::rhythmen()[ $r ] ) ? $r : 'jahr';
		if ( self::rhythmus( $uid ) === $r ) {
			update_user_meta( $uid, self::META_RHYTH, $r ); // «gewählt» merken
			return 0;
		}
		update_user_meta( $uid, self::META_RHYTH, $r );
		$jahr = (int) current_time( 'Y' );
		return self::rhythmus_umstellen( $uid, $jahr ) + self::rhythmus_umstellen( $uid, $jahr + 1 );
	}

	/**
	 * Offene Beitragsrechnungen ab der letzten bezahlten Rate ersetzen und im aktuellen Rhythmus neu ausstellen.
	 * Bezahlte Raten bleiben und werden angerechnet: Wer schon das 1. Semester bezahlt hat und auf Quartal
	 * wechselt, bekommt die nächste Rechnung erst für das 3. Quartal.
	 */
	public static function rhythmus_umstellen( $uid, $jahr ) {
		$u    = get_userdata( (int) $uid );
		$rows = $u ? self::beitrag_zeilen( $uid, $jahr ) : array();
		if ( ! $rows ) {
			return 0; // noch nichts ausgestellt: Die nächste Rechnung kommt ohnehin im neuen Rhythmus.
		}
		$bezahlt_bis = 0;
		foreach ( $rows as $x ) {
			if ( null === $x->von ) {
				return 0; // von Hand geänderte Bezeichnung: nichts automatisch anfassen
			}
			if ( $x->bezahlt_am ) {
				$bezahlt_bis = max( $bezahlt_bis, (int) $x->bis );
			}
		}
		$bleibt = array();
		$weg    = array();
		foreach ( $rows as $x ) {
			if ( ! $x->bezahlt_am && (int) $x->von > $bezahlt_bis ) {
				$weg[] = $x;
			} else {
				$bleibt[] = $x;
			}
		}
		if ( ! $weg ) {
			return 0;
		}
		$ab         = min( wp_list_pluck( $weg, 'von' ) );
		$frist_alt  = max( wp_list_pluck( $weg, 'faellig' ) );
		foreach ( $weg as $x ) {
			self::ersetzen( $x, $uid, $jahr );
		}
		self::stand_setzen( $uid, $jahr, $bleibt );
		$monat = (int) $jahr === (int) current_time( 'Y' ) ? max( $ab, (int) current_time( 'n' ) ) : $ab;
		self::beitrag_rate( $u, (int) $jahr, $monat );
		return self::neue_fristen( $uid, $jahr, wp_list_pluck( $rows, 'id' ), $frist_alt );
	}

	/** Neu ausgestellte Raten: Frist nie vor der alten und nie in der Vergangenheit. */
	private static function neue_fristen( $uid, $jahr, $alte_ids, $frist_alt ) {
		global $wpdb;
		$heute = current_time( 'Y-m-d' );
		$n     = 0;
		foreach ( self::beitrag_zeilen( $uid, $jahr ) as $x ) {
			if ( in_array( $x->id, $alte_ids, false ) || $x->bezahlt_am ) { // phpcs:ignore WordPress.PHP.StrictInArray
				continue;
			}
			$n++;
			$f = max( (string) $x->faellig, (string) $frist_alt );
			if ( $f < $heute ) {
				$f = gmdate( 'Y-m-d', strtotime( $heute . ' +30 days' ) );
			}
			if ( $f !== $x->faellig ) {
				$wpdb->update( HKL_Zahlungen::table(), array( 'faellig' => $f ), array( 'id' => (int) $x->id ) );
			}
		}
		return $n;
	}

	/**
	 * Zahlung für eine ersetzte Rechnung: Passt der Betrag zur alten Rechnung, gilt sie als bezahlt
	 * (sie kommt mit derselben Nummer zurück), und die neuen offenen Raten für diesen Zeitraum fallen weg.
	 * Passt der Betrag zu einer neuen offenen Rate, wird diese verbucht. Rückgabe: [status, posten_id, hinweis].
	 */
	public static function ersetzt_bezahlt( $id, $betrag, $datum ) {
		global $wpdb;
		$x = self::ersetzt( $id );
		if ( ! $x ) {
			return null;
		}
		$uid  = (int) $x['uid'];
		$jahr = (int) $x['jahr'];
		$u    = get_userdata( $uid );
		$rows = $u ? self::beitrag_zeilen( $uid, $jahr ) : array();
		$offen = array_values( array_filter( $rows, function ( $r ) { return ! $r->bezahlt_am; } ) );
		$nr    = 'Rechnung HKL' . (int) $id . ' (' . $x['bezeichnung'] . ')';
		if ( abs( (float) $x['betrag'] - (float) $betrag ) >= 0.005 ) {
			foreach ( $offen as $r ) {
				if ( abs( (float) $r->betrag - (float) $betrag ) < 0.005 ) {
					return array( 'verbucht', (int) $r->id, $nr . ' ersetzt, Betrag passt zur neuen Rechnung.' );
				}
			}
			return array( 'pruefen', $offen ? (int) $offen[0]->id : null, $nr . ' ersetzt. Betrag weicht ab: alte Rechnung ' . HKL_Zahlungen::chf( $x['betrag'] ) . '.' );
		}
		if ( ! $u ) {
			return array( 'pruefen', null, $nr . ' wurde ersetzt, Mitglied nicht gefunden.' );
		}
		foreach ( $rows as $r ) {
			if ( $r->bezahlt_am && null !== $r->von && (int) $r->von <= (int) $x['bis'] && (int) $r->bis >= (int) $x['von'] ) {
				return array( 'pruefen', null, $nr . ' ersetzt, Zeitraum schon bezahlt. Doppelzahlung?' );
			}
		}
		// Neue offene Raten ab Beginn der alten Rechnung zurücknehmen (ihre Nummern bleiben erkennbar).
		$bleibt = array();
		foreach ( $rows as $r ) {
			if ( ! $r->bezahlt_am && null !== $r->von && (int) $r->bis >= (int) $x['von'] ) {
				self::ersetzen( $r, $uid, $jahr );
			} else {
				$bleibt[] = $r;
			}
		}
		$wpdb->insert( // phpcs:ignore WordPress.DB
			HKL_Zahlungen::table(),
			array(
				'id'          => (int) $id,
				'email'       => strtolower( $u->user_email ),
				'bezeichnung' => $x['bezeichnung'],
				'betrag'      => $x['betrag'],
				'faellig'     => $x['faellig'],
				'bezahlt_am'  => $datum ? $datum : current_time( 'Y-m-d' ),
				'notiz'       => $x['notiz'],
				'referenz'    => (string) $x['referenz'],
				'updated_at'  => current_time( 'mysql' ),
			)
		);
		$alle = (array) get_option( self::OPT_ERSETZT, array() );
		unset( $alle[ (int) $id ] );
		update_option( self::OPT_ERSETZT, $alle, false );
		$zurueck       = (object) array( 'bis' => $x['bis'], 'betrag' => $x['betrag'] );
		$bleibt[]      = $zurueck;
		self::stand_setzen( $uid, $jahr, $bleibt );
		if ( $jahr <= (int) current_time( 'Y' ) ) {
			self::beitrag_rate( $u, $jahr ); // falls schon eine weitere Rate fällig ist
		}
		return array( 'verbucht', (int) $id, $nr . ' bezahlt (war ersetzt). Neue Raten für diesen Zeitraum entfallen.' );
	}

	/* ------------------------------------------------------------------ *
	 * Einnahmen und Ausgaben
	 * ------------------------------------------------------------------ */

	public static function kategorien() {
		return array(
			'einnahme' => array( 'Workshop', 'Spenden', 'Verkauf Material', 'Sponsoring', 'Beiträge Gemeinde / Verband', 'Zinsen' ),
			'ausgabe'  => array( 'Hallenmiete', 'Beschaffung Vereinsmaterial', 'Infrastruktur und Unterhalt Material', 'Workshop', 'Schulung', 'Unterhalt Website', 'Bankgebühren', 'Verbandsbeitrag', 'Versicherung', 'Vereinsanlass' ),
		);
	}

	public static function buchungen( $jahr ) {
		global $wpdb;
		$t = self::table();
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE datum BETWEEN %s AND %s ORDER BY datum ASC, id ASC", $jahr . '-01-01', $jahr . '-12-31' ) ); // phpcs:ignore WordPress.DB
	}

	public static function handle_buchung() {
		global $wpdb;
		if ( ! current_user_can( HKL_Zahlungen::CAP ) ) {
			wp_die( 'Keine Berechtigung.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'hkl_buchung' );
		$jahr = isset( $_POST['jahr'] ) ? (int) $_POST['jahr'] : (int) current_time( 'Y' );
		if ( ! empty( $_POST['loeschen'] ) ) {
			$wpdb->delete( self::table(), array( 'id' => (int) $_POST['loeschen'] ) ); // phpcs:ignore WordPress.DB
			self::zurueck( 'buchung_weg', $jahr );
		}
		$datum  = isset( $_POST['datum'] ) ? sanitize_text_field( wp_unslash( $_POST['datum'] ) ) : '';
		$art    = isset( $_POST['art'] ) && 'einnahme' === $_POST['art'] ? 'einnahme' : 'ausgabe';
		$kat    = isset( $_POST['kategorie'] ) ? sanitize_text_field( wp_unslash( $_POST['kategorie'] ) ) : '';
		$betrag = self::zahl( isset( $_POST['betrag'] ) ? wp_unslash( $_POST['betrag'] ) : '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$text   = isset( $_POST['beschreibung'] ) ? sanitize_text_field( wp_unslash( $_POST['beschreibung'] ) ) : '';
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $datum ) || null === $betrag || $betrag <= 0 || '' === $kat ) {
			self::zurueck( 'buchung_fehlt', $jahr );
		}
		$wpdb->insert( // phpcs:ignore WordPress.DB
			self::table(),
			array(
				'datum'        => $datum,
				'art'          => $art,
				'kategorie'    => mb_substr( $kat, 0, 100 ),
				'betrag'       => $betrag,
				'beschreibung' => mb_substr( $text, 0, 255 ),
				'erfasst_von'  => get_current_user_id(),
				'created_at'   => current_time( 'mysql' ),
			)
		);
		self::zurueck( 'buchung_ok', (int) substr( $datum, 0, 4 ) );
	}

	public static function handle_bilanz() {
		if ( ! current_user_can( HKL_Zahlungen::CAP ) ) {
			wp_die( 'Keine Berechtigung.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'hkl_bilanz' );
		$jahr = isset( $_POST['jahr'] ) ? (int) $_POST['jahr'] : 0;
		foreach ( array( 'konto' => self::OPT_KONTO, 'schulden' => self::OPT_SCHULD ) as $feld => $opt ) {
			foreach ( array( $jahr, $jahr - 1 ) as $j ) {
				$k = $feld . '_' . $j;
				if ( ! isset( $_POST[ $k ] ) ) {
					continue;
				}
				$werte = (array) get_option( $opt, array() );
				$v     = trim( sanitize_text_field( wp_unslash( $_POST[ $k ] ) ) );
				if ( '' === $v ) {
					unset( $werte[ $j ] );
				} elseif ( null !== self::zahl( $v ) ) {
					$werte[ $j ] = self::zahl( $v );
				}
				update_option( $opt, $werte, false );
			}
		}
		self::zurueck( 'bilanz_ok', $jahr, 'hkl-bilanz' );
	}

	private static function wert( $opt, $jahr ) {
		$w = (array) get_option( $opt, array() );
		return isset( $w[ $jahr ] ) ? (float) $w[ $jahr ] : null;
	}

	/** CSV der Buchungen eines Jahres (für Revision / Steuer). */
	public static function handle_export() {
		if ( ! current_user_can( HKL_Zahlungen::CAP ) ) {
			wp_die( 'Keine Berechtigung.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'hkl_buchungen_export' );
		$jahr = isset( $_GET['jahr'] ) ? (int) $_GET['jahr'] : (int) current_time( 'Y' );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="hkl-buchungen-' . $jahr . '.csv"' );
		$out = fopen( 'php://output', 'w' );
		fwrite( $out, "\xEF\xBB\xBF" );
		fputcsv( $out, array( 'Datum', 'Art', 'Kategorie', 'Betrag CHF', 'Beschreibung' ), ';' );
		foreach ( self::rechnung( $jahr )['zeilen'] as $z ) {
			fputcsv( $out, array( $z[0], 'einnahme' === $z[1] ? 'Einnahme' : 'Ausgabe', $z[2], number_format( $z[3], 2, '.', '' ), $z[4] ), ';' );
		}
		fclose( $out );
		exit;
	}

	/* ------------------------------------------------------------------ *
	 * Auswertung eines Jahres
	 * ------------------------------------------------------------------ */

	/** Ertrag und Aufwand nach Kategorien (Zahlungen von Mitgliedern nach Zahlungsdatum). */
	public static function rechnung( $jahr ) {
		global $wpdb;
		$t      = HKL_Zahlungen::table();
		$von    = $jahr . '-01-01';
		$bis    = $jahr . '-12-31';
		$ertrag = array();
		$aufw   = array();
		$zeilen = array();
		$bez    = $wpdb->get_results( $wpdb->prepare( "SELECT bezeichnung, betrag, bezahlt_am FROM {$t} WHERE bezahlt_am BETWEEN %s AND %s AND betrag > 0", $von, $bis ) ); // phpcs:ignore WordPress.DB
		foreach ( $bez as $r ) {
			$k            = preg_match( '/beitrag/i', $r->bezeichnung ) ? 'Mitgliederbeiträge' : 'Weitere Zahlungen von Mitgliedern (Material u.a.)';
			$ertrag[ $k ] = ( isset( $ertrag[ $k ] ) ? $ertrag[ $k ] : 0 ) + (float) $r->betrag;
		}
		$gut = (float) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(-betrag),0) FROM {$t} WHERE bezahlt_am BETWEEN %s AND %s AND betrag < 0", $von, $bis ) ); // phpcs:ignore WordPress.DB
		if ( $gut > 0 ) {
			$aufw['Gutschriften an Mitglieder'] = $gut;
		}
		foreach ( self::buchungen( $jahr ) as $b ) {
			if ( 'einnahme' === $b->art ) {
				$ertrag[ $b->kategorie ] = ( isset( $ertrag[ $b->kategorie ] ) ? $ertrag[ $b->kategorie ] : 0 ) + (float) $b->betrag;
			} else {
				$aufw[ $b->kategorie ] = ( isset( $aufw[ $b->kategorie ] ) ? $aufw[ $b->kategorie ] : 0 ) + (float) $b->betrag;
			}
			$zeilen[] = array( $b->datum, $b->art, $b->kategorie, (float) $b->betrag, $b->beschreibung, (int) $b->id );
		}
		// Mitgliederbeiträge zuerst, Rest alphabetisch.
		uksort(
			$ertrag,
			function ( $a, $b ) {
				return ( 'Mitgliederbeiträge' === $b ) - ( 'Mitgliederbeiträge' === $a ) ?: strcasecmp( $a, $b );
			}
		);
		ksort( $aufw, SORT_NATURAL | SORT_FLAG_CASE );
		$te = array_sum( $ertrag );
		$ta = array_sum( $aufw );
		// Offene Forderungen per 31.12. (Info): fällig bis Jahresende, damals nicht bezahlt.
		$offen = (float) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(betrag),0) FROM {$t} WHERE betrag > 0 AND faellig <= %s AND (bezahlt_am IS NULL OR bezahlt_am > %s)", $bis, $bis ) ); // phpcs:ignore WordPress.DB
		return array(
			'ertrag'   => $ertrag,
			'aufwand'  => $aufw,
			'total_e'  => $te,
			'total_a'  => $ta,
			'ergebnis' => $te - $ta,
			'offen'    => $offen,
			'zeilen'   => $zeilen,
			'konto'    => self::wert( self::OPT_KONTO, $jahr ),
			'konto_vj' => self::wert( self::OPT_KONTO, $jahr - 1 ),
			'schulden' => self::wert( self::OPT_SCHULD, $jahr ),
		);
	}

	/** Jahre, für die es Daten gibt (für die Auswahl). */
	public static function jahre() {
		global $wpdb;
		$t   = HKL_Zahlungen::table();
		$b   = self::table();
		$now = (int) current_time( 'Y' );
		$min = $now;
		foreach ( array( "SELECT MIN(faellig) FROM {$t}", "SELECT MIN(bezahlt_am) FROM {$t}", "SELECT MIN(datum) FROM {$b}" ) as $sql ) {
			$v = (string) $wpdb->get_var( $sql ); // phpcs:ignore WordPress.DB
			if ( preg_match( '/^(\d{4})/', $v, $m ) && (int) $m[1] > 2000 ) {
				$min = min( $min, (int) $m[1] );
			}
		}
		foreach ( array_keys( (array) get_option( self::OPT_KONTO, array() ) ) as $k ) {
			$min = min( $min, (int) $k + 1 );
		}
		return range( $now + 1, max( 2020, min( $min, $now - 1 ) ) );
	}

	/** Überfällige (noch offene) Rechnungen. */
	public static function ueberfaellig() {
		global $wpdb;
		$t = HKL_Zahlungen::table();
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE bezahlt_am IS NULL AND betrag > 0 AND faellig IS NOT NULL AND faellig < %s ORDER BY faellig ASC", current_time( 'Y-m-d' ) ) ); // phpcs:ignore WordPress.DB
	}

	/** Im gewählten Jahr bezahlt, aber nach dem Fälligkeitsdatum. */
	public static function verspaetet( $jahr ) {
		global $wpdb;
		$t = HKL_Zahlungen::table();
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE bezahlt_am BETWEEN %s AND %s AND faellig IS NOT NULL AND bezahlt_am > faellig AND betrag > 0 ORDER BY bezahlt_am DESC", $jahr . '-01-01', $jahr . '-12-31' ) ); // phpcs:ignore WordPress.DB
	}

	private static function d( $d ) {
		return $d ? wp_date( 'd.m.Y', strtotime( $d . ' 12:00' ) ) : '–';
	}

	/* ------------------------------------------------------------------ *
	 * Abschnitte auf der Seite «Mitglieder & Beiträge»
	 * ------------------------------------------------------------------ */

	public static function jahr_wahl( $jahr ) {
		$html = '<form method="get" id="hkl-jahr" style="display:inline-flex;align-items:center;gap:6px;margin:0">';
		foreach ( $_GET as $k => $v ) { // phpcs:ignore WordPress.Security.NonceVerification
			if ( ! in_array( $k, array( 'jahr', 'hkl_msg' ), true ) && is_string( $v ) ) {
				$html .= '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( wp_unslash( $v ) ) . '">';
			}
		}
		$html .= '<label style="font-weight:600;display:inline-flex;align-items:center;gap:6px">📅 Jahr <select name="jahr" onchange="this.form.submit()" style="font-weight:600">';
		foreach ( self::jahre() as $j ) {
			$html .= '<option value="' . (int) $j . '"' . selected( $jahr, $j, false ) . '>' . (int) $j . '</option>';
		}
		$html .= '</select></label><noscript><button>Anzeigen</button></noscript></form>';
		return $html;
	}

	public static function namen() {
		$n = array();
		foreach ( HKL_Verein::personen() as $u ) {
			$n[ strtolower( $u->user_email ) ] = $u;
		}
		return $n;
	}

	public static function abschnitt_ueberfaellig( $jahr ) {
		$namen = self::namen();
		$ueber = self::ueberfaellig();
		$spaet = self::verspaetet( $jahr );
		$summe = array_sum( wp_list_pluck( $ueber, 'betrag' ) );
		$heute = new DateTimeImmutable( current_time( 'Y-m-d' ) );
		$html  = '<h3 id="hkl-ueberfaellig" style="margin-top:0!important">⚠️ Überfällige Rechnungen' . ( $ueber ? ' <span class="badge" style="background:#fdecea">' . count( $ueber ) . ' · ' . esc_html( self::chf( $summe ) ) . '</span>' : '' ) . '</h3>';
		if ( ! $ueber ) {
			$html .= '<p class="ok">✅ Keine überfälligen Rechnungen.</p>';
		} else {
			$html .= '<table><thead><tr><th>Mitglied</th><th>Posten</th><th class="mob-weg">Fällig seit</th><th class="r">Betrag</th></tr></thead><tbody>';
			foreach ( $ueber as $r ) {
				$u     = isset( $namen[ $r->email ] ) ? $namen[ $r->email ] : null;
				$tage  = (int) ( new DateTimeImmutable( $r->faellig ) )->diff( $heute )->days;
				$html .= '<tr><td>' . ( $u ? '<a href="#hkl-m-' . (int) $u->ID . '" class="hkl-zu-m">' . esc_html( HKL_Verein::name( $u ) ) . '</a>' : esc_html( $r->email ) ) . '</td><td>' . esc_html( $r->bezeichnung ) . '</td><td class="mob-weg">' . esc_html( self::d( $r->faellig ) ) . ' <small class="offen">(' . (int) $tage . ' Tage)</small></td><td class="r offen">' . esc_html( self::chf( $r->betrag ) ) . '</td></tr>';
			}
			$html .= '</tbody></table>';
		}
		if ( $spaet ) {
			$html .= '<details class="aktion" style="display:block;margin-bottom:10px"><summary>⏱ ' . count( $spaet ) . ' Rechnungen wurden ' . (int) $jahr . ' zu spät bezahlt</summary><table><thead><tr><th>Mitglied</th><th>Posten</th><th>Fällig</th><th>Bezahlt</th><th class="r">Betrag</th></tr></thead><tbody>';
			foreach ( $spaet as $r ) {
				$u     = isset( $namen[ $r->email ] ) ? $namen[ $r->email ] : null;
				$tage  = (int) ( new DateTimeImmutable( $r->faellig ) )->diff( new DateTimeImmutable( $r->bezahlt_am ) )->days;
				$html .= '<tr><td>' . esc_html( $u ? HKL_Verein::name( $u ) : $r->email ) . '</td><td>' . esc_html( $r->bezeichnung ) . '</td><td>' . esc_html( self::d( $r->faellig ) ) . '</td><td>' . esc_html( self::d( $r->bezahlt_am ) ) . ' <small>(+' . (int) $tage . ' Tage)</small></td><td class="r">' . esc_html( self::chf( $r->betrag ) ) . '</td></tr>';
			}
			$html .= '</tbody></table></details>';
		}
		return $html;
	}

	public static function abschnitt_buchungen( $jahr ) {
		$r     = self::rechnung( $jahr );
		$kat   = self::kategorien();
		$liste = array_unique( array_merge( $kat['einnahme'], $kat['ausgabe'], wp_list_pluck( self::buchungen( $jahr - 1 ), 'kategorie' ) ) );
		sort( $liste, SORT_NATURAL | SORT_FLAG_CASE );
		$heute = current_time( 'Y' ) == $jahr ? current_time( 'Y-m-d' ) : $jahr . '-12-31'; // phpcs:ignore WordPress.PHP.StrictComparisons
		$html  = '<h3 id="hkl-kasse" style="margin-top:0!important">📒 Einnahmen und Ausgaben ' . (int) $jahr . '</h3>';
		$html .= '<p style="margin:0 0 6px"><span class="ok">Einnahmen ' . esc_html( self::chf( $r['total_e'] ) ) . '</span> · <span class="offen">Ausgaben ' . esc_html( self::chf( $r['total_a'] ) ) . '</span> · <strong>' . ( $r['ergebnis'] >= 0 ? 'Gewinn ' : 'Verlust ' ) . esc_html( self::chf( $r['ergebnis'] ) ) . '</strong></p>';
		$html .= '<p class="grau" style="margin:0 0 6px">Bezahlte Mitgliederbeiträge und andere Zahlungen von Mitgliedern werden automatisch als Einnahmen gezählt (nach Zahlungsdatum). Hier erfasst du alles andere.</p>';
		$html .= '<div class="box"><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="hkl_buchung"><input type="hidden" name="jahr" value="' . (int) $jahr . '">' . wp_nonce_field( 'hkl_buchung', '_wpnonce', true, false );
		$html .= '<div class="zeile"><label>Datum<input type="date" name="datum" required value="' . esc_attr( $heute ) . '"></label>';
		$html .= '<label>Art<select name="art"><option value="ausgabe">Ausgabe</option><option value="einnahme">Einnahme</option></select></label>';
		$html .= '<label>Kategorie<input name="kategorie" list="hkl-kat" required size="22" placeholder="z.B. Hallenmiete"></label>';
		$html .= '<label>Betrag CHF<input name="betrag" inputmode="decimal" size="8" required></label>';
		$html .= '<label>Beschreibung / Beleg<input name="beschreibung" size="24" placeholder="z.B. Rechnung Stadt Luzern Q1"></label><button>Erfassen</button></div></form>';
		$html .= '<datalist id="hkl-kat">';
		foreach ( $liste as $k ) {
			$html .= '<option value="' . esc_attr( $k ) . '">';
		}
		$html .= '</datalist></div>';
		if ( $r['zeilen'] ) {
			$html .= '<details class="aktion" style="display:block"><summary>' . count( $r['zeilen'] ) . ' Buchungen ' . (int) $jahr . ' anzeigen</summary><table><thead><tr><th>Datum</th><th>Kategorie</th><th class="mob-weg">Beschreibung</th><th class="r">Betrag</th><th></th></tr></thead><tbody>';
			foreach ( array_reverse( $r['zeilen'] ) as $z ) {
				$html .= '<tr><td>' . esc_html( self::d( $z[0] ) ) . '</td><td>' . esc_html( $z[2] ) . '</td><td class="mob-weg">' . esc_html( $z[4] ) . '</td><td class="r ' . ( 'einnahme' === $z[1] ? 'ok' : 'offen' ) . '">' . ( 'einnahme' === $z[1] ? '+' : '−' ) . ' ' . esc_html( self::chf( $z[3] ) ) . '</td>'
					. '<td><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" onsubmit="return confirm(\'Buchung löschen?\')"><input type="hidden" name="action" value="hkl_buchung"><input type="hidden" name="jahr" value="' . (int) $jahr . '"><input type="hidden" name="loeschen" value="' . (int) $z[5] . '">' . wp_nonce_field( 'hkl_buchung', '_wpnonce', true, false ) . '<button class="rot" title="Löschen">✕</button></form></td></tr>';
			}
			$html .= '</tbody></table></details>';
		}

		// Bilanz.
		$f     = function ( $v ) {
			return null === $v ? '' : number_format( (float) $v, 2, '.', '' );
		};
		$html .= '<h3 id="hkl-bilanz">🏦 Bilanz per 31.12.' . (int) $jahr . '</h3><div class="box"><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="hkl_bilanz"><input type="hidden" name="jahr" value="' . (int) $jahr . '">' . wp_nonce_field( 'hkl_bilanz', '_wpnonce', true, false );
		$html .= '<div class="zeile"><label>Vereinskonto per 31.12.' . (int) $jahr . ' CHF<input name="konto_' . (int) $jahr . '" inputmode="decimal" size="10" value="' . esc_attr( $f( $r['konto'] ) ) . '"></label>';
		$html .= '<label>Vereinskonto per 31.12.' . (int) ( $jahr - 1 ) . ' CHF<input name="konto_' . (int) ( $jahr - 1 ) . '" inputmode="decimal" size="10" value="' . esc_attr( $f( $r['konto_vj'] ) ) . '"></label>';
		$html .= '<label>Schulden per 31.12.' . (int) $jahr . ' CHF<input name="schulden_' . (int) $jahr . '" inputmode="decimal" size="8" value="' . esc_attr( $f( $r['schulden'] ) ) . '" placeholder="0"></label><button>Speichern</button></div></form>';
		if ( null !== $r['konto'] && null !== $r['konto_vj'] ) {
			$diff  = $r['konto'] - $r['konto_vj'];
			$abw   = round( $diff - $r['ergebnis'], 2 );
			$html .= '<p style="margin:8px 0 0" class="' . ( abs( $abw ) < 0.01 ? 'ok' : 'grau' ) . '">Kontoveränderung ' . esc_html( self::chf( $diff ) ) . ' · Ergebnis ' . esc_html( self::chf( $r['ergebnis'] ) ) . ( abs( $abw ) < 0.01 ? ' ✓ stimmt überein' : ' · Differenz ' . esc_html( self::chf( $abw ) ) . ' (z.B. fehlende Buchung oder Zahlung noch nicht als bezahlt markiert)' ) . '</p>';
		}
		$html .= '</div>';

		$bericht = add_query_arg( array( 'hkl_jahresbericht' => (int) $jahr, '_wpnonce' => wp_create_nonce( 'hkl_jahresbericht' ) ), home_url( '/' ) );
		$csv     = wp_nonce_url( admin_url( 'admin-post.php?action=hkl_buchungen_export&jahr=' . (int) $jahr ), 'hkl_buchungen_export' );
		$html   .= '<h3>📄 Jahresrechnung ' . (int) $jahr . '</h3><p><a class="knopf" href="' . esc_url( $bericht ) . '" target="_blank" rel="noopener">Jahresrechnung ' . (int) $jahr . ' öffnen (Drucken / PDF)</a> <a class="knopf" style="background:#e8e8e8!important;color:#1f1f1f!important" href="' . esc_url( $csv ) . '">Buchungen ' . (int) $jahr . ' (CSV)</a></p>';
		return $html;
	}

	/* ------------------------------------------------------------------ *
	 * Jahresrechnung (Druckansicht, für die Steuer)
	 * ------------------------------------------------------------------ */

	public static function jahresbericht() {
		if ( empty( $_GET['hkl_jahresbericht'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		if ( ! current_user_can( HKL_Zahlungen::CAP ) || ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_key( $_GET['_wpnonce'] ), 'hkl_jahresbericht' ) ) {
			status_header( 403 );
			exit( 'Nur für den Kassier.' );
		}
		add_filter( 'autoptimize_filter_noptimize', '__return_true' );
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}
		$jahr  = (int) $_GET['hkl_jahresbericht'];
		$r     = self::rechnung( $jahr );
		$verein = get_bloginfo( 'name' );
		$q     = HKL_QR::daten();
		$adr   = array( 'adresse' => trim( $q['strasse'] . "\n" . trim( $q['plz'] . ' ' . $q['ort'] ) ) );
		global $wpdb;
		$aktiv = 0;
		$soll  = 0;
		$ist   = 0;
		$tz    = HKL_Zahlungen::table();
		$rows  = array();
		foreach ( $wpdb->get_results( "SELECT * FROM {$tz}" ) as $row ) { // phpcs:ignore WordPress.DB
			$rows[ $row->email ][] = $row;
		}
		foreach ( HKL_Verein::personen() as $u ) {
			$aktiv += 'aktiv' === HKL_Verein::status_im_jahr( $u, $jahr ) ? 1 : 0;
			$b      = HKL_Verein::beitraege_jahr( $u, isset( $rows[ strtolower( $u->user_email ) ] ) ? $rows[ strtolower( $u->user_email ) ] : array(), $jahr );
			$soll  += $b[0];
			$ist   += $b[1];
		}
		$z = function ( $v ) {
			return null === $v ? '–' : number_format( (float) $v, 2, '.', "'" );
		};
		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		?><!DOCTYPE html>
<html lang="de-CH"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">
<title>Jahresrechnung <?php echo (int) $jahr; ?> – <?php echo esc_html( $verein ); ?></title>
<style>
body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Arial,sans-serif;color:#111;background:#eee;margin:0}
.blatt{background:#fff;max-width:760px;margin:20px auto;padding:40px 48px;box-shadow:0 1px 6px rgba(0,0,0,.2)}
h1{font-size:22px;margin:0 0 2px}h2{font-size:15px;margin:26px 0 6px;border-bottom:2px solid #111;padding-bottom:3px;text-transform:uppercase;letter-spacing:.04em}
.sub{color:#555;margin:0 0 18px;font-size:14px}
table{width:100%;border-collapse:collapse;font-size:14px}td{padding:5px 4px;border-bottom:1px solid #e3e3e3}td.r{text-align:right;white-space:nowrap;font-variant-numeric:tabular-nums}
tr.total td{font-weight:700;border-top:1px solid #111;border-bottom:0}
tr.ergebnis td{font-weight:700;font-size:16px;border-top:2px solid #111;border-bottom:3px double #111}
th{text-align:right;font-size:12px;color:#555;font-weight:600;padding:4px}th:first-child{text-align:left}
.info{font-size:12px;color:#555;margin-top:6px}
.unterschrift{display:flex;gap:40px;margin-top:56px;font-size:13px}.unterschrift div{flex:1;border-top:1px solid #111;padding-top:4px}
.leiste{max-width:760px;margin:16px auto 0;text-align:right}.leiste button{background:#1f1f1f;color:#fff;border:0;border-radius:6px;padding:9px 16px;font-size:15px;cursor:pointer}
@media print{body{background:#fff}.leiste{display:none}.blatt{box-shadow:none;margin:0;max-width:none;padding:0}@page{margin:18mm}}
</style></head><body>
<div class="leiste"><button onclick="window.print()">🖨 Drucken / als PDF speichern</button></div>
<div class="blatt">
<h1>Jahresrechnung <?php echo (int) $jahr; ?></h1>
<p class="sub"><?php echo esc_html( $verein ); ?><?php echo ! empty( $adr['adresse'] ) ? ' · ' . esc_html( preg_replace( '/\s*\n\s*/', ', ', (string) $adr['adresse'] ) ) : ''; ?> · Rechnungsjahr 01.01.–31.12.<?php echo (int) $jahr; ?> · alle Beträge in CHF</p>

<h2>Ertrag</h2>
<table><?php foreach ( $r['ertrag'] as $k => $v ) : ?><tr><td><?php echo esc_html( $k ); ?></td><td class="r"><?php echo esc_html( $z( $v ) ); ?></td></tr><?php endforeach; ?>
<?php if ( ! $r['ertrag'] ) : ?><tr><td>Keine Einnahmen erfasst</td><td class="r">0.00</td></tr><?php endif; ?>
<tr class="total"><td>Total Ertrag</td><td class="r"><?php echo esc_html( $z( $r['total_e'] ) ); ?></td></tr></table>

<h2>Aufwand</h2>
<table><?php foreach ( $r['aufwand'] as $k => $v ) : ?><tr><td><?php echo esc_html( $k ); ?></td><td class="r"><?php echo esc_html( $z( $v ) ); ?></td></tr><?php endforeach; ?>
<?php if ( ! $r['aufwand'] ) : ?><tr><td>Keine Ausgaben erfasst</td><td class="r">0.00</td></tr><?php endif; ?>
<tr class="total"><td>Total Aufwand</td><td class="r"><?php echo esc_html( $z( $r['total_a'] ) ); ?></td></tr></table>

<table style="margin-top:14px"><tr class="ergebnis"><td><?php echo $r['ergebnis'] >= 0 ? 'Jahresgewinn' : 'Jahresverlust'; ?></td><td class="r"><?php echo esc_html( $z( $r['ergebnis'] ) ); ?></td></tr></table>

<h2>Bilanz</h2>
<table><tr><th>Guthaben</th><th>per 31.12.<?php echo (int) $jahr; ?></th><th>per 31.12.<?php echo (int) ( $jahr - 1 ); ?></th></tr>
<tr><td>Vereinskonto</td><td class="r"><?php echo esc_html( $z( $r['konto'] ) ); ?></td><td class="r"><?php echo esc_html( $z( $r['konto_vj'] ) ); ?></td></tr>
<tr><th style="padding-top:12px">Schulden</th><th></th><th></th></tr>
<tr><td><?php echo $r['schulden'] ? 'Verbindlichkeiten' : 'keine'; ?></td><td class="r"><?php echo esc_html( $z( $r['schulden'] ? $r['schulden'] : 0 ) ); ?></td><td></td></tr>
<?php if ( null !== $r['konto'] ) : ?><tr class="total"><td>Vereinsvermögen per 31.12.<?php echo (int) $jahr; ?></td><td class="r"><?php echo esc_html( $z( $r['konto'] - (float) $r['schulden'] ) ); ?></td><td></td></tr><?php endif; ?>
</table>
<?php if ( null !== $r['konto'] && null !== $r['konto_vj'] && abs( ( $r['konto'] - $r['konto_vj'] ) - $r['ergebnis'] ) >= 0.01 ) : ?>
<p class="info">Hinweis: Die Kontoveränderung (<?php echo esc_html( $z( $r['konto'] - $r['konto_vj'] ) ); ?>) weicht vom Jahresergebnis ab (Differenz <?php echo esc_html( $z( ( $r['konto'] - $r['konto_vj'] ) - $r['ergebnis'] ) ); ?>).</p>
<?php endif; ?>

<h2>Zusatzangaben</h2>
<table><tr><td>Aktive Mitglieder <?php echo (int) $jahr; ?></td><td class="r"><?php echo (int) $aktiv; ?></td></tr>
<tr><td>Mitgliederbeiträge <?php echo (int) $jahr; ?> erwartet</td><td class="r"><?php echo esc_html( $z( $soll ) ); ?></td></tr>
<tr><td>Mitgliederbeiträge <?php echo (int) $jahr; ?> bezahlt (Stand heute)</td><td class="r"><?php echo esc_html( $z( $ist ) ); ?></td></tr>
<tr><td>Offene Forderungen gegenüber Mitgliedern per 31.12.<?php echo (int) $jahr; ?></td><td class="r"><?php echo esc_html( $z( $r['offen'] ) ); ?></td></tr></table>
<p class="info">Mitgliederbeiträge und Zahlungen von Mitgliedern sind nach Zahlungsdatum erfasst. Erstellt am <?php echo esc_html( wp_date( 'd.m.Y' ) ); ?>.</p>

<div class="unterschrift"><div>Ort, Datum</div><div>Kassier</div><div>Präsident/in</div></div>
</div></body></html>
		<?php
		exit;
	}
}
