<?php
/**
 * Mitglieder & Beiträge ohne jährliche Handarbeit:
 * - Jahresbeiträge entstehen automatisch (1. Januar bzw. beim Eintritt, anteilig).
 * - Der Vorstand sieht unter [hkl_vorstand] alle Mitglieder mit offenen Beträgen,
 *   setzt Ermässigungen, erfasst Bestellungen und markiert Zahlungen per Klick.
 * - CSV-Export für «Finanzen» / Revision.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class HKL_Verein {

	const META_STATUS   = 'hkl_status';       // aktiv | pausiert | ausgetreten | '' (kein Mitglied)
	const META_BEITRAG  = 'hkl_beitrag';      // individueller Jahresbeitrag (leer = Standard)
	const META_NOTIZ    = 'hkl_beitrag_notiz';
	const META_PROZENT  = 'hkl_beitrag_prozent'; // Ermässigung in Prozent
	const META_EINTRITT = 'hkl_eintritt';     // Y-m-d
	const OPT_STD       = 'hkl_beitrag_std';
	const OPT_FAELLIG   = 'hkl_beitrag_faellig'; // MM-DD
	const OPT_PRORATA   = 'hkl_beitrag_prorata';
	const OPT_AB        = 'hkl_beitrag_ab_jahr';
	const OPT_LAUF      = 'hkl_beitrag_letzter_lauf';

	private static $warteschlange = array();

	public static function init() {
		add_shortcode( 'hkl_vorstand', array( __CLASS__, 'shortcode' ) );
		add_action( 'init', array( __CLASS__, 'taeglich' ), 30 );
		add_action( 'user_register', array( __CLASS__, 'vormerken' ) );
		add_action( 'set_user_role', array( __CLASS__, 'vormerken' ) );
		add_action( 'shutdown', array( __CLASS__, 'warteschlange_abarbeiten' ) );
		add_action( 'profile_update', array( __CLASS__, 'email_geaendert' ), 10, 2 );
		foreach ( array( 'posten', 'mitglied', 'neu', 'einstellungen', 'export' ) as $a ) {
			add_action( 'admin_post_hkl_v_' . $a, array( __CLASS__, 'handle_' . $a ) );
		}
		add_action( 'show_user_profile', array( __CLASS__, 'profil' ), 5 );
		add_action( 'edit_user_profile', array( __CLASS__, 'profil' ), 5 );
	}

	public static function install() {
		if ( false === get_option( self::OPT_STD ) ) {
			update_option( self::OPT_STD, '360' );
		}
		if ( false === get_option( self::OPT_FAELLIG ) ) {
			update_option( self::OPT_FAELLIG, '01-31' );
		}
		if ( false === get_option( self::OPT_PRORATA ) ) {
			update_option( self::OPT_PRORATA, '1' );
		}
		if ( false === get_option( self::OPT_AB ) ) {
			// Das laufende Jahr wird aus «Finanzen» übernommen, die Automatik startet mit dem nächsten.
			update_option( self::OPT_AB, (string) ( (int) current_time( 'Y' ) + 1 ) );
		}
		// Seite «Mitglieder & Beiträge» (nur Vorstand).
		$id = (int) get_option( 'hkl_seite_vorstand' );
		if ( ! $id || 'page' !== get_post_type( $id ) || 'trash' === get_post_status( $id ) ) {
			global $wpdb;
			$id = (int) $wpdb->get_var( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'page' AND post_status IN ('publish','private','draft') AND post_content LIKE '%[hkl_vorstand%' ORDER BY ID ASC LIMIT 1" ); // phpcs:ignore WordPress.DB
			if ( ! $id ) {
				$id = (int) wp_insert_post(
					array(
						'post_type'    => 'page',
						'post_status'  => 'publish',
						'post_title'   => 'Mitglieder & Beiträge',
						'post_name'    => 'mitgliederverwaltung',
						'post_content' => '<!-- wp:shortcode -->[hkl_vorstand]<!-- /wp:shortcode -->',
					)
				);
			}
			if ( $id ) {
				update_option( 'hkl_seite_vorstand', $id );
			}
		}
		if ( $id ) {
			update_post_meta( $id, HKL_Bereich::META_PRIVAT, '1' );
			update_post_meta( $id, '_hkl_versteckt', '1' );
		}
	}

	public static function seite_url() {
		$id = (int) get_option( 'hkl_seite_vorstand' );
		return ( $id && 'publish' === get_post_status( $id ) ) ? get_permalink( $id ) : '';
	}

	public static function darf() {
		return is_user_logged_in() && current_user_can( HKL_Zahlungen::CAP );
	}

	/* ------------------------------------------------------------------ *
	 * Mitglieder und Beiträge
	 * ------------------------------------------------------------------ */

	public static function status( $user ) {
		$user = $user instanceof WP_User ? $user : get_userdata( (int) $user );
		if ( ! $user ) {
			return '';
		}
		$s = get_user_meta( $user->ID, self::META_STATUS, true );
		if ( '' !== $s && false !== $s ) {
			return 'kein' === $s ? '' : $s;
		}
		return array_intersect( (array) $user->roles, HKL_Kasse::mitglied_rollen() ) ? 'aktiv' : '';
	}

	public static function stati() {
		return array(
			'aktiv'       => 'Aktiv',
			'pausiert'    => 'Pausiert (kein Beitrag)',
			'ausgetreten' => 'Ausgetreten',
			''            => 'Kein Mitglied',
		);
	}

	/** Alle Personen, die als Mitglied in Frage kommen (Mitglied, Vorstand, Administrator). */
	public static function personen() {
		$users = get_users(
			array(
				'role__in' => array_merge( HKL_Kasse::mitglied_rollen(), array( 'administrator' ) ),
				'orderby'  => 'display_name',
				'number'   => 2000,
			)
		);
		usort(
			$users,
			function ( $a, $b ) {
				return strcasecmp( HKL_Verein::name( $a ), HKL_Verein::name( $b ) );
			}
		);
		return $users;
	}

	public static function name( $u ) {
		$n = trim( $u->first_name . ' ' . $u->last_name );
		return '' !== $n ? $n : $u->display_name;
	}

	public static function std() {
		return (float) get_option( self::OPT_STD, 360 );
	}

	public static function eintritt( $user_id ) {
		$e = (string) get_user_meta( $user_id, self::META_EINTRITT, true );
		if ( ! $e ) {
			$b = (string) get_user_meta( $user_id, 'hkl_beitritt', true );
			$e = $b ? substr( $b, 0, 10 ) : '';
		}
		return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $e ) ? $e : '';
	}

	/** Jährlicher Beitrag ohne anteilige Berechnung. */
	public static function regelbeitrag( $user_id ) {
		$ind  = get_user_meta( $user_id, self::META_BEITRAG, true );
		$proz = (float) get_user_meta( $user_id, self::META_PROZENT, true );
		if ( '' !== $ind && false !== $ind && is_numeric( $ind ) ) {
			return (float) $ind;
		}
		return $proz > 0 ? round( self::std() * ( 100 - min( 100, $proz ) ) / 100, 2 ) : self::std();
	}

	public static function prozent_text( $p ) {
		return rtrim( rtrim( number_format( (float) $p, 2, '.', '' ), '0' ), '.' ) . '%';
	}

	/** Jahresbeitrag eines Mitglieds für ein Jahr: [Betrag, Fällig, Hinweis]. */
	public static function beitrag_fuer( $user_id, $jahr ) {
		$ind     = get_user_meta( $user_id, self::META_BEITRAG, true );
		$proz    = (float) get_user_meta( $user_id, self::META_PROZENT, true );
		$faellig = $jahr . '-' . get_option( self::OPT_FAELLIG, '01-31' );
		$grund   = (string) get_user_meta( $user_id, self::META_NOTIZ, true );
		$hinweis = '';
		if ( '' !== $ind && false !== $ind && is_numeric( $ind ) ) {
			$betrag  = (float) $ind;
			$hinweis = trim( 'Ermässigt ' . $grund );
		} elseif ( $proz > 0 ) {
			$betrag  = round( self::std() * ( 100 - min( 100, $proz ) ) / 100, 2 );
			$hinweis = trim( 'Ermässigung ' . self::prozent_text( $proz ) . ' ' . $grund );
		} else {
			$betrag = self::std();
		}
		$ein     = self::eintritt( $user_id );
		if ( $ein && (int) substr( $ein, 0, 4 ) === (int) $jahr && $ein > $faellig && get_option( self::OPT_PRORATA, '1' ) ) {
			$ende   = new DateTimeImmutable( $jahr . '-12-31' );
			$start  = new DateTimeImmutable( $ein );
			$tage   = (int) $start->diff( $ende )->days + 1;
			$total  = (int) ( new DateTimeImmutable( $jahr . '-01-01' ) )->diff( $ende )->days + 1;
			$betrag = floor( $betrag * $tage / $total );
			$faellig = $start->modify( '+30 days' )->format( 'Y-m-d' );
			$hinweis = trim( $hinweis . ' · anteilig ab ' . $start->format( 'd.m.Y' ), ' ·' );
		}
		return array( round( $betrag, 2 ), $faellig, $hinweis );
	}

	/** Legt den Jahresbeitrag an, falls er für dieses Mitglied und Jahr noch nie angelegt wurde. */
	public static function jahresbeitrag_sicherstellen( $user, $jahr ) {
		global $wpdb;
		$user = $user instanceof WP_User ? $user : get_userdata( (int) $user );
		if ( ! $user || 'aktiv' !== self::status( $user ) || ! is_email( $user->user_email ) ) {
			return false;
		}
		$ein = self::eintritt( $user->ID );
		if ( $ein && (int) substr( $ein, 0, 4 ) > (int) $jahr ) {
			return false;
		}
		$merker = 'hkl_jb_' . (int) $jahr;
		if ( get_user_meta( $user->ID, $merker, true ) ) {
			return false; // einmal angelegt = erledigt, auch wenn der Vorstand ihn später löscht
		}
		// Rechnung je nach gewähltem Rhythmus (Jahr, Semester, Quartal).
		return HKL_Kasse::beitrag_rate( $user, (int) $jahr );
		list( $betrag, $faellig, $hinweis ) = self::beitrag_fuer( $user->ID, $jahr );
		$t     = HKL_Zahlungen::table();
		$email = strtolower( $user->user_email );
		$bez   = 'Jahresbeitrag ' . (int) $jahr;
		$da    = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t} WHERE email = %s AND bezeichnung = %s", $email, $bez ) ); // phpcs:ignore WordPress.DB
		if ( ! $da && $betrag > 0 ) {
			$wpdb->insert(
				$t,
				array(
					'email'       => $email,
					'bezeichnung' => $bez,
					'betrag'      => $betrag,
					'faellig'     => $faellig,
					'notiz'       => $hinweis,
					'referenz'    => '',
					'updated_at'  => current_time( 'mysql' ),
				)
			);
		}
		update_user_meta( $user->ID, $merker, current_time( 'mysql' ) );
		return true;
	}

	public static function lauf( $user = null ) {
		$jahr = (int) current_time( 'Y' );
		$ab   = (int) get_option( self::OPT_AB, $jahr + 1 );
		if ( $ab > $jahr ) {
			return 0;
		}
		$n     = 0;
		$users = $user ? array( $user ) : self::personen();
		foreach ( $users as $u ) {
			for ( $j = max( $ab, $jahr - 1 ); $j <= $jahr; $j++ ) {
				$n += self::jahresbeitrag_sicherstellen( $u, $j ) ? 1 : 0;
			}
		}
		return $n;
	}

	/** Einmal pro Tag beim ersten Seitenaufruf: fehlende Jahresbeiträge anlegen (kein Cron nötig). */
	public static function taeglich() {
		$heute = current_time( 'Y-m-d' );
		if ( get_option( self::OPT_LAUF ) === $heute ) {
			return;
		}
		update_option( self::OPT_LAUF, $heute, true );
		self::lauf();
	}

	public static function vormerken( $user_id ) {
		self::$warteschlange[ (int) $user_id ] = true;
	}

	/** Neue Mitglieder erst am Ende der Anfrage verarbeiten, damit Eintrittsdatum usw. schon gespeichert sind. */
	public static function warteschlange_abarbeiten() {
		foreach ( array_keys( self::$warteschlange ) as $id ) {
			self::lauf( get_userdata( $id ) );
		}
		self::$warteschlange = array();
	}

	/** Ändert ein Mitglied seine E-Mail, wandern die Posten mit. */
	public static function email_geaendert( $user_id, $alt ) {
		global $wpdb;
		$neu = get_userdata( $user_id );
		if ( $neu && $alt && strtolower( $alt->user_email ) !== strtolower( $neu->user_email ) ) {
			$t = HKL_Zahlungen::table();
			$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET email = %s WHERE email = %s", strtolower( $neu->user_email ), strtolower( $alt->user_email ) ) ); // phpcs:ignore WordPress.DB
		}
	}

	/* ------------------------------------------------------------------ *
	 * Formular-Handler (Frontend, nur Vorstand/Kassier)
	 * ------------------------------------------------------------------ */

	private static function pruefen( $nonce ) {
		if ( ! self::darf() ) {
			wp_die( 'Keine Berechtigung.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( $nonce );
	}

	private static function zurueck( $msg, $anker = '' ) {
		$url = wp_get_referer() ? wp_get_referer() : ( self::seite_url() ? self::seite_url() : home_url( '/' ) );
		$url = remove_query_arg( array( 'hkl_msg' ), $url );
		wp_safe_redirect( add_query_arg( 'hkl_msg', $msg, strtok( $url, '#' ) ) . ( $anker ? '#' . $anker : '' ) );
		exit;
	}

	private static function betrag( $s ) {
		$s = str_replace( array( 'CHF', 'Fr.', "'", '’', ' ' ), '', (string) $s );
		$s = str_replace( ',', '.', $s );
		return is_numeric( $s ) ? round( (float) $s, 2 ) : null;
	}

	private static function p( $k ) {
		return isset( $_POST[ $k ] ) ? sanitize_text_field( wp_unslash( $_POST[ $k ] ) ) : ''; // phpcs:ignore WordPress.Security
	}

	public static function handle_posten() {
		global $wpdb;
		$id = isset( $_POST['id'] ) ? (int) $_POST['id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification
		self::pruefen( 'hkl_v_posten_' . $id );
		$t   = HKL_Zahlungen::table();
		$r   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB
		if ( ! $r ) {
			self::zurueck( 'fehlt' );
		}
		$u     = get_user_by( 'email', $r->email );
		$anker = $u ? 'hkl-m-' . $u->ID : '';
		$jetzt = current_time( 'mysql' );
		switch ( self::p( 'was' ) ) {
			case 'bezahlt':
				$wpdb->update( $t, array( 'bezahlt_am' => current_time( 'Y-m-d' ), 'updated_at' => $jetzt ), array( 'id' => $id ) );
				break;
			case 'offen':
				$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET bezahlt_am = NULL, updated_at = %s WHERE id = %d", $jetzt, $id ) ); // phpcs:ignore WordPress.DB
				break;
			case 'erlassen':
				$wpdb->update( $t, array( 'betrag' => 0, 'bezahlt_am' => current_time( 'Y-m-d' ), 'notiz' => trim( 'Erlassen (vorher ' . HKL_Zahlungen::chf( $r->betrag ) . ') ' . self::p( 'notiz' ) ), 'updated_at' => $jetzt ), array( 'id' => $id ) );
				break;
			case 'aendern':
				$b = self::betrag( self::p( 'betrag' ) );
				if ( null === $b || $b < 0 ) {
					self::zurueck( 'betrag', $anker );
				}
				$wpdb->update( $t, array( 'betrag' => $b, 'notiz' => self::p( 'notiz' ), 'updated_at' => $jetzt ), array( 'id' => $id ) );
				break;
			case 'loeschen':
				$wpdb->delete( $t, array( 'id' => $id ) );
				break;
		}
		self::zurueck( 'ok', $anker );
	}

	public static function handle_mitglied() {
		global $wpdb;
		$uid = isset( $_POST['user_id'] ) ? (int) $_POST['user_id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification
		self::pruefen( 'hkl_v_mitglied_' . $uid );
		$u = get_userdata( $uid );
		if ( ! $u ) {
			self::zurueck( 'fehlt' );
		}
		$status = self::p( 'status' );
		if ( array_key_exists( $status, self::stati() ) ) {
			update_user_meta( $uid, self::META_STATUS, '' === $status ? 'kein' : $status );
		}
		$beitrag = trim( self::p( 'beitrag' ) );
		if ( '' === $beitrag ) {
			delete_user_meta( $uid, self::META_BEITRAG );
		} elseif ( null !== self::betrag( $beitrag ) ) {
			update_user_meta( $uid, self::META_BEITRAG, (string) self::betrag( $beitrag ) );
		}
		$proz = str_replace( array( '%', ',', ' ' ), array( '', '.', '' ), self::p( 'prozent' ) );
		if ( is_numeric( $proz ) && (float) $proz > 0 && (float) $proz <= 100 ) {
			update_user_meta( $uid, self::META_PROZENT, (string) (float) $proz );
		} else {
			delete_user_meta( $uid, self::META_PROZENT );
		}
		update_user_meta( $uid, self::META_NOTIZ, self::p( 'notiz' ) );
		$rh = self::p( 'rhythmus' );
		if ( isset( HKL_Kasse::rhythmen()[ $rh ] ) ) {
			update_user_meta( $uid, HKL_Kasse::META_RHYTH, $rh );
		}
		$ein = self::p( 'eintritt' );
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $ein ) ) {
			update_user_meta( $uid, self::META_EINTRITT, $ein );
		} elseif ( '' === $ein ) {
			delete_user_meta( $uid, self::META_EINTRITT );
		}
		// Offenen Jahresbeitrag des laufenden Jahres an den neuen Beitrag anpassen.
		$jahr = (int) current_time( 'Y' );
		if ( ! empty( $_POST['anpassen'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$t = HKL_Zahlungen::table();
			list( $b, , $hinweis ) = self::beitrag_fuer( $uid, $jahr );
			$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET betrag = %f, notiz = %s, updated_at = %s WHERE email = %s AND bezeichnung = %s AND bezahlt_am IS NULL", $b, $hinweis, current_time( 'mysql' ), strtolower( $u->user_email ), 'Jahresbeitrag ' . $jahr ) ); // phpcs:ignore WordPress.DB
		}
		self::lauf( $u ); // z.B. wieder aktiv gesetzt: fehlenden Beitrag anlegen
		self::zurueck( 'ok', 'hkl-m-' . $uid );
	}

	public static function handle_neu() {
		global $wpdb;
		self::pruefen( 'hkl_v_neu' );
		$bez    = self::p( 'bezeichnung' );
		$betrag = self::betrag( self::p( 'betrag' ) );
		$faell  = self::p( 'faellig' );
		$faell  = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $faell ) ? $faell : gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) . ' +30 days' ) );
		$ids    = isset( $_POST['mitglieder'] ) ? array_map( 'intval', (array) $_POST['mitglieder'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification
		if ( '' === $bez || null === $betrag || ! $ids ) {
			self::zurueck( 'neu_fehlt', 'hkl-neu' );
		}
		$t = HKL_Zahlungen::table();
		$n = 0;
		foreach ( array_unique( $ids ) as $uid ) {
			$u = get_userdata( $uid );
			if ( ! $u || ! is_email( $u->user_email ) ) {
				continue;
			}
			$email = strtolower( $u->user_email );
			$da    = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t} WHERE email = %s AND bezeichnung = %s", $email, $bez ) ); // phpcs:ignore WordPress.DB
			$werte = array( 'email' => $email, 'bezeichnung' => $bez, 'betrag' => $betrag, 'faellig' => $faell, 'notiz' => self::p( 'notiz' ), 'referenz' => '', 'updated_at' => current_time( 'mysql' ) );
			if ( $da ) {
				$wpdb->update( $t, $werte, array( 'id' => (int) $da ) );
			} else {
				$wpdb->insert( $t, $werte );
			}
			$n++;
		}
		self::zurueck( 'neu_' . $n, 'hkl-neu' );
	}

	public static function handle_einstellungen() {
		self::pruefen( 'hkl_v_einstellungen' );
		$std = self::betrag( self::p( 'std' ) );
		if ( null !== $std && $std >= 0 ) {
			update_option( self::OPT_STD, (string) $std );
		}
		$f = self::p( 'faellig' ); // TT.MM
		if ( preg_match( '/^(\d{1,2})\.(\d{1,2})\.?$/', $f, $m ) && checkdate( (int) $m[2], (int) $m[1], 2025 ) ) {
			update_option( self::OPT_FAELLIG, sprintf( '%02d-%02d', $m[2], $m[1] ) );
		}
		update_option( self::OPT_PRORATA, empty( $_POST['prorata'] ) ? '0' : '1' ); // phpcs:ignore WordPress.Security.NonceVerification
		$ab = (int) self::p( 'ab' );
		if ( $ab >= 2020 && $ab <= 2100 ) {
			update_option( self::OPT_AB, (string) $ab );
		}
		self::lauf();
		self::zurueck( 'einst', 'hkl-einst' );
	}

	/** CSV für «Finanzen» bzw. Revision: alle Posten oder die Mitgliederliste. */
	public static function handle_export() {
		global $wpdb;
		if ( ! self::darf() ) {
			wp_die( 'Keine Berechtigung.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'hkl_v_export' );
		$art = isset( $_GET['art'] ) ? sanitize_key( $_GET['art'] ) : 'posten';
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="hkl-' . $art . '-' . current_time( 'Y-m-d' ) . '.csv"' );
		$out = fopen( 'php://output', 'w' );
		fwrite( $out, "\xEF\xBB\xBF" );
		$namen = array();
		foreach ( self::personen() as $u ) {
			$namen[ strtolower( $u->user_email ) ] = $u;
		}
		if ( 'mitglieder' === $art ) {
			fputcsv( $out, array( 'Vorname', 'Nachname', 'E-Mail', 'Telefon', 'Status', 'Eintritt', 'Jahresbeitrag', 'Ermässigung Grund', 'Offen CHF' ), ';' );
			foreach ( $namen as $email => $u ) {
				$ind = get_user_meta( $u->ID, self::META_BEITRAG, true );
				fputcsv( $out, array( $u->first_name, $u->last_name, $email, get_user_meta( $u->ID, 'hkl_telefon', true ), self::stati()[ self::status( $u ) ], self::eintritt( $u->ID ), number_format( self::regelbeitrag( $u->ID ), 2, '.', '' ), get_user_meta( $u->ID, self::META_NOTIZ, true ), number_format( HKL_Zahlungen::offen_summe( $email ), 2, '.', '' ) ), ';' );
			}
		} else {
			$t = HKL_Zahlungen::table();
			fputcsv( $out, array( 'Name', 'E-Mail', 'Bezeichnung', 'Betrag', 'Fällig', 'Bezahlt am', 'Notiz', 'Referenz' ), ';' );
			foreach ( $wpdb->get_results( "SELECT * FROM {$t} ORDER BY email, faellig, id" ) as $r ) { // phpcs:ignore WordPress.DB
				fputcsv( $out, array( isset( $namen[ $r->email ] ) ? self::name( $namen[ $r->email ] ) : '', $r->email, $r->bezeichnung, number_format( (float) $r->betrag, 2, '.', '' ), $r->faellig, $r->bezahlt_am, $r->notiz, $r->referenz ), ';' );
			}
		}
		fclose( $out );
		exit;
	}

	/* ------------------------------------------------------------------ *
	 * Übersicht [hkl_vorstand]
	 * ------------------------------------------------------------------ */

	private static function datum( $d ) {
		return $d ? wp_date( 'd.m.Y', strtotime( $d . ' 12:00' ) ) : '–';
	}

	private static function form_start( $action, $nonce, $extra = '' ) {
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . $extra . '><input type="hidden" name="action" value="' . esc_attr( $action ) . '">' . wp_nonce_field( $nonce, '_wpnonce', true, false );
	}

	public static function shortcode() {
		if ( ! is_user_logged_in() ) {
			return HKL_Bereich::login_hinweis();
		}
		if ( ! self::darf() ) {
			return '<div class="hkl-gesperrt" style="border:1px solid #ddd;border-radius:8px;padding:16px;background:#fff;color:#1f1f1f">🔒 Diese Seite ist nur für den Kassier.</div>';
		}
		global $wpdb;
		$t      = HKL_Zahlungen::table();
		$alle   = $wpdb->get_results( "SELECT * FROM {$t} ORDER BY bezahlt_am IS NULL DESC, faellig ASC, id ASC" ); // phpcs:ignore WordPress.DB
		$posten = array();
		foreach ( $alle as $r ) {
			$posten[ $r->email ][] = $r;
		}
		$heute  = current_time( 'Y-m-d' );
		$jahr   = (int) current_time( 'Y' );
		$wahl   = isset( $_GET['jahr'] ) ? (int) $_GET['jahr'] : $jahr; // phpcs:ignore WordPress.Security.NonceVerification
		$wahl   = ( $wahl >= 2000 && $wahl <= $jahr + 1 ) ? $wahl : $jahr;
		$std    = self::std();
		$msg    = isset( $_GET['hkl_msg'] ) ? sanitize_key( $_GET['hkl_msg'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification

		$css = '.hkl-vs{color:#1f1f1f!important;background:#fff;border:1px solid #ddd;border-radius:10px;padding:16px 18px;max-width:1000px;font-size:15px}'
			. '.hkl-vs *{position:static!important;float:none!important;color:inherit;box-sizing:border-box}'
			. '.hkl-vs h3{margin:18px 0 8px!important;font-size:1.15em!important;color:#1f1f1f!important}'
			. '.hkl-vs .kpi{display:flex;flex-wrap:wrap;gap:10px;margin:0 0 12px}.hkl-vs .kpi div{background:#f6f8fa;border-radius:8px;padding:8px 12px}.hkl-vs .kpi b{display:block;font-size:1.2em}'
			. '.hkl-vs .werkzeug{display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin:8px 0}.hkl-vs input[type=search]{flex:1;min-width:180px}'
			. '.hkl-vs input,.hkl-vs select,.hkl-vs textarea{background:#fff!important;color:#1f1f1f!important;border:1px solid #bbb!important;border-radius:6px;padding:6px 8px;font-size:14px;max-width:100%}'
			. '.hkl-vs button,.hkl-vs .knopf{background:#1f1f1f!important;color:#fff!important;border:0!important;border-radius:6px;padding:6px 10px;font-size:13px;cursor:pointer;text-decoration:none;display:inline-block}'
			. '.hkl-vs button.hell{background:#e8e8e8!important;color:#1f1f1f!important}.hkl-vs button.gruen{background:#2e7d32!important}.hkl-vs button.rot{background:#fff!important;color:#c62828!important;border:1px solid #c62828!important}'
			. '.hkl-vs details.m{border-bottom:1px solid #eee}.hkl-vs details.m>summary{display:grid;grid-template-columns:1fr auto;gap:8px;padding:9px 4px;cursor:pointer;list-style:none;align-items:center}'
			. '.hkl-vs details.m>summary::-webkit-details-marker{display:none}.hkl-vs details.m[open]>summary{background:#f6f8fa}.hkl-vs .r{text-align:right;white-space:nowrap}'
			. '.hkl-vs .offen{color:#c62828!important;font-weight:700}.hkl-vs .ok{color:#2e7d32!important}.hkl-vs small,.hkl-vs .grau{color:#666!important}'
			. '.hkl-vs .badge{display:inline-block;font-size:11px;border-radius:10px;padding:1px 7px;background:#eee;margin-left:4px}.hkl-vs .badge.erm{background:#fff3cd}.hkl-vs .badge.pause{background:#e3f2fd}'
			. '.hkl-vs .innen{padding:8px 6px 16px}.hkl-vs table{width:100%;border-collapse:collapse;margin:6px 0 12px}.hkl-vs td,.hkl-vs th{padding:6px;border-bottom:1px solid #eee;text-align:left;vertical-align:top;font-size:14px}'
			. '.hkl-vs td form{display:inline}.hkl-vs .zeile{display:flex;flex-wrap:wrap;gap:8px;align-items:flex-end;margin:6px 0}.hkl-vs .zeile label{display:flex;flex-direction:column;font-size:12px;color:#555!important}'
			. '.hkl-vs .msg{background:#eef6ee;border:1px solid #b9dcb9;border-radius:6px;padding:8px 12px;margin-bottom:10px}.hkl-vs .msg.f{background:#fdecea;border-color:#f5c2c0}'
			. '.hkl-vs .box{background:#f6f8fa;border-radius:8px;padding:12px;margin:10px 0}.hkl-vs .wahl{max-height:220px;overflow:auto;columns:2 220px;background:#fff;border:1px solid #ddd;border-radius:6px;padding:8px;font-size:14px}.hkl-vs .wahl label{display:block}'
			. '.hkl-vs details.aktion{display:inline-block}.hkl-vs details.aktion>summary{display:inline;cursor:pointer;color:#1a5fb4!important;font-size:13px}'
			. '@media(max-width:640px){.hkl-vs details.m>summary{grid-template-columns:1fr auto}.hkl-vs .mob-weg{display:none}}';

		$html = '<style>' . $css . '</style><div class="hkl-vs">';
		$meld = array(
			'ok'        => array( 'Gespeichert.', true ),
			'einst'     => array( 'Einstellungen gespeichert.', true ),
			'betrag'    => array( 'Bitte einen gültigen Betrag eingeben.', false ),
			'neu_fehlt' => array( 'Bitte Bezeichnung, Betrag und mindestens ein Mitglied angeben.', false ),
			'fehlt'     => array( 'Eintrag nicht gefunden.', false ),
			'buchung_ok'    => array( 'Buchung erfasst.', true ),
			'buchung_weg'   => array( 'Buchung gelöscht.', true ),
			'buchung_fehlt' => array( 'Bitte Datum, Kategorie und einen Betrag grösser als 0 angeben.', false ),
			'bilanz_ok'     => array( 'Bilanzwerte gespeichert.', true ),
			'rhythmus'      => array( 'Zahlungsrhythmus gespeichert.', true ),
		);
		if ( isset( $meld[ $msg ] ) ) {
			$html .= '<div class="msg' . ( $meld[ $msg ][1] ? '' : ' f' ) . '">' . esc_html( $meld[ $msg ][0] ) . '</div>';
		} elseif ( preg_match( '/^neu_(\d+)$/', $msg, $m ) ) {
			$html .= '<div class="msg">' . (int) $m[1] . ' Posten erfasst.</div>';
		}

		// Zahlen oben.
		$personen = self::personen();
		$aktiv    = 0;
		$summe    = 0;
		$schuldner = 0;
		$bekannt  = array();
		foreach ( $personen as $u ) {
			$bekannt[ strtolower( $u->user_email ) ] = true;
			$aktiv += 'aktiv' === self::status( $u ) ? 1 : 0;
		}
		foreach ( $alle as $r ) {
			if ( ! $r->bezahlt_am ) {
				$summe += (float) $r->betrag;
			}
		}
		foreach ( $posten as $email => $rs ) {
			foreach ( $rs as $r ) {
				if ( ! $r->bezahlt_am ) {
					$schuldner++;
					break;
				}
			}
		}
		$bez_jahr = 0;
		foreach ( $alle as $r ) {
			if ( $r->bezahlt_am && (int) substr( $r->bezahlt_am, 0, 4 ) === $wahl && preg_match( '/beitrag/i', $r->bezeichnung ) ) {
				$bez_jahr += (float) $r->betrag;
			}
		}
		$html .= HKL_Kasse::jahr_wahl( $wahl );
		$html .= '<div class="kpi"><div>Aktive Mitglieder<b>' . (int) $aktiv . '</b></div><div>Offen total<b>' . esc_html( HKL_Zahlungen::chf( $summe ) ) . '</b></div><div>Mitglieder mit offenen Beträgen<b>' . (int) $schuldner . '</b></div><div>Beiträge bezahlt ' . (int) $wahl . '<b>' . esc_html( HKL_Zahlungen::chf( $bez_jahr ) ) . '</b></div></div>';
		$html .= HKL_Kasse::abschnitt_ueberfaellig( $wahl );
		$html .= '<h3>👥 Mitglieder und Beiträge ' . (int) $wahl . '</h3>';

		$html .= '<div class="werkzeug"><input type="search" id="hkl-such" placeholder="🔍 Name, E-Mail oder Telefon suchen"><label><input type="checkbox" id="hkl-nuroffen"> nur mit offenen Beträgen</label><label><input type="checkbox" id="hkl-ehem"> Ehemalige zeigen</label></div>';

		$html .= '<div id="hkl-liste">';
		foreach ( $personen as $u ) {
			$email  = strtolower( $u->user_email );
			$st     = self::status( $u );
			$rs     = isset( $posten[ $email ] ) ? $posten[ $email ] : array();
			$rs     = array_values(
				array_filter(
					$rs,
					function ( $r ) use ( $wahl ) {
						return ! $r->bezahlt_am || (int) substr( (string) $r->faellig, 0, 4 ) === $wahl || (int) substr( (string) $r->bezahlt_am, 0, 4 ) === $wahl;
					}
				)
			);
			$offen  = 0;
			foreach ( $rs as $r ) {
				$offen += $r->bezahlt_am ? 0 : (float) $r->betrag;
			}
			if ( '' === $st && ! $rs && ! array_intersect( HKL_Kasse::mitglied_rollen(), (array) $u->roles ) ) {
				$ehem = true; // Administrator ohne Mitgliedschaft
			} else {
				$ehem = in_array( $st, array( '', 'ausgetreten' ), true );
			}
			$tel  = (string) get_user_meta( $u->ID, 'hkl_telefon', true );
			$ind  = get_user_meta( $u->ID, self::META_BEITRAG, true );
			$erm  = '' !== $ind && false !== $ind;
			$such = strtolower( self::name( $u ) . ' ' . $email . ' ' . preg_replace( '/\s+/', '', $tel ) );
			$html .= '<details class="m" id="hkl-m-' . (int) $u->ID . '" data-such="' . esc_attr( $such ) . '" data-offen="' . ( $offen > 0 ? 1 : 0 ) . '" data-ehem="' . ( $ehem ? 1 : 0 ) . '"' . ( $ehem ? ' style="display:none"' : '' ) . '>';
			$html .= '<summary><span><strong>' . esc_html( self::name( $u ) ) . '</strong>';
			if ( 'aktiv' !== $st ) {
				$html .= '<span class="badge pause">' . esc_html( '' === $st ? 'kein Mitglied' : ( 'pausiert' === $st ? 'pausiert' : 'ausgetreten' ) ) . '</span>';
			}
			$proz = (float) get_user_meta( $u->ID, self::META_PROZENT, true );
			if ( $erm ) {
				$html .= '<span class="badge erm">Beitrag ' . esc_html( HKL_Zahlungen::chf( $ind ) ) . '</span>';
			} elseif ( $proz > 0 ) {
				$html .= '<span class="badge erm">−' . esc_html( self::prozent_text( $proz ) ) . '</span>';
			}
			if ( 'jahr' !== HKL_Kasse::rhythmus( $u->ID ) ) {
				$html .= '<span class="badge">' . esc_html( HKL_Kasse::rhythmus_kurz( HKL_Kasse::rhythmus( $u->ID ) ) ) . '</span>';
			}
			$html .= '</span>';
			$html .= '<span class="r ' . ( $offen > 0 ? 'offen' : 'ok' ) . '">' . ( $offen > 0 ? esc_html( HKL_Zahlungen::chf( $offen ) ) : '✓' ) . '</span></summary>';

			$html .= '<div class="innen">';
			$html .= '<p class="grau" style="margin:0 0 6px">' . ( $tel ? '📞 <a href="tel:' . esc_attr( preg_replace( '/[^\d+]/', '', $tel ) ) . '">' . esc_html( $tel ) . '</a> · ' : '' ) . '✉️ <a href="mailto:' . esc_attr( $email ) . '">' . esc_html( $email ) . '</a>' . ( self::eintritt( $u->ID ) ? ' · Eintritt ' . esc_html( self::datum( self::eintritt( $u->ID ) ) ) : '' ) . '</p>';

			// Posten.
			if ( $rs ) {
				$html .= '<table><thead><tr><th>Posten</th><th class="mob-weg">Fällig</th><th class="r">Betrag</th><th>Status</th><th></th></tr></thead><tbody>';
				foreach ( $rs as $r ) {
					$f     = self::form_start( 'hkl_v_posten', 'hkl_v_posten_' . $r->id ) . '<input type="hidden" name="id" value="' . (int) $r->id . '">';
					$ueber = ! $r->bezahlt_am && $r->faellig && $r->faellig < $heute;
					$html .= '<tr><td>' . esc_html( $r->bezeichnung ) . ( $r->notiz ? '<br><small>' . esc_html( $r->notiz ) . '</small>' : '' ) . '</td>';
					$html .= '<td class="mob-weg">' . esc_html( self::datum( $r->faellig ) ) . ( $ueber ? ' <small class="offen">überfällig</small>' : '' ) . '</td>';
					$html .= '<td class="r">' . esc_html( HKL_Zahlungen::chf( $r->betrag ) ) . '</td>';
					$html .= '<td>' . ( $r->bezahlt_am ? '<span class="ok">✅ ' . esc_html( self::datum( $r->bezahlt_am ) ) . '</span>' : '⏳ offen' ) . '</td><td>';
					if ( $r->bezahlt_am ) {
						$html .= $f . '<button class="hell" name="was" value="offen">Auf offen</button></form> ';
					} else {
						$html .= $f . '<button class="gruen" name="was" value="bezahlt">✓ Bezahlt</button></form> ';
						$html .= '<details class="aktion"><summary>Ändern / Erlassen</summary><div class="box">' . $f
							. '<div class="zeile"><label>Neuer Betrag CHF<input name="betrag" inputmode="decimal" size="8" value="' . esc_attr( number_format( (float) $r->betrag, 2, '.', '' ) ) . '"></label>'
							. '<label>Notiz (z.B. Grund der Ermässigung)<input name="notiz" size="24" value="' . esc_attr( $r->notiz ) . '"></label></div>'
							. '<div class="zeile"><button name="was" value="aendern">Betrag speichern</button><button class="hell" name="was" value="erlassen">Ganz erlassen</button>'
							. '<button class="rot" name="was" value="loeschen" onclick="return confirm(\'Posten endgültig löschen?\')">Löschen</button></div></form></div></details>';
					}
					$html .= '</td></tr>';
				}
				$html .= '</tbody></table>';
			} else {
				$html .= '<p class="grau">Keine Posten in ' . (int) $wahl . '.</p>';
			}

			// Mitgliedschaft und Ermässigung.
			$html .= '<details class="aktion"><summary>⚙️ Mitgliedschaft &amp; Beitrag</summary><div class="box">' . self::form_start( 'hkl_v_mitglied', 'hkl_v_mitglied_' . $u->ID ) . '<input type="hidden" name="user_id" value="' . (int) $u->ID . '">';
			$html .= '<div class="zeile"><label>Status<select name="status">';
			foreach ( self::stati() as $k => $l ) {
				$html .= '<option value="' . esc_attr( $k ) . '"' . selected( $st, $k, false ) . '>' . esc_html( $l ) . '</option>';
			}
			$html .= '</select></label>';
			$html .= '<label>Jahresbeitrag CHF (leer = Standard ' . esc_html( number_format( $std, 0, '.', "'" ) ) . ')<input name="beitrag" inputmode="decimal" size="8" value="' . esc_attr( $erm ? $ind : '' ) . '"></label>';
			$html .= '<label>oder Ermässigung in %<input name="prozent" inputmode="decimal" size="5" value="' . esc_attr( $proz > 0 ? self::prozent_text( $proz ) : '' ) . '" placeholder="z.B. 50"></label>';
			$html .= '<label>Grund (z.B. Student, Familie)<input name="notiz" size="20" value="' . esc_attr( get_user_meta( $u->ID, self::META_NOTIZ, true ) ) . '"></label>';
			$html .= '<label>Zahlt<select name="rhythmus">';
			foreach ( HKL_Kasse::rhythmen() as $k => $l ) {
				$html .= '<option value="' . esc_attr( $k ) . '"' . selected( HKL_Kasse::rhythmus( $u->ID ), $k, false ) . '>' . esc_html( HKL_Kasse::rhythmus_kurz( $k ) === 'Jahr' ? 'jährlich' : ( 'Semester' === HKL_Kasse::rhythmus_kurz( $k ) ? 'halbjährlich' : 'vierteljährlich' ) ) . '</option>';
			}
			$html .= '</select></label>';
			$html .= '<label>Eintritt<input type="date" name="eintritt" value="' . esc_attr( (string) get_user_meta( $u->ID, self::META_EINTRITT, true ) ? get_user_meta( $u->ID, self::META_EINTRITT, true ) : self::eintritt( $u->ID ) ) . '"></label></div>';
			$html .= '<div class="zeile"><label style="flex-direction:row;gap:6px;font-size:13px"><input type="checkbox" name="anpassen" value="1" checked> offenen Jahresbeitrag ' . (int) $jahr . ' gleich anpassen</label><button>Speichern</button></div></form></div></details>';
			$html .= '</div></details>';
		}
		$html .= '</div>';

		// Posten ohne Benutzerkonto (z.B. aus «Finanzen» übernommen, Konto noch nicht aktiviert).
		$ohne = array_diff_key( $posten, $bekannt );
		if ( $ohne ) {
			$html .= '<h3>Posten ohne Benutzerkonto</h3><p class="grau">Diese E-Mail-Adressen haben (noch) kein Konto. Sobald ein Konto mit derselben Adresse besteht, erscheinen die Posten oben beim Mitglied.</p><table><tbody>';
			foreach ( $ohne as $email => $rs ) {
				foreach ( $rs as $r ) {
					$f     = self::form_start( 'hkl_v_posten', 'hkl_v_posten_' . $r->id ) . '<input type="hidden" name="id" value="' . (int) $r->id . '">';
					$html .= '<tr><td>' . esc_html( $email ) . '</td><td>' . esc_html( $r->bezeichnung ) . '</td><td class="r">' . esc_html( HKL_Zahlungen::chf( $r->betrag ) ) . '</td><td>' . ( $r->bezahlt_am ? '✅ ' . esc_html( self::datum( $r->bezahlt_am ) ) : $f . '<button class="gruen" name="was" value="bezahlt">✓ Bezahlt</button></form> ' . $f . '<button class="rot" name="was" value="loeschen" onclick="return confirm(\'Posten löschen?\')">Löschen</button></form>' ) . '</td></tr>';
				}
			}
			$html .= '</tbody></table>';
		}

		$html .= HKL_Kasse::abschnitt_buchungen( $wahl );

		// Neuer Posten / Sammelbestellung.
		$html .= '<h3 id="hkl-neu">➕ Bestellung oder anderer Posten erfassen</h3><div class="box">' . self::form_start( 'hkl_v_neu', 'hkl_v_neu' );
		$html .= '<div class="zeile"><label>Bezeichnung<input name="bezeichnung" size="28" placeholder="z.B. Maske Sammelbestellung 03/2027" required></label><label>Betrag CHF (pro Person)<input name="betrag" inputmode="decimal" size="8" required></label><label>Fällig (Standard: in 30 Tagen)<input type="date" name="faellig" value="' . esc_attr( gmdate( 'Y-m-d', strtotime( $heute . ' +30 days' ) ) ) . '"></label><label>Notiz<input name="notiz" size="18" placeholder="z.B. Grösse M"></label></div>';
		$html .= '<p style="margin:8px 0 4px"><strong>Für wen?</strong> <small>(mehrere möglich)</small> <input type="search" id="hkl-wahl-such" placeholder="filtern" style="margin-left:8px"></p><div class="wahl" id="hkl-wahl">';
		foreach ( $personen as $u ) {
			if ( in_array( self::status( $u ), array( 'aktiv', 'pausiert' ), true ) ) {
				$html .= '<label data-such="' . esc_attr( strtolower( self::name( $u ) ) ) . '"><input type="checkbox" name="mitglieder[]" value="' . (int) $u->ID . '"> ' . esc_html( self::name( $u ) ) . '</label>';
			}
		}
		$html .= '</div><div class="zeile"><button>Posten erfassen</button></div></form></div>';

		// Einstellungen und Export.
		$ab    = (int) get_option( self::OPT_AB );
		$fa    = explode( '-', (string) get_option( self::OPT_FAELLIG, '01-31' ) );
		$html .= '<h3 id="hkl-einst">⚙️ Jahresbeitrag (automatisch)</h3><div class="box">';
		$html .= '<p style="margin:0 0 8px">' . ( $ab > $jahr ? 'Die Jahresbeiträge werden ab dem <strong>1. Januar ' . (int) $ab . '</strong> automatisch für alle aktiven Mitglieder erstellt.' : 'Die Jahresbeiträge werden jedes Jahr am 1. Januar automatisch für alle aktiven Mitglieder erstellt, neue Mitglieder erhalten ihren Beitrag beim Eintritt.' ) . ' Pausierte, ausgetretene und Personen mit Beitrag 0 erhalten keinen.</p>';
		$html .= self::form_start( 'hkl_v_einstellungen', 'hkl_v_einstellungen' ) . '<div class="zeile">';
		$html .= '<label>Standard-Jahresbeitrag CHF<input name="std" size="8" value="' . esc_attr( number_format( $std, 2, '.', '' ) ) . '"></label>';
		$html .= '<label>Fällig am (TT.MM.)<input name="faellig" size="6" value="' . esc_attr( ( isset( $fa[1] ) ? $fa[1] : '31' ) . '.' . $fa[0] . '.' ) . '"></label>';
		$html .= '<label>Automatik ab Jahr<input name="ab" type="number" min="2020" max="2100" style="width:90px" value="' . (int) $ab . '"></label>';
		$html .= '<label style="flex-direction:row;gap:6px;font-size:13px"><input type="checkbox" name="prorata" value="1"' . checked( (bool) get_option( self::OPT_PRORATA, '1' ), true, false ) . '> Eintritt unter dem Jahr: anteilig nach Tagen</label>';
		$html .= '<button>Speichern</button></div></form></div>';

		$exp   = wp_nonce_url( admin_url( 'admin-post.php?action=hkl_v_export' ), 'hkl_v_export' );
		$html .= '<h3>📥 Export</h3><p><a class="knopf" href="' . esc_url( add_query_arg( 'art', 'posten', $exp ) ) . '">Alle Posten (CSV)</a> <a class="knopf" href="' . esc_url( add_query_arg( 'art', 'mitglieder', $exp ) ) . '">Mitgliederliste (CSV)</a> <small class="grau">Öffnen mit Google Sheets: Datei › Importieren.</small></p>';

		$html .= '<script>(function(){var s=document.getElementById("hkl-such"),o=document.getElementById("hkl-nuroffen"),e=document.getElementById("hkl-ehem");function f(){var q=s.value.toLowerCase().replace(/\s+/g," ").trim();document.querySelectorAll("#hkl-liste details.m").forEach(function(d){var z=true;if(q){q.split(" ").forEach(function(w){if(d.dataset.such.indexOf(w)<0&&d.dataset.such.replace(/\s/g,"").indexOf(w)<0)z=false;});}if(o.checked&&d.dataset.offen!=="1")z=false;if(!e.checked&&d.dataset.ehem==="1"&&!q)z=false;d.style.display=z?"":"none";});}s.addEventListener("input",f);o.addEventListener("change",f);e.addEventListener("change",f);'
			. 'var w=document.getElementById("hkl-wahl-such");w.addEventListener("input",function(){var q=w.value.toLowerCase();document.querySelectorAll("#hkl-wahl label").forEach(function(l){l.style.display=l.dataset.such.indexOf(q)<0?"none":"";});});'
			. 'document.querySelectorAll(".hkl-zu-m").forEach(function(a){a.addEventListener("click",function(){var d=document.querySelector(a.getAttribute("href"));if(d){d.style.display="";d.open=true;}});});'
			. 'if(location.hash.indexOf("#hkl-m-")===0){var d=document.querySelector(location.hash);if(d){d.style.display="";d.open=true;}}})();</script>';

		return $html . '</div>';
	}

	/* ------------------------------------------------------------------ *
	 * Benutzerprofil (Backend): Status und Beitrag auch dort sichtbar
	 * ------------------------------------------------------------------ */

	public static function profil( $user ) {
		if ( ! current_user_can( HKL_Zahlungen::CAP ) ) {
			return;
		}
		$url = self::seite_url();
		echo '<h2>Mitgliedschaft</h2><table class="form-table"><tr><th>Status</th><td>' . esc_html( self::stati()[ self::status( $user ) ] ) . '</td></tr>';
		echo '<tr><th>Offen</th><td>' . esc_html( HKL_Zahlungen::chf( HKL_Zahlungen::offen_summe( $user->user_email ) ) ) . ( $url ? ' · <a href="' . esc_url( $url . '#hkl-m-' . $user->ID ) . '">In «Mitglieder &amp; Beiträge» bearbeiten</a>' : '' ) . '</td></tr></table>';
	}
}
