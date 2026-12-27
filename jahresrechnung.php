<?php
/**
 * Jahresrechnung: Beitragsrechnungen fürs neue Jahr vorbereiten, prüfen, anpassen und
 * zu einem festgelegten Zeitpunkt (z. B. 1. Januar) automatisch per E-Mail verschicken.
 * Dazu die Vorschau, wann im Jahr wie viel der Beiträge erwartet wird.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class HKL_Jahresrechnung {

	const HOOK = 'hkl_jr_versand';
	const PRO_ANFRAGE = 20; // Mails pro Durchgang, damit der Server nicht in ein Zeitlimit läuft

	public static function init() {
		foreach ( array( 'anpassen', 'erzeugen', 'text', 'test', 'scharf', 'einzeln' ) as $a ) {
			add_action( 'admin_post_hkl_jr_' . $a, array( __CLASS__, 'handle_' . $a ) );
		}
		add_action( self::HOOK, array( __CLASS__, 'versand' ) );
		add_action( 'init', array( __CLASS__, 'faellig_pruefen' ), 40 );
	}

	/* ------------------------------------------------------------------ *
	 * Daten
	 * ------------------------------------------------------------------ */

	public static function opt( $jahr ) {
		$o = get_option( 'hkl_jr_' . (int) $jahr, array() );
		$o = is_array( $o ) ? $o : array();
		return array_merge(
			array(
				'betreff' => 'Mitgliederbeitrag {jahr} – Historische Kampfkunst Luzern',
				'text'    => "Hallo {vorname}\n\nEin neues Fechtjahr beginnt, vielen Dank, dass du dabei bist!\n\nDein Mitgliederbeitrag {jahr} beträgt {jahresbeitrag}. Du bezahlst {rhythmus}. Deine Rechnung:\n\n{rechnungen}\n\nNeu laufen Trainings, Zahlungen und Infos über unsere Website. Bitte melde dich zuerst mit deinem persönlichen Link an und ergänze deine Angaben:\n{anmeldelink}\n\nZahlen kannst du ganz einfach unter «Meine Zahlungen» mit TWINT oder der QR-Rechnung:\n{link}\n\nBei Fragen melde dich jederzeit beim Kassier.\n\nSportliche Grüsse\nHistorische Kampfkunst Luzern",
				'datum'   => (int) $jahr . '-01-01',
				'zeit'    => '08:00',
				'scharf'  => '',
				'von'     => '',
				'fertig'  => '',
				'anzahl'  => 0,
			),
			$o
		);
	}

	private static function opt_speichern( $jahr, $o ) {
		update_option( 'hkl_jr_' . (int) $jahr, $o, false );
	}

	public static function zeitpunkt( $o ) {
		$dt = DateTimeImmutable::createFromFormat( 'Y-m-d H:i', $o['datum'] . ' ' . $o['zeit'], wp_timezone() );
		return $dt ? $dt->getTimestamp() : 0;
	}

	public static function standard_jahr() {
		$j = (int) current_time( 'Y' );
		return (int) current_time( 'n' ) >= 7 ? $j + 1 : $j;
	}

	/** Rhythmus und ob das Mitglied ihn selbst gewählt hat. */
	public static function rhythmus_info( $uid ) {
		$roh = (string) get_user_meta( $uid, HKL_Kasse::META_RHYTH, true );
		return array( HKL_Kasse::rhythmus( $uid ), '' !== $roh );
	}

	public static function rhythmus_text( $r ) {
		return 'quartal' === $r ? 'vierteljährlich' : ( 'semester' === $r ? 'halbjährlich' : 'jährlich' );
	}

	/** Beitragsrechnungen eines Mitglieds für ein Jahr. */
	public static function rechnungen( $u, $jahr ) {
		global $wpdb;
		$t = HKL_Zahlungen::table();
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE email = %s AND ( bezeichnung = %s OR bezeichnung LIKE %s ) ORDER BY faellig ASC, id ASC", strtolower( $u->user_email ), 'Jahresbeitrag ' . (int) $jahr, $wpdb->esc_like( 'Mitgliederbeitrag ' . (int) $jahr . ',' ) . '%' ) ); // phpcs:ignore WordPress.DB
	}

	private static function ist_test( $r ) {
		return (bool) preg_match( '/test/i', $r->notiz . ' ' . $r->bezeichnung );
	}

	/** Alle Mitglieder, die im Jahr aktiv sind und einen Beitrag haben. */
	public static function mitglieder( $jahr ) {
		$out = array();
		foreach ( HKL_Verein::personen() as $u ) {
			if ( 'aktiv' !== HKL_Verein::status_im_jahr( $u, $jahr ) || ! is_email( $u->user_email ) ) {
				continue;
			}
			$ein = HKL_Verein::eintritt( $u->ID );
			if ( $ein && (int) substr( $ein, 0, 4 ) > (int) $jahr ) {
				continue;
			}
			$out[] = $u;
		}
		return $out;
	}

	/** Zeilen für die Übersicht. */
	public static function zeilen( $jahr ) {
		$z = array();
		foreach ( self::mitglieder( $jahr ) as $u ) {
			list( $betrag, $faellig, $hinweis ) = HKL_Verein::beitrag_fuer( $u->ID, $jahr );
			list( $rh, $gewaehlt )              = self::rhythmus_info( $u->ID );
			$rs                                 = self::rechnungen( $u, $jahr );
			$z[]                                = array(
				'u'        => $u,
				'betrag'   => (float) $betrag,
				'hinweis'  => $hinweis,
				'rh'       => $rh,
				'gewaehlt' => $gewaehlt,
				'rs'       => $rs,
				'test'     => (bool) array_filter( $rs, array( __CLASS__, 'ist_test' ) ),
				'mail'     => (string) get_user_meta( $u->ID, 'hkl_jr_' . (int) $jahr . '_mail', true ),
			);
		}
		return $z;
	}

	/** Erste Rechnung (je nach Rhythmus) für das Jahr anlegen. */
	public static function erzeugen( $u, $jahr ) {
		$rh = HKL_Kasse::rhythmus( $u->ID );
		$l  = 'quartal' === $rh ? 3 : ( 'semester' === $rh ? 6 : 12 );
		return HKL_Kasse::beitrag_rate( $u, (int) $jahr, $l );
	}

	/** Noch nicht bezahlte und nicht verschickte Beitragsrechnungen löschen und neu berechnen. */
	public static function neu_berechnen( $u, $jahr ) {
		global $wpdb;
		if ( get_user_meta( $u->ID, 'hkl_jr_' . (int) $jahr . '_mail', true ) ) {
			return false;
		}
		$rs = self::rechnungen( $u, $jahr );
		foreach ( $rs as $r ) {
			if ( HKL_Kasse::gesperrt_durch( $r ) ) {
				return false;
			}
		}
		$t = HKL_Zahlungen::table();
		foreach ( $rs as $r ) {
			$wpdb->delete( $t, array( 'id' => (int) $r->id ) );
		}
		foreach ( array( '', '_bis', '_summe' ) as $s ) {
			delete_user_meta( $u->ID, 'hkl_jb_' . (int) $jahr . $s );
		}
		return self::erzeugen( $u, $jahr );
	}

	/** Erwartete Beitragszahlungen pro Monat (1–12) gemäss Status, Beitrag und Rhythmus. */
	public static function erwartung( $jahr ) {
		$monate = array_fill( 1, 12, 0.0 );
		$anz    = array( 'jahr' => 0, 'semester' => 0, 'quartal' => 0, 'anteilig' => 0 );
		foreach ( self::mitglieder( $jahr ) as $u ) {
			list( $betrag ) = HKL_Verein::beitrag_fuer( $u->ID, $jahr );
			if ( $betrag <= 0 ) {
				continue;
			}
			$rh = HKL_Kasse::rhythmus( $u->ID );
			$anz[ $rh ]++;
			$l   = 'quartal' === $rh ? 3 : ( 'semester' === $rh ? 6 : 12 );
			$ein = HKL_Verein::eintritt( $u->ID );
			$ab  = ( $ein && (int) substr( $ein, 0, 4 ) === (int) $jahr ) ? (int) substr( $ein, 5, 2 ) : 1;
			$anz['anteilig'] += $ab > 1 ? 1 : 0;
			$starts = array();
			for ( $s = 1; $s <= 12; $s += $l ) {
				if ( $s + $l - 1 >= $ab ) {
					$starts[] = max( $s, $ab );
				}
			}
			foreach ( $starts as $s ) {
				$monate[ $s ] += $betrag / count( $starts );
			}
		}
		return array( $monate, $anz );
	}

	/* ------------------------------------------------------------------ *
	 * Mail
	 * ------------------------------------------------------------------ */

	/**
	 * Absätze (durch Leerzeilen getrennt), die $platzhalter enthalten, aus dem Text entfernen.
	 */
	private static function absatz_weg( $text, $platzhalter ) {
		$absaetze = preg_split( "/\n[ \t]*\n/", (string) $text );
		$absaetze = array_filter(
			$absaetze,
			function ( $a ) use ( $platzhalter ) {
				return false === strpos( $a, $platzhalter );
			}
		);
		return implode( "\n\n", $absaetze );
	}

	/**
	 * Für Mitglieder, die nichts bezahlen (Beitrag CHF 0): Sätze mit {rhythmus} und Absätze zum Bezahlen
	 * ({link}, {betrag}, {faellig}, {summe}, TWINT, QR-Rechnung, Raten) weglassen. So braucht es keinen zweiten Mailtext.
	 */
	public static function ohne_zahlung( $text ) {
		$absaetze = preg_split( "/\n[ \t]*\n/", (string) $text );
		$out      = array();
		foreach ( $absaetze as $a ) {
			if ( preg_match( '/\{(link|betrag|faellig|summe)\}|TWINT|QR-Rechnung|\bRaten\b|überweis|einzahl/iu', $a ) ) {
				continue;
			}
			$a = preg_replace( '/^[ \t]+/m', '', preg_replace( '/[^.!?\n]*\{rhythmus\}[^.!?\n]*[.!?]?/u', '', $a ) );
			if ( '' !== trim( $a ) ) {
				$out[] = rtrim( $a );
			}
		}
		return implode( "\n\n", $out );
	}

	/**
	 * Betreff und Text der Jahresrechnung für ein Mitglied.
	 *
	 * {anmeldelink}: persönlicher Link zum Anmeldebogen, nur für noch nicht aktivierte Konten. Bei aktivierten
	 * Konten fällt der ganze Absatz weg. Ein echter Link wird nur beim Versand erzeugt ($echt = true), weil jeder
	 * neue Link den vorherigen ungültig macht. Testmail und Vorschau zeigen nur einen Platzhalter.
	 */
	public static function mail_fuer( $u, $jahr, $o, $echt = false ) {
		$rs    = array_filter(
			self::rechnungen( $u, $jahr ),
			function ( $r ) {
				return ! $r->bezahlt_am || abs( (float) $r->betrag ) < 0.005; // Rechnung über CHF 0 gehört in die Mail
			}
		);
		$liste = '';
		$summe = 0;
		foreach ( $rs as $r ) {
			$null   = abs( (float) $r->betrag ) < 0.005;
			$liste .= '- ' . $r->bezeichnung . ': ' . HKL_Zahlungen::chf( $r->betrag ) . ( $null ? ', nichts zu bezahlen' : ( $r->faellig ? ', fällig ' . wp_date( 'd.m.Y', strtotime( $r->faellig . ' 12:00' ) ) : '' ) ) . "\n";
			$summe += (float) $r->betrag;
		}
		list( $betrag ) = HKL_Verein::beitrag_fuer( $u->ID, $jahr );
		$erste          = reset( $rs );
		$link           = '';
		$zid            = (int) get_option( 'hkl_seite_zahlungen' );
		if ( $zid ) {
			$link = get_permalink( $zid );
		}
		$text      = (string) $o['text'];
		$betreff   = (string) $o['betreff'];
		if ( $rs && $summe < 0.005 ) {
			$text = self::ohne_zahlung( $text );
		}
		$anmeldung = '';
		if ( false !== strpos( $text . $betreff, '{anmeldelink}' ) ) {
			$aktiv = ! class_exists( 'HKL_Einladungen' ) || get_user_meta( $u->ID, HKL_Einladungen::META_AKT, true );
			if ( $aktiv ) {
				$text = self::absatz_weg( $text, '{anmeldelink}' );
			} elseif ( $echt && $rs ) {
				$anmeldung = HKL_Einladungen::neuer_link( $u->ID );
			} else {
				$anmeldung = '[persönlicher Anmeldelink, wird erst beim Versand erzeugt]';
			}
		}
		$ersetzen = array(
			'{anmeldelink}'   => $anmeldung,
			'{abmeldelink}'   => class_exists( 'HKL_Austritt' ) ? HKL_Austritt::url( $u ) : '',
			'{vorname}'       => $u->first_name ? $u->first_name : HKL_Verein::name( $u ),
			'{name}'          => HKL_Verein::name( $u ),
			'{jahr}'          => (string) (int) $jahr,
			'{jahresbeitrag}' => HKL_Zahlungen::chf( $betrag ),
			'{betrag}'        => $erste ? HKL_Zahlungen::chf( $erste->betrag ) : '',
			'{faellig}'       => $erste && $erste->faellig ? wp_date( 'd.m.Y', strtotime( $erste->faellig . ' 12:00' ) ) : '',
			'{rhythmus}'      => self::rhythmus_text( HKL_Kasse::rhythmus( $u->ID ) ),
			'{rechnungen}'    => rtrim( $liste ),
			'{summe}'         => HKL_Zahlungen::chf( $summe ),
			'{link}'          => $link ? $link : home_url( '/' ),
		);
		return array( strtr( $betreff, $ersetzen ), strtr( $text, $ersetzen ), (bool) $rs );
	}

	/** Bei jedem Seitenaufruf: ist ein scharf gestellter Versand fällig? */
	public static function faellig_pruefen() {
		$plan = get_option( 'hkl_jr_plan', array() ); // [jahr => Zeitpunkt], nur solange scharf und nicht fertig
		foreach ( (array) $plan as $j => $ts ) {
			if ( (int) $ts <= time() ) {
				self::versand( (int) $j );
			}
		}
	}

	private static function plan( $jahr, $ts ) {
		$plan = (array) get_option( 'hkl_jr_plan', array() );
		if ( $ts ) {
			$plan[ (int) $jahr ] = (int) $ts;
		} else {
			unset( $plan[ (int) $jahr ] );
		}
		update_option( 'hkl_jr_plan', $plan, true );
	}

	public static function versand( $jahr = null ) {
		$jahr = $jahr ? (int) $jahr : (int) current_time( 'Y' );
		$o    = self::opt( $jahr );
		if ( empty( $o['scharf'] ) || ! empty( $o['fertig'] ) || self::zeitpunkt( $o ) > time() ) {
			return;
		}
		if ( get_transient( 'hkl_jr_lock' ) ) {
			return;
		}
		set_transient( 'hkl_jr_lock', 1, 120 );
		$n    = 0;
		$rest = 0;
		foreach ( self::mitglieder( $jahr ) as $u ) {
			if ( get_user_meta( $u->ID, 'hkl_jr_' . $jahr . '_mail', true ) ) {
				continue;
			}
			if ( $n >= self::PRO_ANFRAGE ) {
				$rest++;
				continue;
			}
			list( $betreff, $text, $hat ) = self::mail_fuer( $u, $jahr, $o, true );
			if ( ! $hat ) {
				continue; // keine offene Rechnung (z.B. schon bezahlt)
			}
			if ( wp_mail( $u->user_email, $betreff, $text ) ) {
				update_user_meta( $u->ID, 'hkl_jr_' . $jahr . '_mail', current_time( 'mysql' ) );
				$n++;
			} else {
				$rest++;
			}
		}
		$o['anzahl'] = (int) $o['anzahl'] + $n;
		if ( ! $rest ) {
			$o['fertig'] = current_time( 'mysql' );
			self::plan( $jahr, 0 );
		} elseif ( ! wp_next_scheduled( self::HOOK, array( $jahr ) ) ) {
			wp_schedule_single_event( time() + 120, self::HOOK, array( $jahr ) );
		}
		self::opt_speichern( $jahr, $o );
		delete_transient( 'hkl_jr_lock' );
	}

	/* ------------------------------------------------------------------ *
	 * Handler
	 * ------------------------------------------------------------------ */

	private static function pruefen( $nonce ) {
		if ( ! HKL_Verein::darf() ) {
			wp_die( 'Keine Berechtigung.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( $nonce );
		return isset( $_POST['jahr'] ) ? max( 2020, min( 2100, (int) $_POST['jahr'] ) ) : self::standard_jahr();
	}

	private static function zurueck( $msg, $jahr, $n = null ) {
		$url = wp_get_referer() ? wp_get_referer() : home_url( '/' );
		$url = remove_query_arg( array( 'hkl_msg', 'hkl_n', 'jr' ), strtok( $url, '#' ) );
		$arg = array( 'hkl_msg' => $msg, 'jahr' => (int) $jahr );
		if ( null !== $n ) {
			$arg['hkl_n'] = (int) $n;
		}
		wp_safe_redirect( add_query_arg( $arg, $url ) . '#hkl-jr' );
		exit;
	}

	private static function gesperrt( $o ) {
		return ! empty( $o['scharf'] ) || ! empty( $o['fertig'] );
	}

	public static function handle_anpassen() {
		$jahr = self::pruefen( 'hkl_jr_anpassen' );
		$p    = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification,WordPress.Security.ValidatedSanitizedInput
		$n    = 0;
		foreach ( self::mitglieder( $jahr ) as $u ) {
			$id = $u->ID;
			if ( ! isset( $p['proz'][ $id ] ) ) {
				continue;
			}
			$vorher = array( get_user_meta( $id, HKL_Verein::META_PROZENT, true ), get_user_meta( $id, HKL_Verein::META_BEITRAG, true ), HKL_Kasse::rhythmus( $id ) );
			$proz   = str_replace( array( '%', ',', ' ' ), array( '', '.', '' ), (string) $p['proz'][ $id ] );
			if ( is_numeric( $proz ) && (float) $proz > 0 && (float) $proz <= 100 ) {
				update_user_meta( $id, HKL_Verein::META_PROZENT, (string) (float) $proz );
			} else {
				delete_user_meta( $id, HKL_Verein::META_PROZENT );
			}
			delete_user_meta( $id, HKL_Verein::META_BEITRAG ); // nur noch Ermässigung in Prozent
			if ( isset( $p['notiz'][ $id ] ) ) {
				update_user_meta( $id, HKL_Verein::META_NOTIZ, sanitize_text_field( $p['notiz'][ $id ] ) );
			}
			$rh = isset( $p['rh'][ $id ] ) ? sanitize_key( $p['rh'][ $id ] ) : '';
			if ( isset( HKL_Kasse::rhythmen()[ $rh ] ) && $rh !== HKL_Kasse::rhythmus( $id ) ) {
				update_user_meta( $id, HKL_Kasse::META_RHYTH, $rh );
			}
			$nachher = array( get_user_meta( $id, HKL_Verein::META_PROZENT, true ), get_user_meta( $id, HKL_Verein::META_BEITRAG, true ), HKL_Kasse::rhythmus( $id ) );
			if ( $vorher != $nachher ) { // phpcs:ignore Universal.Operators.StrictComparisons
				$n++;
				if ( self::rechnungen( $u, $jahr ) ) {
					self::neu_berechnen( $u, $jahr ); // bereits erzeugte, noch nicht verschickte Rechnung nachführen
				}
			}
		}
		self::zurueck( 'jr_anpassen', $jahr, $n );
	}

	public static function handle_erzeugen() {
		$jahr = self::pruefen( 'hkl_jr_erzeugen' );
		$neu  = ! empty( $_POST['neu'] ); // phpcs:ignore WordPress.Security.NonceVerification
		$n    = 0;
		foreach ( self::mitglieder( $jahr ) as $u ) {
			if ( $neu ) {
				$n += self::neu_berechnen( $u, $jahr ) ? 1 : 0;
			} elseif ( ! self::rechnungen( $u, $jahr ) ) {
				$n += self::erzeugen( $u, $jahr ) ? 1 : 0;
			}
		}
		self::zurueck( 'jr_erzeugt', $jahr, $n );
	}

	public static function handle_text() {
		$jahr = self::pruefen( 'hkl_jr_text' );
		$o    = self::opt( $jahr );
		if ( self::gesperrt( $o ) ) {
			self::zurueck( 'jr_gesperrt', $jahr );
		}
		$o['betreff'] = isset( $_POST['betreff'] ) ? sanitize_text_field( wp_unslash( $_POST['betreff'] ) ) : $o['betreff']; // phpcs:ignore WordPress.Security.NonceVerification
		$o['text']    = isset( $_POST['text'] ) ? sanitize_textarea_field( wp_unslash( $_POST['text'] ) ) : $o['text']; // phpcs:ignore WordPress.Security.NonceVerification
		$d            = isset( $_POST['datum'] ) ? sanitize_text_field( wp_unslash( $_POST['datum'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$z            = isset( $_POST['zeit'] ) ? sanitize_text_field( wp_unslash( $_POST['zeit'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$o['datum']   = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d ) ? $d : $o['datum'];
		$o['zeit']    = preg_match( '/^\d{2}:\d{2}$/', $z ) ? $z : $o['zeit'];
		self::opt_speichern( $jahr, $o );
		self::zurueck( 'jr_text', $jahr );
	}

	public static function handle_test() {
		$jahr = self::pruefen( 'hkl_jr_test' );
		$uid  = isset( $_POST['user_id'] ) ? (int) $_POST['user_id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$u    = get_userdata( $uid );
		$ich  = wp_get_current_user();
		if ( ! $u || ! is_email( $ich->user_email ) ) {
			self::zurueck( 'jr_test_fehler', $jahr );
		}
		list( $betreff, $text ) = self::mail_fuer( $u, $jahr, self::opt( $jahr ) );
		$ok = wp_mail( $ich->user_email, '[TEST] ' . $betreff, "Testversand: So würde die Mail an " . HKL_Verein::name( $u ) . " aussehen.\n------------------------------------------------------------\n\n" . $text );
		self::zurueck( $ok ? 'jr_test' : 'jr_test_fehler', $jahr );
	}

	/** Echte Jahresrechnungs-Mail (mit echtem Anmeldelink) an ein einzelnes Mitglied, z. B. zum Testen oder für Nachzügler. */
	public static function handle_einzeln() {
		$jahr = self::pruefen( 'hkl_jr_einzeln' );
		$uid  = isset( $_POST['user_id'] ) ? (int) $_POST['user_id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$u    = get_userdata( $uid );
		if ( ! $u || empty( $_POST['bestaetigt'] ) || ! is_email( $u->user_email ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			self::zurueck( 'jr_einzeln_fehler', $jahr );
		}
		list( $betreff, $text, $hat ) = self::mail_fuer( $u, $jahr, self::opt( $jahr ), true );
		if ( ! $hat ) {
			self::zurueck( 'jr_einzeln_keine', $jahr );
		}
		$ok = wp_mail( $u->user_email, $betreff, $text );
		if ( $ok ) {
			update_user_meta( $u->ID, 'hkl_jr_' . (int) $jahr . '_mail', current_time( 'mysql' ) );
		}
		self::zurueck( $ok ? 'jr_einzeln' : 'jr_einzeln_fehler', $jahr );
	}

	public static function handle_scharf() {
		$jahr = self::pruefen( 'hkl_jr_scharf' );
		$o    = self::opt( $jahr );
		$was  = isset( $_POST['was'] ) ? sanitize_key( $_POST['was'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( 'aus' === $was ) {
			if ( empty( $o['fertig'] ) ) {
				$o['scharf'] = '';
				wp_clear_scheduled_hook( self::HOOK, array( $jahr ) );
				self::plan( $jahr, 0 );
				self::opt_speichern( $jahr, $o );
			}
			self::zurueck( 'jr_aus', $jahr );
		}
		if ( empty( $_POST['bestaetigt'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			self::zurueck( 'jr_bestaetigen', $jahr );
		}
		$z      = self::zeilen( $jahr );
		$fehlen = array_filter(
			$z,
			function ( $r ) {
				return ! $r['rs'] && $r['betrag'] > 0;
			}
		);
		$test   = array_filter(
			$z,
			function ( $r ) {
				return $r['test'];
			}
		);
		if ( $fehlen ) {
			self::zurueck( 'jr_fehlen', $jahr, count( $fehlen ) );
		}
		if ( $test ) {
			self::zurueck( 'jr_testrechnung', $jahr, count( $test ) );
		}
		$o['scharf'] = current_time( 'mysql' );
		$o['von']    = HKL_Verein::name( wp_get_current_user() );
		self::opt_speichern( $jahr, $o );
		wp_clear_scheduled_hook( self::HOOK, array( $jahr ) );
		wp_schedule_single_event( max( time() + 60, self::zeitpunkt( $o ) ), self::HOOK, array( $jahr ) );
		self::plan( $jahr, self::zeitpunkt( $o ) );
		self::zurueck( 'jr_scharf', $jahr );
	}

	/* ------------------------------------------------------------------ *
	 * Darstellung
	 * ------------------------------------------------------------------ */

	public static function meldungen() {
		return array(
			'jr_anpassen'     => array( 'Anpassungen gespeichert (%d geändert). Bereits erzeugte, noch nicht verschickte Rechnungen wurden nachgeführt.', true ),
			'jr_erzeugt'      => array( '%d Rechnungen erzeugt. Die Mitglieder sehen sie ab sofort unter «Meine Zahlungen».', true ),
			'jr_text'         => array( 'Text und Versandzeitpunkt gespeichert.', true ),
			'jr_test'         => array( 'Testmail an deine eigene Adresse verschickt.', true ),
			'jr_test_fehler'  => array( 'Die Testmail konnte nicht verschickt werden. Ist der Mailversand (z. B. WP Mail SMTP mit Gmail) eingerichtet?', false ),
			'jr_einzeln'        => array( 'Jahresrechnungs-Mail mit echtem Anmeldelink an das Mitglied verschickt.', true ),
			'jr_einzeln_fehler' => array( 'Die Mail wurde nicht verschickt. Häkchen gesetzt und Mailversand eingerichtet?', false ),
			'jr_einzeln_keine'  => array( 'Das Mitglied hat für dieses Jahr keine Rechnung. Zuerst die Rechnung erzeugen.', false ),
			'jr_scharf'       => array( 'Scharf gestellt: Die Mails werden zum gewählten Zeitpunkt automatisch verschickt.', true ),
			'jr_aus'          => array( 'Versand gestoppt. Es wird nichts verschickt, bis du wieder scharf stellst.', true ),
			'jr_bestaetigen'  => array( 'Bitte zuerst bestätigen, dass Rechnungen und Text geprüft sind.', false ),
			'jr_fehlen'       => array( 'Noch nicht scharf: Bei %d Mitgliedern fehlt die Rechnung. Bitte zuerst «Fehlende Rechnungen erzeugen».', false ),
			'jr_testrechnung' => array( 'Noch nicht scharf: %d Mitglieder haben noch eine Testrechnung. Bitte diese zuerst löschen oder «Alle neu berechnen».', false ),
			'jr_gesperrt'     => array( 'Der Versand ist scharf gestellt. Zum Ändern zuerst «Versand stoppen».', false ),
		);
	}

	private static function form( $action, $jahr, $extra = '' ) {
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . $extra . '><input type="hidden" name="action" value="hkl_jr_' . esc_attr( $action ) . '"><input type="hidden" name="jahr" value="' . (int) $jahr . '">' . wp_nonce_field( 'hkl_jr_' . $action, '_wpnonce', true, false );
	}

	/** Diagramm: Wann im Jahr wie viel Prozent der Beiträge erwartet werden. */
	public static function diagramm( $jahr ) {
		list( $monate, $anz ) = self::erwartung( $jahr );
		$total = array_sum( $monate );
		if ( $total <= 0 ) {
			return '';
		}
		$kurz = array( 1 => 'Jan', 'Feb', 'Mär', 'Apr', 'Mai', 'Jun', 'Jul', 'Aug', 'Sep', 'Okt', 'Nov', 'Dez' );
		$max  = max( $monate );
		$html = '<div class="karte hkl-erw"><span class="t">Erwartete Beitragszahlungen ' . (int) $jahr . ' nach Monat</span>'
			. '<small>Total ' . esc_html( HKL_Zahlungen::chf( $total ) ) . ' · ' . (int) $anz['jahr'] . ' jährlich, ' . (int) $anz['semester'] . ' halbjährlich, ' . (int) $anz['quartal'] . ' vierteljährlich' . ( $anz['anteilig'] ? ' · ' . (int) $anz['anteilig'] . ' mit Eintritt unter dem Jahr (anteilig ab Eintrittsmonat)' : '' ) . ' · passt sich laufend an Status und Zahlungsrhythmus an</small>'
			. '<div class="erw-bars" role="img" aria-label="' . esc_attr( 'Erwartete Beitragszahlungen pro Monat in Prozent' ) . '">';
		$kum  = 0;
		foreach ( $monate as $m => $v ) {
			$p     = $v / $total * 100;
			$kum  += $p;
			$h     = $max > 0 ? max( $v > 0 ? 3 : 0, round( $v / $max * 100 ) ) : 0;
			$html .= '<div class="erw-m" title="' . esc_attr( $kurz[ $m ] . ': ' . HKL_Zahlungen::chf( $v ) . ' (' . round( $p ) . '%), bis dahin ' . round( $kum ) . '%' ) . '"><span class="erw-p">' . ( $v > 0 ? round( $p ) . '%' : '' ) . '</span><span class="erw-b"><i style="height:' . (int) $h . '%"></i></span><span class="erw-l">' . esc_html( $kurz[ $m ] ) . '</span><span class="erw-f">' . ( $v > 0 ? esc_html( self::fr_kurz( $v ) ) : '–' ) . '</span></div>';
		}
		return $html . '</div><small class="grau">Beträge in CHF</small></div>';
	}

	/** Kurzer Frankenwert für das Diagramm, z.B. 1'200 oder 67.50. */
	public static function fr_kurz( $v ) {
		$v = round( (float) $v, 2 );
		return abs( $v - round( $v ) ) < 0.005 ? number_format( $v, 0, '.', "'" ) : number_format( $v, 2, '.', "'" );
	}

	public static function css() {
		return '.hkl-vs .hkl-erw .t{display:block;font-size:12px;color:#666!important;text-transform:uppercase;letter-spacing:.04em;font-weight:600}.hkl-vs .hkl-erw small{display:block}.hkl-vs .hkl-erw .erw-bars{display:grid;grid-template-columns:repeat(12,1fr);gap:4px;align-items:end;margin-top:10px}'
			. '.hkl-vs .erw-m{display:flex;flex-direction:column;align-items:center;gap:2px;font-size:11px}'
			. '.hkl-vs .erw-b{display:flex;align-items:flex-end;width:100%;height:90px;background:#f3f5f7;border-radius:4px}'
			. '.hkl-vs .erw-b i{display:block;width:100%;background:#1565c0;border-radius:4px 4px 0 0}'
			. '.hkl-vs .erw-p{font-weight:700;min-height:1.2em}.hkl-vs .erw-l{color:#666!important}.hkl-vs .erw-f{font-size:10px;color:#1565c0!important;font-weight:600;white-space:nowrap}@media(max-width:600px){.hkl-vs .erw-f{font-size:8px;letter-spacing:-.02em}}'
			. '.hkl-vs .jr-tab td input{width:72px}.hkl-vs .jr-tab td select{max-width:130px}.hkl-vs .jr-tab td{vertical-align:middle}'
			. '.hkl-vs .jr-schritt{display:flex;gap:10px;align-items:flex-start}.hkl-vs .jr-nr{flex:none;width:26px;height:26px;border-radius:50%;background:#1565c0;color:#fff!important;display:flex;align-items:center;justify-content:center;font-weight:700}'
			. '.hkl-vs .jr-ampel{display:inline-block;padding:3px 10px;border-radius:12px;font-weight:600;font-size:13px}.hkl-vs .jr-ampel.gut{background:#e8f5e9;color:#2e7d32!important}.hkl-vs .jr-ampel.warn{background:#fff3cd;color:#8a6100!important}.hkl-vs .jr-ampel.scharf{background:#2e7d32;color:#fff!important}'
			. '.hkl-vs textarea.jr-text{width:100%;min-height:220px;font-family:inherit}';
	}

	/** Reiter «Jahresrechnung» in Mitglieder & Beiträge. */
	public static function abschnitt( $jahr ) {
		$jahr = (int) $jahr;
		$o    = self::opt( $jahr );
		$z    = self::zeilen( $jahr );
		$lock = self::gesperrt( $o );
		$mit  = count( array_filter( $z, function ( $r ) { return $r['rs']; } ) );
		$soll = count( array_filter( $z, function ( $r ) { return $r['betrag'] > 0; } ) );
		$test = count( array_filter( $z, function ( $r ) { return $r['test']; } ) );
		$gesendet = count( array_filter( $z, function ( $r ) { return '' !== $r['mail']; } ) );
		$ts   = self::zeitpunkt( $o );

		$html  = '<div id="hkl-jr">';
		$html .= '<h3 style="margin:0 0 8px!important">🧾 Jahresrechnung ' . (int) $jahr . ' <small class="grau" style="font-weight:400">(Jahr oben auf der Seite wählen)</small></h3>';

		// Status.
		if ( $o['fertig'] ) {
			$html .= '<p><span class="jr-ampel scharf">✓ Verschickt</span> ' . (int) $o['anzahl'] . ' Mails, abgeschlossen am ' . esc_html( wp_date( 'd.m.Y H:i', strtotime( $o['fertig'] ) ) ) . '.</p>';
		} elseif ( $o['scharf'] ) {
			$html .= '<p><span class="jr-ampel scharf">🔒 Scharf gestellt</span> Versand am <strong>' . esc_html( wp_date( 'd.m.Y \u\m H:i', $ts ) ) . ' Uhr</strong> an ' . (int) ( $mit - $gesendet ) . ' Mitglieder' . ( $gesendet ? ' (' . (int) $gesendet . ' bereits verschickt)' : '' ) . '. Scharf gestellt von ' . esc_html( $o['von'] ) . ' am ' . esc_html( wp_date( 'd.m.Y H:i', strtotime( $o['scharf'] ) ) ) . '.</p>';
		} else {
			$bereit = $mit >= $soll && ! $test;
			$html  .= '<p><span class="jr-ampel ' . ( $bereit ? 'gut' : 'warn' ) . '">' . ( $bereit ? '✓ Rechnungen bei allen eingetragen' : '⏳ Rechnungen bei ' . (int) $mit . ' von ' . (int) $soll . ' eingetragen' ) . '</span>' . ( $test ? ' <span class="jr-ampel warn">⚠️ ' . (int) $test . ' Testrechnung(en) vorhanden</span>' : '' ) . ' <small>Noch nicht scharf gestellt: Es wird nichts verschickt.</small></p>';
		}

		// Schritt 1: Übersicht und Anpassungen.
		$html .= '<div class="jr-schritt"><span class="jr-nr">1</span><div style="flex:1;min-width:0"><strong>Mitglieder, Beiträge und Zahlungsart prüfen</strong><br><small>Die Ermässigung in Prozent ändert den Jahresbeitrag. Zahlungsart «nicht gewählt» heisst: Das Mitglied hat unter «Meine Zahlungen» noch nichts angegeben, es gilt jährlich.</small>';
		$html .= self::form( 'anpassen', $jahr ) . '<div class="tabelle"><table class="jr-tab"><thead><tr><th>Mitglied</th><th>Zahlungsart</th><th>Ermässigung %</th><th>Grund</th><th class="r">Jahresbeitrag</th><th>Rechnung ' . (int) $jahr . '</th></tr></thead><tbody>';
		foreach ( $z as $r ) {
			$u     = $r['u'];
			$proz  = (float) get_user_meta( $u->ID, HKL_Verein::META_PROZENT, true );
			$html .= '<tr><td><strong>' . esc_html( HKL_Verein::name( $u ) ) . '</strong>' . ( $r['hinweis'] ? '<br><small>' . esc_html( $r['hinweis'] ) . '</small>' : '' ) . '</td>';
			$html .= '<td><select name="rh[' . (int) $u->ID . ']"' . disabled( $lock, true, false ) . '>';
			foreach ( array( 'jahr' => 'jährlich', 'semester' => 'halbjährlich', 'quartal' => 'vierteljährlich' ) as $k => $l ) {
				$html .= '<option value="' . esc_attr( $k ) . '"' . selected( $r['rh'], $k, false ) . '>' . esc_html( $l ) . '</option>';
			}
			$html .= '</select>' . ( $r['gewaehlt'] ? '<br><small class="ok">vom Mitglied gewählt</small>' : '<br><small class="grau">nicht gewählt</small>' ) . '</td>';
			$html .= '<td><input name="proz[' . (int) $u->ID . ']" inputmode="decimal" value="' . esc_attr( $proz > 0 ? HKL_Verein::prozent_text( $proz ) : '' ) . '" placeholder="–"' . disabled( $lock, true, false ) . '></td>';
			$html .= '<td><input name="notiz[' . (int) $u->ID . ']" style="width:120px" value="' . esc_attr( get_user_meta( $u->ID, HKL_Verein::META_NOTIZ, true ) ) . '" placeholder="z.B. Student"' . disabled( $lock, true, false ) . '></td>';
			$html .= '<td class="r">' . esc_html( HKL_Zahlungen::chf( $r['betrag'] ) ) . '</td><td>';
			if ( $r['rs'] ) {
				foreach ( $r['rs'] as $x ) {
					$html .= '<div>' . ( $x->bezahlt_am ? '✅' : '🧾' ) . ' ' . esc_html( HKL_Zahlungen::chf( $x->betrag ) ) . ' <small>' . esc_html( preg_replace( '/^(Jahresbeitrag|Mitgliederbeitrag) \d{4},? ?/', '', $x->bezeichnung ) ) . '</small>' . ( self::ist_test( $x ) ? ' <small class="offen">Testrechnung</small>' : '' ) . '</div>';
				}
				$html .= $r['mail'] ? '<small class="ok">✉️ verschickt ' . esc_html( wp_date( 'd.m. H:i', strtotime( $r['mail'] ) ) ) . '</small>' : '';
			} else {
				$html .= $r['betrag'] > 0 ? '<span class="offen">fehlt</span>' : '<small class="grau">Beitrag 0</small>';
			}
			$html .= '</td></tr>';
		}
		if ( ! $z ) {
			$html .= '<tr><td colspan="6" class="grau">Keine aktiven Mitglieder in ' . (int) $jahr . '.</td></tr>';
		}
		$html .= '</tbody></table></div>' . ( $lock ? '' : '<button>Anpassungen speichern</button>' ) . '</form></div></div>';

		// Schritt 2: Rechnungen erzeugen.
		$html .= '<div class="jr-schritt" style="margin-top:18px"><span class="jr-nr">2</span><div><strong>Rechnungen in den Zahlungen der Mitglieder erzeugen</strong><br><small>Erzeugt die erste Rechnung je nach Zahlungsart (ganzes Jahr, 1. Semester oder 1. Quartal). Die weiteren Raten folgen automatisch zu Beginn des jeweiligen Halbjahres oder Quartals.</small>';
		if ( ! $lock ) {
			$html .= '<div class="zeile">' . self::form( 'erzeugen', $jahr ) . '<button class="gruen">Fehlende Rechnungen erzeugen (' . (int) max( 0, $soll - $mit ) . ')</button></form> '
				. self::form( 'erzeugen', $jahr, ' onsubmit="return confirm(\'Alle noch nicht bezahlten und nicht verschickten Beitragsrechnungen ' . (int) $jahr . ' löschen und neu berechnen?\')"' ) . '<input type="hidden" name="neu" value="1"><button class="hell">Alle neu berechnen</button></form></div>';
		}
		$html .= '</div></div>';

		// Schritt 3: Text und Datum.
		$html .= '<div class="jr-schritt" style="margin-top:18px"><span class="jr-nr">3</span><div style="flex:1;min-width:0"><strong>Text und Versandzeitpunkt</strong><br><small>Platzhalter: {vorname} {name} {jahr} {jahresbeitrag} {betrag} {faellig} {rhythmus} {rechnungen} {summe} {link} {anmeldelink} {abmeldelink}</small><br><small>{anmeldelink} = persönlicher Link zum Anmeldebogen. Bei Mitgliedern mit aktiviertem Konto fällt der ganze Absatz damit weg. Testmail zeigt nur einen Platzhalter, damit kein Link verbraucht wird.</small><br><small>{abmeldelink} = persönlicher Link zum Austritt. Er öffnet eine Bestätigungsseite, erst dort wird das Konto gelöscht. Unbezahlte Beitragsrechnungen dieses und des kommenden Jahres werden storniert, bezahlte Posten bleiben, der Kassier erhält eine Mail.</small><br><small>Mitglieder mit Beitrag CHF 0 (z. B. Ehrenmitglieder) erhalten dieselbe Mail ohne Zahlungsteil: Sätze mit {rhythmus} und Absätze mit {link}, {betrag}, {faellig}, {summe}, TWINT, QR-Rechnung oder Raten fallen weg.</small>';
		$html .= self::form( 'text', $jahr ) . '<div class="zeile"><label style="flex:1">Betreff<input name="betreff" value="' . esc_attr( $o['betreff'] ) . '" style="width:100%"' . disabled( $lock, true, false ) . '></label><label>Versand am<input type="date" name="datum" value="' . esc_attr( $o['datum'] ) . '"' . disabled( $lock, true, false ) . '></label><label>um<input type="time" name="zeit" value="' . esc_attr( $o['zeit'] ) . '"' . disabled( $lock, true, false ) . '></label></div>';
		$html .= '<textarea class="jr-text" name="text"' . disabled( $lock, true, false ) . '>' . esc_textarea( $o['text'] ) . '</textarea>';
		$html .= $lock ? '</form>' : '<div class="zeile"><button>Text speichern</button></div></form>';
		if ( $z ) {
			$html .= self::form( 'test', $jahr ) . '<div class="zeile"><label>Testmail an mich, so wie sie bei<select name="user_id">';
			foreach ( $z as $r ) {
				$html .= '<option value="' . (int) $r['u']->ID . '">' . esc_html( HKL_Verein::name( $r['u'] ) ) . '</option>';
			}
			$html .= '</select></label><button class="hell">✉️ Testmail an ' . esc_html( wp_get_current_user()->user_email ) . '</button></div></form>';
			$html .= self::form( 'einzeln', $jahr ) . '<div class="zeile"><label>Echte Mail an ein einzelnes Mitglied (mit echtem Anmeldelink)<select name="user_id">';
			foreach ( $z as $r ) {
				if ( $r['rs'] ) {
					$html .= '<option value="' . (int) $r['u']->ID . '">' . esc_html( HKL_Verein::name( $r['u'] ) . ( $r['mail'] ? ' (schon verschickt)' : '' ) ) . '</option>';
				}
			}
			$html .= '</select></label><label style="flex-direction:row;gap:6px;font-size:14px;align-items:center"><input type="checkbox" name="bestaetigt" value="1" required> wirklich an dieses Mitglied senden</label><button class="hell">✉️ Jetzt senden</button></div></form>';
		}
		$html .= '</div></div>';

		// Schritt 4: Scharf stellen.
		$html .= '<div class="jr-schritt" style="margin-top:18px"><span class="jr-nr">4</span><div><strong>Scharf stellen</strong><br><small>Erst wenn scharf gestellt ist, gehen die Mails am ' . esc_html( $ts ? wp_date( 'd.m.Y \u\m H:i', $ts ) : '–' ) . ' Uhr automatisch an alle aktiven Mitglieder mit offener Beitragsrechnung. Der Versand läuft über den Mailversand der Website (mit WP Mail SMTP über euren Gmail-Account). Er startet beim ersten Seitenaufruf nach diesem Zeitpunkt.</small>';
		if ( $o['fertig'] ) {
			$html .= '<p class="ok">Abgeschlossen.</p>';
		} elseif ( $o['scharf'] ) {
			$html .= self::form( 'scharf', $jahr, ' onsubmit="return confirm(\'Versand stoppen?\')"' ) . '<input type="hidden" name="was" value="aus"><div class="zeile"><button class="rot">Versand stoppen</button></div></form>';
		} else {
			$html .= self::form( 'scharf', $jahr ) . '<input type="hidden" name="was" value="an"><div class="zeile"><label style="flex-direction:row;gap:6px;font-size:14px;align-items:center"><input type="checkbox" name="bestaetigt" value="1" required> Rechnungen, Text und Datum sind geprüft</label><button class="gruen">🔒 Scharf stellen</button></div></form>';
		}
		$html .= '</div></div></div>';
		return $html;
	}
}
