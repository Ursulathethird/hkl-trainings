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
		foreach ( array( 'posten', 'mitglied', 'neu', 'einstellungen', 'export', 'status' ) as $a ) {
			add_action( 'admin_post_hkl_v_' . $a, array( __CLASS__, 'handle_' . $a ) );
		}
		add_action( 'show_user_profile', array( __CLASS__, 'profil' ), 5 );
		add_action( 'edit_user_profile', array( __CLASS__, 'profil' ), 5 );
	}

	public static function install() {
		if ( false === get_option( self::OPT_STD ) ) {
			update_option( self::OPT_STD, '360' );
		}
		// Feste Beträge in Ermässigung in Prozent umrechnen (es gibt nur noch Prozent).
		if ( ! get_option( 'hkl_fix_zu_prozent' ) ) {
			$std = self::std();
			foreach ( get_users( array( 'meta_key' => self::META_BEITRAG, 'fields' => array( 'ID' ) ) ) as $u ) { // phpcs:ignore WordPress.DB.SlowDBQuery
				$fix = get_user_meta( $u->ID, self::META_BEITRAG, true );
				if ( '' !== $fix && is_numeric( $fix ) && $std > 0 ) {
					$proz = round( max( 0, min( 100, ( 1 - (float) $fix / $std ) * 100 ) ), 4 );
					if ( $proz > 0 ) {
						update_user_meta( $u->ID, self::META_PROZENT, (string) $proz );
					} else {
						delete_user_meta( $u->ID, self::META_PROZENT );
					}
				}
				delete_user_meta( $u->ID, self::META_BEITRAG );
			}
			update_option( 'hkl_fix_zu_prozent', '1' );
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

	const META_JAHRE = 'hkl_status_jahre'; // [jahr => status], gilt ab diesem Jahr

	/** Status heute. */
	public static function status( $user ) {
		return self::status_im_jahr( $user, (int) current_time( 'Y' ) );
	}

	/** Status in einem bestimmten Jahr (aktiv, pausiert, ausgetreten = ehemalig, '' = kein Mitglied). */
	public static function status_im_jahr( $user, $jahr ) {
		$user = $user instanceof WP_User ? $user : get_userdata( (int) $user );
		if ( ! $user ) {
			return '';
		}
		$ein = self::eintritt( $user->ID );
		if ( $ein && (int) substr( $ein, 0, 4 ) > (int) $jahr ) {
			return '';
		}
		$a = get_user_meta( $user->ID, self::META_JAHRE, true );
		if ( is_array( $a ) && $a ) {
			ksort( $a );
			$best = null;
			foreach ( $a as $j => $s ) {
				if ( (int) $j <= (int) $jahr ) {
					$best = $s;
				}
			}
			if ( null !== $best ) {
				return 'kein' === $best ? '' : $best;
			}
		}
		return self::status_basis( $user );
	}

	/** Status ab einem Jahr setzen. */
	public static function status_setzen( $uid, $jahr, $status ) {
		$a = get_user_meta( $uid, self::META_JAHRE, true );
		$a = is_array( $a ) ? $a : array();
		$frueher = array_filter( array_keys( $a ), function ( $j ) use ( $jahr ) { return (int) $j < (int) $jahr; } );
		if ( ! $frueher ) {
			// Bisherigen Status für die Jahre davor festhalten.
			$u   = get_userdata( $uid );
			$alt = $u ? self::status_basis( $u ) : '';
			$a[2000] = '' === $alt ? 'kein' : $alt;
		}
		$a[ (int) $jahr ] = '' === $status ? 'kein' : $status;
		ksort( $a );
		update_user_meta( $uid, self::META_JAHRE, $a );
		if ( (int) $jahr <= (int) current_time( 'Y' ) ) {
			update_user_meta( $uid, self::META_STATUS, '' === $status ? 'kein' : $status );
		}
	}

	private static function status_basis( $user ) {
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
			'ausgetreten' => 'Ehemalig (ausgetreten)',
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
		return $proz > 0 ? round( self::std() * ( 100 - min( 100, $proz ) ) / 100 * 20 ) / 20 : self::std();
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
			$betrag  = round( self::std() * ( 100 - min( 100, $proz ) ) / 100 * 20 ) / 20;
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
		if ( ! $user || 'aktiv' !== self::status_im_jahr( $user, $jahr ) || ! is_email( $user->user_email ) ) {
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
				if ( null === $b ) {
					self::zurueck( 'betrag', $anker );
				}
				$b = (float) $r->betrag < 0 ? -abs( $b ) : abs( $b ); // Gutschrift bleibt Gutschrift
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
		$status = isset( $_POST['status'] ) ? self::p( 'status' ) : null; // phpcs:ignore WordPress.Security.NonceVerification
		if ( null !== $status && array_key_exists( $status, self::stati() ) ) {
			update_user_meta( $uid, self::META_STATUS, '' === $status ? 'kein' : $status );
		}
		delete_user_meta( $uid, self::META_BEITRAG ); // nur noch Ermässigung in Prozent
		$proz = str_replace( array( '%', ',', ' ' ), array( '', '.', '' ), self::p( 'prozent' ) );
		if ( is_numeric( $proz ) && (float) $proz > 0 && (float) $proz <= 100 ) {
			update_user_meta( $uid, self::META_PROZENT, (string) (float) $proz );
		} else {
			delete_user_meta( $uid, self::META_PROZENT );
		}
		update_user_meta( $uid, self::META_NOTIZ, self::p( 'notiz' ) );
		$rh = self::p( 'rhythmus' );
		if ( isset( HKL_Kasse::rhythmen()[ $rh ] ) ) {
			$rh_alt = HKL_Kasse::rhythmus( $uid );
			update_user_meta( $uid, HKL_Kasse::META_RHYTH, $rh );
			if ( $rh_alt !== $rh ) {
				HKL_Kasse::rechnungen_anpassen( get_userdata( $uid ) ); // offene, unberührte Beitragsrechnungen neu aufteilen
			}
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
		$gut    = 'gutschrift' === self::p( 'art' );
		if ( $gut && null !== $betrag ) {
			$betrag = -abs( $betrag );
			$bez    = preg_match( '/^gutschrift/i', $bez ) ? $bez : 'Gutschrift: ' . $bez;
		}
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
		self::zurueck( ( $gut ? 'gut_' : 'neu_' ) . $n, 'hkl-neu' );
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

	/** Beiträge eines Mitglieds für ein Jahr: [erwartet, bezahlt, noch nicht verrechnet]. */
	public static function beitraege_jahr( $u, $rows, $jahr ) {
		$soll = 0.0;
		$ist  = 0.0;
		foreach ( $rows as $r ) {
			if ( ! preg_match( '/beitrag/i', $r->bezeichnung ) || (float) $r->betrag < 0 ) {
				continue;
			}
			$j = preg_match( '/\b(20\d\d)\b/', $r->bezeichnung, $m ) ? (int) $m[1] : (int) substr( (string) $r->faellig, 0, 4 );
			if ( $j !== (int) $jahr ) {
				continue;
			}
			$soll += (float) $r->betrag;
			$ist  += $r->bezahlt_am ? (float) $r->betrag : 0;
		}
		$rest = 0.0;
		if ( 'aktiv' === self::status_im_jahr( $u, $jahr ) && (int) $jahr >= (int) get_option( self::OPT_AB, 9999 ) && ! get_user_meta( $u->ID, 'hkl_jb_' . (int) $jahr, true ) ) {
			list( $b ) = self::beitrag_fuer( $u->ID, $jahr );
			$rest      = max( 0, $b - (float) get_user_meta( $u->ID, 'hkl_jb_' . (int) $jahr . '_summe', true ) );
		}
		return array( $soll + $rest, $ist, $rest );
	}

	public static function handle_status() {
		$uid  = isset( $_POST['user_id'] ) ? (int) $_POST['user_id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification
		self::pruefen( 'hkl_v_status_' . $uid );
		$jahr = (int) self::p( 'jahr' );
		$st   = self::p( 'status' );
		if ( ! get_userdata( $uid ) || $jahr < 2000 || $jahr > 2100 || ! array_key_exists( $st, self::stati() ) ) {
			self::zurueck( 'fehlt' );
		}
		self::status_setzen( $uid, $jahr, $st );
		self::lauf( get_userdata( $uid ) );
		self::zurueck( 'ok', 'hkl-m-' . $uid );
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
		$heute = current_time( 'Y-m-d' );
		$jahr  = (int) current_time( 'Y' );
		$wahl  = isset( $_GET['jahr'] ) ? (int) $_GET['jahr'] : $jahr; // phpcs:ignore WordPress.Security.NonceVerification
		$wahl  = ( $wahl >= 2000 && $wahl <= $jahr + 1 ) ? $wahl : $jahr;
		$std   = self::std();
		$msg   = isset( $_GET['hkl_msg'] ) ? sanitize_key( $_GET['hkl_msg'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$farbe = array( 'aktiv' => '#2e7d32', 'pausiert' => '#1565c0', 'ausgetreten' => '#757575', '' => '#9e9e9e' );
		$kurz  = array( 'aktiv' => 'Aktiv', 'pausiert' => 'Pausiert', 'ausgetreten' => 'Ehemalig', '' => 'Kein Mitglied' );

		$css = '.hkl-vs{color:#1f1f1f!important;max-width:1040px;font-size:15px;line-height:1.45}'
			. '.hkl-vs *{position:static!important;float:none!important;color:inherit;box-sizing:border-box}'
			. '.hkl-vs h3{margin:22px 0 10px!important;font-size:1.1em!important;color:#1f1f1f!important}'
			. '.hkl-vs .karte{background:#fff;border:1px solid #e2e5e9;border-radius:12px;padding:14px 16px;margin:0 0 14px}'
			. '.hkl-vs .kopfzeile{display:flex;flex-wrap:wrap;gap:10px;align-items:center;justify-content:flex-end;margin:-6px 0 12px}.hkl-vs .kopfzeile h2{margin:0!important;font-size:1.35em!important}'
			. '.hkl-vs .kpis{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:10px;margin:0 0 14px}.hkl-vs .kpis .karte{margin:0}.hkl-vs .kpis .t{font-size:12px;color:#666!important;text-transform:uppercase;letter-spacing:.04em}.hkl-vs .kpis b{display:block;font-size:1.35em;margin-top:2px}.hkl-vs .kpis small{display:block;margin-top:2px}'
			. '.hkl-vs .balken{height:8px;background:#eceff1;border-radius:4px;overflow:hidden;margin-top:8px}.hkl-vs .balken i{display:block;height:100%;background:#2e7d32}'
			. '.hkl-vs .tabs{display:flex;gap:4px;border-bottom:2px solid #e2e5e9;margin:0 0 14px;overflow-x:auto}.hkl-vs .tabs button{background:none!important;color:#555!important;border:0!important;border-bottom:3px solid transparent!important;border-radius:0;padding:10px 14px;font-size:15px;font-weight:600;margin-bottom:-2px;white-space:nowrap}.hkl-vs .tabs button.an{color:#1f1f1f!important;border-bottom-color:#1565c0!important}'
			. '.hkl-vs .tab{display:none}.hkl-vs .tab.an{display:block}'
			. '.hkl-vs input,.hkl-vs select,.hkl-vs textarea{background:#fff!important;color:#1f1f1f!important;border:1px solid #c4c9cf!important;border-radius:6px;padding:6px 8px;font-size:14px;max-width:100%}'
			. '.hkl-vs button,.hkl-vs .knopf{background:#1f1f1f!important;color:#fff!important;border:0!important;border-radius:6px;padding:7px 12px;font-size:13px;cursor:pointer;text-decoration:none;display:inline-block;line-height:1.2}'
			. '.hkl-vs button.hell,.hkl-vs .knopf.hell{background:#eceff1!important;color:#1f1f1f!important}.hkl-vs button.gruen{background:#2e7d32!important}.hkl-vs button.rot{background:#fff!important;color:#c62828!important;border:1px solid #c62828!important}'
			. '.hkl-vs .liste{background:#fff;border:1px solid #e2e5e9;border-radius:12px;overflow:hidden}'
			. '.hkl-vs .zeile-k{display:grid;grid-template-columns:minmax(0,1fr) 110px 100px 100px 100px;gap:8px;align-items:center;padding:10px 14px}'
			. '.hkl-vs .liste .kopf{background:#f6f8fa;font-size:12px;color:#666!important;text-transform:uppercase;letter-spacing:.03em;font-weight:600}'
			. '.hkl-vs details.m{border-top:1px solid #eef0f2}.hkl-vs details.m>summary{cursor:pointer;list-style:none}.hkl-vs details.m>summary::-webkit-details-marker{display:none}.hkl-vs details.m>summary:hover{background:#fafbfc}.hkl-vs details.m[open]>summary{background:#f1f6fd}'
			. '.hkl-vs .gruppe{background:#f6f8fa;border-top:1px solid #e2e5e9;padding:8px 14px;font-size:13px;font-weight:700;color:#555!important}'
			. '.hkl-vs .r{text-align:right;white-space:nowrap;font-variant-numeric:tabular-nums}.hkl-vs .offen{color:#c62828!important;font-weight:700}.hkl-vs .ok{color:#2e7d32!important}.hkl-vs small,.hkl-vs .grau{color:#666!important}'
			. '.hkl-vs .st{display:inline-block;font-size:12px;font-weight:600;border-radius:10px;padding:2px 9px;color:#fff!important}'
			. '.hkl-vs .badge{display:inline-block;font-size:11px;border-radius:10px;padding:1px 7px;background:#eceff1;margin-left:4px;font-weight:500}.hkl-vs .badge.erm{background:#fff3cd}'
			. '.hkl-vs .innen{padding:6px 14px 16px;background:#fbfcfd}.hkl-vs table{width:100%;border-collapse:collapse;margin:6px 0 12px}.hkl-vs td,.hkl-vs th{padding:7px 6px;border-bottom:1px solid #eef0f2;text-align:left;vertical-align:top;font-size:14px}.hkl-vs th{font-size:12px;color:#666!important;font-weight:600}'
			. '.hkl-vs td form{display:inline}.hkl-vs .zeile{display:flex;flex-wrap:wrap;gap:8px;align-items:flex-end;margin:6px 0}.hkl-vs .zeile label{display:flex;flex-direction:column;font-size:12px;color:#555!important;gap:2px}'
			. '.hkl-vs .msg{background:#eef6ee;border:1px solid #b9dcb9;border-radius:8px;padding:9px 12px;margin-bottom:12px}.hkl-vs .msg.f{background:#fdecea;border-color:#f5c2c0}'
			. '.hkl-vs .box{background:#f6f8fa;border-radius:8px;padding:12px;margin:10px 0}.hkl-vs .wahl{max-height:220px;overflow:auto;columns:2 220px;background:#fff;border:1px solid #ddd;border-radius:6px;padding:8px;font-size:14px}.hkl-vs .wahl label{display:block}'
			. '.hkl-vs details.aktion{display:inline-block}.hkl-vs details.aktion>summary{display:inline;cursor:pointer;color:#1565c0!important;font-size:13px}'
			. '.hkl-vs .stwahl{display:flex;flex-wrap:wrap;gap:6px;align-items:center;margin:4px 0 10px}.hkl-vs .stwahl button{background:#fff!important;color:#1f1f1f!important;border:1px solid #c4c9cf!important}.hkl-vs .stwahl button.an{color:#fff!important}'
			. '.hkl-vs .werkzeug{display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin:0 0 10px}.hkl-vs .werkzeug input[type=search]{flex:1;min-width:180px}'
			. '.hkl-vs .tabelle{overflow-x:auto;-webkit-overflow-scrolling:touch}'
			. HKL_Jahresrechnung::css()
			. '.hkl-vs .gutschrift{color:#2e7d32!important;font-weight:600}'
			. '@media(max-width:700px){.hkl-vs .zeile-k{grid-template-columns:minmax(0,1fr) 84px 92px;padding:10px}.hkl-vs .mob-weg{display:none!important}.hkl-vs .kpis{grid-template-columns:1fr 1fr;gap:8px}.hkl-vs .kpis .karte{padding:10px 12px}.hkl-vs .kpis b{font-size:1.1em}.hkl-vs .kpis small{font-size:12px}.hkl-vs .innen{padding:6px 10px 14px}.hkl-vs td,.hkl-vs th{padding:6px 4px;font-size:13px}.hkl-vs .stwahl button{padding:6px 9px}}';

		$html = '<style>' . $css . '</style><div class="hkl-vs">';
		$meld = array(
			'ok'            => array( 'Gespeichert.', true ),
			'einst'         => array( 'Einstellungen gespeichert.', true ),
			'betrag'        => array( 'Bitte einen gültigen Betrag eingeben.', false ),
			'neu_fehlt'     => array( 'Bitte Bezeichnung, Betrag und mindestens ein Mitglied angeben.', false ),
			'fehlt'         => array( 'Eintrag nicht gefunden.', false ),
			'buchung_ok'    => array( 'Buchung erfasst.', true ),
			'buchung_weg'   => array( 'Buchung gelöscht.', true ),
			'buchung_fehlt' => array( 'Bitte Datum, Kategorie und einen Betrag grösser als 0 angeben.', false ),
			'bilanz_ok'     => array( 'Bilanzwerte gespeichert.', true ),
		);
		$meld += HKL_Jahresrechnung::meldungen();
		$meld += HKL_Abgleich::meldungen();
		$meld += HKL_Willkommen::meldungen();
		$meld_n = isset( $_GET['hkl_n'] ) ? (int) $_GET['hkl_n'] : 0; // phpcs:ignore WordPress.Security.NonceVerification
		if ( isset( $meld[ $msg ] ) ) {
			$html .= '<div class="msg' . ( $meld[ $msg ][1] ? '' : ' f' ) . '">' . esc_html( sprintf( $meld[ $msg ][0], $meld_n ) ) . '</div>';
		} elseif ( preg_match( '/^neu_(\d+)$/', $msg, $m ) ) {
			$html .= '<div class="msg">' . (int) $m[1] . ' Posten erfasst.</div>';
		} elseif ( preg_match( '/^gut_(\d+)$/', $msg, $m ) ) {
			$html .= '<div class="msg">' . (int) $m[1] . ' Gutschrift(en) erfasst. Sie erscheinen bei den Mitgliedern unter «Meine Zahlungen».</div>';
		}

		// Daten pro Mitglied für das gewählte Jahr.
		$personen = self::personen();
		$bekannt  = array();
		$zeilen   = array();
		$sum      = array( 'soll' => 0, 'ist' => 0, 'rest' => 0 );
		$anz      = array( 'aktiv' => 0, 'pausiert' => 0, 'ausgetreten' => 0, '' => 0 );
		foreach ( $personen as $u ) {
			$email             = strtolower( $u->user_email );
			$bekannt[ $email ] = true;
			$rs                = isset( $posten[ $email ] ) ? $posten[ $email ] : array();
			$st                = self::status_im_jahr( $u, $wahl );
			list( $soll, $ist, $rest ) = self::beitraege_jahr( $u, $rs, $wahl );
			$offen_alle        = 0;
			foreach ( $rs as $r ) {
				$offen_alle += $r->bezahlt_am ? 0 : (float) $r->betrag;
			}
			if ( '' === $st && ! $soll && ! $offen_alle && ! array_intersect( HKL_Kasse::mitglied_rollen(), (array) $u->roles ) ) {
				continue; // z.B. Administrator ohne Mitgliedschaft
			}
			$anz[ $st ]++;
			$sum['soll'] += $soll;
			$sum['ist']  += $ist;
			$sum['rest'] += $rest;
			$zeilen[]     = array( $u, $st, $soll, $ist, $rest, $offen_alle, $rs );
		}
		$ueber   = HKL_Kasse::ueberfaellig();
		$rech    = HKL_Kasse::rechnung( $wahl );
		$quote   = $sum['soll'] > 0 ? min( 100, round( $sum['ist'] / $sum['soll'] * 100 ) ) : 0;
		$bericht = add_query_arg( array( 'hkl_jahresbericht' => (int) $wahl, '_wpnonce' => wp_create_nonce( 'hkl_jahresbericht' ) ), home_url( '/' ) );

		// Kopf: Jahr und Jahresrechnung.
		$html .= '<div class="kopfzeile">' . HKL_Kasse::jahr_wahl( $wahl ) . '<a class="knopf hell" href="' . esc_url( $bericht ) . '" target="_blank" rel="noopener">📄 Jahresrechnung ' . (int) $wahl . '</a></div>';

		// Kennzahlen.
		$html .= '<div class="kpis">';
		$html .= '<div class="karte"><span class="t">Mitgliederbeiträge ' . (int) $wahl . '</span><b>' . esc_html( HKL_Zahlungen::chf( $sum['ist'] ) ) . '</b><small>bezahlt von <strong>' . esc_html( HKL_Zahlungen::chf( $sum['soll'] ) ) . '</strong> erwartet</small><div class="balken"><i style="width:' . (int) $quote . '%"></i></div>'
			. '<small>Noch offen: <span class="' . ( $sum['soll'] - $sum['ist'] > 0 ? 'offen' : 'ok' ) . '">' . esc_html( HKL_Zahlungen::chf( $sum['soll'] - $sum['ist'] ) ) . '</span>' . ( $sum['rest'] > 0 ? ' · davon noch nicht verrechnet ' . esc_html( HKL_Zahlungen::chf( $sum['rest'] ) ) : '' ) . '</small></div>';
		$html .= '<div class="karte"><span class="t">Mitglieder ' . (int) $wahl . '</span><b>' . (int) $anz['aktiv'] . ' aktiv</b><small>' . (int) $anz['pausiert'] . ' pausiert · ' . (int) $anz['ausgetreten'] . ' ehemalig</small></div>';
		$html .= '<div class="karte"><span class="t">Überfällig (heute)</span><b class="' . ( $ueber ? 'offen' : 'ok' ) . '">' . ( $ueber ? esc_html( HKL_Zahlungen::chf( array_sum( wp_list_pluck( $ueber, 'betrag' ) ) ) ) : '✓ nichts' ) . '</b><small>' . count( $ueber ) . ' Rechnungen</small></div>';
		$html .= '<div class="karte"><span class="t">Ergebnis ' . (int) $wahl . '</span><b class="' . ( $rech['ergebnis'] >= 0 ? 'ok' : 'offen' ) . '">' . esc_html( HKL_Zahlungen::chf( $rech['ergebnis'] ) ) . '</b><small>Einnahmen ' . esc_html( HKL_Zahlungen::chf( $rech['total_e'] ) ) . ' · Ausgaben ' . esc_html( HKL_Zahlungen::chf( $rech['total_a'] ) ) . '</small></div>';
		$html .= '</div>';
		$html .= HKL_Jahresrechnung::diagramm( $wahl );

		// Reiter.
		$ab_n  = (int) $GLOBALS['wpdb']->get_var( 'SELECT COUNT(*) FROM ' . HKL_Abgleich::table() . " WHERE status IN ('offen','vorschlag','pruefen')" ); // phpcs:ignore WordPress.DB
		$html .= '<div class="tabs" role="tablist"><button type="button" data-tab="mitglieder" class="an">👥 Mitglieder</button><button type="button" data-tab="ueberfaellig">⚠️ Überfällig' . ( $ueber ? ' (' . count( $ueber ) . ')' : '' ) . '</button><button type="button" data-tab="kasse">📒 Einnahmen &amp; Ausgaben</button><button type="button" data-tab="ab">💳 Zahlungseingänge' . ( $ab_n ? ' (' . (int) $ab_n . ')' : '' ) . '</button><button type="button" data-tab="jr">🧾 Jahresrechnung</button><button type="button" data-tab="posten">➕ Posten / Gutschrift</button><button type="button" data-tab="wk">✉️ Willkommensmail</button><button type="button" data-tab="einst">⚙️ Einstellungen</button></div>';

		/* --- Reiter Mitglieder --- */
		$html .= '<div class="tab an" id="tab-mitglieder">';
		$html .= '<div class="werkzeug"><input type="search" id="hkl-such" placeholder="🔍 Name, E-Mail oder Telefon"><label><input type="checkbox" id="hkl-nuroffen"> nur mit offenen Beträgen</label></div>';
		$html .= '<div class="liste" id="hkl-liste"><div class="zeile-k kopf"><span>Name</span><span>Status ' . (int) $wahl . '</span><span class="r mob-weg">Erwartet</span><span class="r mob-weg">Bezahlt</span><span class="r">Offen total</span></div>';
		$gruppen = array(
			'aktiv'       => 'Aktiv',
			'pausiert'    => 'Pausiert / inaktiv',
			'ausgetreten' => 'Ehemalig',
			''            => 'Kein Mitglied in ' . (int) $wahl,
		);
		foreach ( $gruppen as $gk => $gname ) {
			$in = array_filter(
				$zeilen,
				function ( $z ) use ( $gk ) {
					return $z[1] === $gk;
				}
			);
			if ( ! $in ) {
				continue;
			}
			$zu    = 'aktiv' !== $gk;
			$html .= '<div class="gruppe" data-gruppe="' . esc_attr( $gk ) . '">' . esc_html( $gname ) . ' (' . count( $in ) . ')' . ( $zu ? ' <a href="#" class="hkl-gr-auf" style="font-weight:500;color:#1565c0!important;margin-left:6px">anzeigen</a>' : '' ) . '</div>';
			foreach ( $in as $z ) {
				list( $u, $st, $soll, $ist, $rest, $offen_alle, $rs ) = $z;
				$email = strtolower( $u->user_email );
				$tel   = (string) get_user_meta( $u->ID, 'hkl_telefon', true );
				$ind   = get_user_meta( $u->ID, self::META_BEITRAG, true );
				$erm   = '' !== $ind && false !== $ind;
				$proz  = (float) get_user_meta( $u->ID, self::META_PROZENT, true );
				$such  = strtolower( self::name( $u ) . ' ' . $email . ' ' . preg_replace( '/\s+/', '', $tel ) );
				$html .= '<details class="m" id="hkl-m-' . (int) $u->ID . '" data-such="' . esc_attr( $such ) . '" data-offen="' . ( $offen_alle > 0 ? 1 : 0 ) . '" data-gruppe="' . esc_attr( $gk ) . '"' . ( $zu ? ' hidden' : '' ) . '>';
				$html .= '<summary class="zeile-k"><span><strong>' . esc_html( self::name( $u ) ) . '</strong>';
				if ( $erm ) {
					$html .= '<span class="badge erm">' . esc_html( HKL_Zahlungen::chf( $ind ) ) . '</span>';
				} elseif ( $proz > 0 ) {
					$html .= '<span class="badge erm">−' . esc_html( self::prozent_text( $proz ) ) . '</span>';
				}
				if ( 'jahr' !== HKL_Kasse::rhythmus( $u->ID ) ) {
					$html .= '<span class="badge">' . esc_html( HKL_Kasse::rhythmus_kurz( HKL_Kasse::rhythmus( $u->ID ) ) ) . '</span>';
				}
				$html .= '</span><span><span class="st" style="background:' . esc_attr( $farbe[ $st ] ) . '">' . esc_html( $kurz[ $st ] ) . '</span></span>';
				$html .= '<span class="r mob-weg">' . ( $soll ? esc_html( HKL_Zahlungen::chf( $soll ) ) : '–' ) . '</span><span class="r mob-weg">' . ( $ist ? esc_html( HKL_Zahlungen::chf( $ist ) ) : '–' ) . '</span>';
				$html .= '<span class="r ' . ( $offen_alle > 0 ? 'offen' : 'ok' ) . '">' . ( $offen_alle > 0 ? esc_html( HKL_Zahlungen::chf( $offen_alle ) ) : '✓' ) . '</span></summary>';

				$html .= '<div class="innen">';
				$html .= '<p class="grau" style="margin:6px 0 8px">' . ( $tel ? '📞 <a href="tel:' . esc_attr( preg_replace( '/[^\d+]/', '', $tel ) ) . '">' . esc_html( $tel ) . '</a> · ' : '' ) . '✉️ <a href="mailto:' . esc_attr( $email ) . '">' . esc_html( $email ) . '</a>' . ( self::eintritt( $u->ID ) ? ' · Eintritt ' . esc_html( self::datum( self::eintritt( $u->ID ) ) ) : '' ) . '</p>';

				// Status für das gewählte Jahr.
				$html .= self::form_start( 'hkl_v_status', 'hkl_v_status_' . $u->ID ) . '<input type="hidden" name="user_id" value="' . (int) $u->ID . '"><input type="hidden" name="jahr" value="' . (int) $wahl . '"><div class="stwahl"><small>Status ' . (int) $wahl . ':</small>';
				foreach ( array( 'aktiv', 'pausiert', 'ausgetreten', '' ) as $sk ) {
					$html .= '<button name="status" value="' . esc_attr( $sk ) . '"' . ( $sk === $st ? ' class="an" style="background:' . esc_attr( $farbe[ $sk ] ) . '!important;border-color:' . esc_attr( $farbe[ $sk ] ) . '!important"' : '' ) . '>' . esc_html( $kurz[ $sk ] ) . '</button>';
				}
				$html .= '<small>gilt ab ' . (int) $wahl . ', bis du es wieder änderst</small></div></form>';

				// Beiträge und Posten.
				$sichtbar = array_values(
					array_filter(
						$rs,
						function ( $r ) use ( $wahl ) {
							return ! $r->bezahlt_am || (int) substr( (string) $r->faellig, 0, 4 ) === $wahl || (int) substr( (string) $r->bezahlt_am, 0, 4 ) === $wahl;
						}
					)
				);
				if ( $rest > 0 ) {
					$html .= '<p class="grau" style="margin:0 0 4px">Noch nicht verrechnet: ' . esc_html( HKL_Zahlungen::chf( $rest ) ) . ' (Raten folgen automatisch).</p>';
				}
				if ( $sichtbar ) {
					$html .= '<div class="tabelle"><table><thead><tr><th>Posten</th><th class="mob-weg">Fällig</th><th class="r">Betrag</th><th>Status</th><th></th></tr></thead><tbody>';
					foreach ( $sichtbar as $r ) {
						$f     = self::form_start( 'hkl_v_posten', 'hkl_v_posten_' . $r->id ) . '<input type="hidden" name="id" value="' . (int) $r->id . '">';
						$ueb   = ! $r->bezahlt_am && $r->faellig && $r->faellig < $heute;
						$html .= '<tr><td>' . esc_html( $r->bezeichnung ) . ( $r->notiz ? '<br><small>' . esc_html( $r->notiz ) . '</small>' : '' ) . '</td>';
						$html .= '<td class="mob-weg">' . esc_html( self::datum( $r->faellig ) ) . ( $ueb ? ' <small class="offen">überfällig</small>' : '' ) . '</td>';
						$gs    = (float) $r->betrag < 0;
						$html .= '<td class="r' . ( $gs ? ' gutschrift' : '' ) . '">' . ( $gs ? 'Gutschrift ' . esc_html( HKL_Zahlungen::chf( abs( (float) $r->betrag ) ) ) : esc_html( HKL_Zahlungen::chf( $r->betrag ) ) ) . '</td>';
						$html .= '<td>' . ( $r->bezahlt_am ? '<span class="ok">✅ ' . esc_html( self::datum( $r->bezahlt_am ) ) . '</span>' : ( $gs ? '⏳ noch nicht ausbezahlt' : '⏳ offen' ) ) . '</td><td style="min-width:150px">';
						if ( $r->bezahlt_am ) {
							$html .= $f . '<button class="hell" name="was" value="offen">Auf offen</button></form> ';
						} else {
							$html .= $f . '<button class="gruen" name="was" value="bezahlt">' . ( $gs ? '✓ Ausbezahlt / verrechnet' : '✓ Bezahlt' ) . '</button></form> ';
							$html .= '<details class="aktion"><summary>Ändern</summary><div class="box">' . $f
								. '<div class="zeile"><label>' . ( $gs ? 'Gutschrift' : 'Neuer Betrag' ) . ' CHF<input name="betrag" inputmode="decimal" size="8" value="' . esc_attr( number_format( abs( (float) $r->betrag ), 2, '.', '' ) ) . '"></label>'
								. '<label>Notiz<input name="notiz" size="22" value="' . esc_attr( $r->notiz ) . '"></label></div>'
								. '<div class="zeile"><button name="was" value="aendern">Betrag speichern</button><button class="hell" name="was" value="erlassen">Ganz erlassen</button>'
								. '<button class="rot" name="was" value="loeschen" onclick="return confirm(\'Posten endgültig löschen?\')">Löschen</button></div></form></div></details>';
						}
						$html .= '</td></tr>';
					}
					$html .= '</tbody></table></div>';
				} else {
					$html .= '<p class="grau">Keine Posten in ' . (int) $wahl . '.</p>';
				}

				// Beitrag und Angaben.
				$html .= '<details class="aktion"><summary>⚙️ Ermässigung und Zahlungsrhythmus</summary><div class="box">' . self::form_start( 'hkl_v_mitglied', 'hkl_v_mitglied_' . $u->ID ) . '<input type="hidden" name="user_id" value="' . (int) $u->ID . '">';
				$html .= '<div class="zeile"><label>Ermässigung %<input name="prozent" inputmode="decimal" size="5" value="' . esc_attr( $proz > 0 ? self::prozent_text( $proz ) : '' ) . '" placeholder="z.B. 50"></label>';
				$html .= '<label>Grund<input name="notiz" size="18" value="' . esc_attr( get_user_meta( $u->ID, self::META_NOTIZ, true ) ) . '" placeholder="z.B. Student"></label>';
				$html .= '<label>Zahlt<select name="rhythmus">';
				foreach ( array( 'jahr' => 'jährlich', 'semester' => 'halbjährlich', 'quartal' => 'vierteljährlich' ) as $k => $l ) {
					$html .= '<option value="' . esc_attr( $k ) . '"' . selected( HKL_Kasse::rhythmus( $u->ID ), $k, false ) . '>' . esc_html( $l ) . '</option>';
				}
				$html .= '</select></label>';
				$html .= '<label>Eintritt<input type="date" name="eintritt" value="' . esc_attr( self::eintritt( $u->ID ) ) . '"></label></div>';
				$html .= '<div class="zeile"><label style="flex-direction:row;gap:6px;font-size:13px"><input type="checkbox" name="anpassen" value="1" checked> offenen Jahresbeitrag ' . (int) $jahr . ' gleich anpassen</label><button>Speichern</button></div></form></div></details>';
				$html .= '</div></details>';
			}
		}
		$html .= '</div>';

		// Posten ohne Benutzerkonto.
		$ohne = array_diff_key( $posten, $bekannt );
		if ( $ohne ) {
			$html .= '<h3>Posten ohne Benutzerkonto</h3><p class="grau">Diese E-Mail-Adressen haben (noch) kein Konto. Sobald ein Konto mit derselben Adresse besteht, erscheinen die Posten beim Mitglied.</p><div class="karte"><table><tbody>';
			foreach ( $ohne as $email => $rs ) {
				foreach ( $rs as $r ) {
					$f     = self::form_start( 'hkl_v_posten', 'hkl_v_posten_' . $r->id ) . '<input type="hidden" name="id" value="' . (int) $r->id . '">';
					$html .= '<tr><td>' . esc_html( $email ) . '</td><td>' . esc_html( $r->bezeichnung ) . '</td><td class="r">' . esc_html( HKL_Zahlungen::chf( $r->betrag ) ) . '</td><td>' . ( $r->bezahlt_am ? '✅ ' . esc_html( self::datum( $r->bezahlt_am ) ) : $f . '<button class="gruen" name="was" value="bezahlt">✓ Bezahlt</button></form> ' . $f . '<button class="rot" name="was" value="loeschen" onclick="return confirm(\'Posten löschen?\')">Löschen</button></form>' ) . '</td></tr>';
				}
			}
			$html .= '</tbody></table></div>';
		}
		$html .= '</div>';

		/* --- Reiter Überfällig --- */
		$html .= '<div class="tab" id="tab-ueberfaellig"><div class="karte">' . HKL_Kasse::abschnitt_ueberfaellig( $wahl ) . '</div></div>';

		/* --- Reiter Einnahmen & Ausgaben --- */
		$html .= '<div class="tab" id="tab-kasse"><div class="karte">' . HKL_Kasse::abschnitt_buchungen( $wahl ) . '</div></div>';

		/* --- Reiter Jahresrechnung --- */
		$html .= '<div class="tab" id="tab-ab"><div class="karte">' . HKL_Abgleich::abschnitt() . '</div></div>';
		$html .= '<div class="tab" id="tab-wk"><div class="karte">' . HKL_Willkommen::abschnitt() . '</div></div>';
		$html .= '<div class="tab" id="tab-jr"><div class="karte">' . HKL_Jahresrechnung::abschnitt( $wahl ) . '</div></div>';

		/* --- Reiter Posten erfassen --- */
		$html .= '<div class="tab" id="tab-posten"><div class="karte"><h3 id="hkl-neu" style="margin-top:0!important">Bestellung, anderen Posten oder Gutschrift erfassen</h3>' . self::form_start( 'hkl_v_neu', 'hkl_v_neu' );
		$html .= '<div class="stwahl"><label style="flex-direction:row;gap:6px;display:flex;align-items:center"><input type="radio" name="art" value="rechnung" checked> 🧾 Rechnung (Mitglied bezahlt)</label><label style="flex-direction:row;gap:6px;display:flex;align-items:center"><input type="radio" name="art" value="gutschrift"> 💚 Gutschrift (Verein schuldet dem Mitglied, z. B. Rückzahlung oder Entlohnung)</label></div>';
		$html .= '<div class="zeile"><label>Bezeichnung<input name="bezeichnung" size="28" placeholder="z.B. Maske Sammelbestellung 03/2027" required></label><label>Betrag CHF (pro Person)<input name="betrag" inputmode="decimal" size="8" required></label><label>Fällig<input type="date" name="faellig" value="' . esc_attr( gmdate( 'Y-m-d', strtotime( $heute . ' +30 days' ) ) ) . '"></label><label>Notiz<input name="notiz" size="18" placeholder="z.B. Grösse M"></label></div>';
		$html .= '<p style="margin:8px 0 4px"><strong>Für wen?</strong> <small>(mehrere möglich)</small> <input type="search" id="hkl-wahl-such" placeholder="filtern" style="margin-left:8px"></p><div class="wahl" id="hkl-wahl">';
		foreach ( $zeilen as $z ) {
			if ( in_array( $z[1], array( 'aktiv', 'pausiert' ), true ) ) {
				$html .= '<label data-such="' . esc_attr( strtolower( self::name( $z[0] ) ) ) . '"><input type="checkbox" name="mitglieder[]" value="' . (int) $z[0]->ID . '"> ' . esc_html( self::name( $z[0] ) ) . '</label>';
			}
		}
		$html .= '</div><div class="zeile"><button>Posten erfassen</button></div></form></div></div>';

		/* --- Reiter Einstellungen --- */
		$ab    = (int) get_option( self::OPT_AB );
		$fa    = explode( '-', (string) get_option( self::OPT_FAELLIG, '01-31' ) );
		$exp   = wp_nonce_url( admin_url( 'admin-post.php?action=hkl_v_export' ), 'hkl_v_export' );
		$html .= '<div class="tab" id="tab-einst"><div class="karte"><h3 id="hkl-einst" style="margin-top:0!important">Jahresbeitrag (automatisch)</h3>';
		$html .= '<p style="margin:0 0 8px">' . ( $ab > $jahr ? 'Die Beitragsrechnungen werden ab dem <strong>1. Januar ' . (int) $ab . '</strong> automatisch für alle aktiven Mitglieder erstellt.' : 'Die Beitragsrechnungen werden automatisch für alle aktiven Mitglieder erstellt (jährlich oder in Raten), neue Mitglieder erhalten ihren Beitrag beim Eintritt.' ) . ' Pausierte und ehemalige Mitglieder erhalten keine. Mitglieder mit 100 % Ermässigung (z. B. Ehrenmitglieder) erhalten eine Rechnung über CHF 0, die gleich als erledigt gilt, und die Jahresrechnungs-Mail ohne Zahlungsteil.</p>';
		$html .= self::form_start( 'hkl_v_einstellungen', 'hkl_v_einstellungen' ) . '<div class="zeile">';
		$html .= '<label>Standard-Jahresbeitrag CHF<input name="std" size="8" value="' . esc_attr( number_format( $std, 2, '.', '' ) ) . '"></label>';
		$html .= '<label>Fällig am (TT.MM.)<input name="faellig" size="6" value="' . esc_attr( ( isset( $fa[1] ) ? $fa[1] : '31' ) . '.' . $fa[0] . '.' ) . '"></label>';
		$html .= '<label>Automatik ab Jahr<input name="ab" type="number" min="2020" max="2100" style="width:90px" value="' . (int) $ab . '"></label>';
		$html .= '<label style="flex-direction:row;gap:6px;font-size:13px;align-items:center"><input type="checkbox" name="prorata" value="1"' . checked( (bool) get_option( self::OPT_PRORATA, '1' ), true, false ) . '> Eintritt unter dem Jahr: anteilig</label>';
		$html .= '<button>Speichern</button></div></form>';
		$html .= '<h3>Export</h3><p><a class="knopf" href="' . esc_url( add_query_arg( 'art', 'posten', $exp ) ) . '">Alle Posten (CSV)</a> <a class="knopf" href="' . esc_url( add_query_arg( 'art', 'mitglieder', $exp ) ) . '">Mitgliederliste (CSV)</a> <small class="grau">Öffnen mit Google Sheets: Datei › Importieren.</small></p></div></div>';

		$html .= '<script>(function(){var r=document.querySelector(".hkl-vs");'
			. 'function zeige(t){r.querySelectorAll(".tabs button").forEach(function(b){b.classList.toggle("an",b.dataset.tab===t);});r.querySelectorAll(".tab").forEach(function(x){x.classList.toggle("an",x.id==="tab-"+t);});try{sessionStorage.setItem("hkl-tab",t);}catch(e){}}'
			. 'r.querySelectorAll(".tabs button").forEach(function(b){b.addEventListener("click",function(){zeige(b.dataset.tab);});});'
			. 'var s=document.getElementById("hkl-such"),o=document.getElementById("hkl-nuroffen");function f(){var q=s.value.toLowerCase().replace(/\s+/g," ").trim();r.querySelectorAll("#hkl-liste details.m").forEach(function(d){var z=true;if(q){q.split(" ").forEach(function(w){if(d.dataset.such.indexOf(w)<0&&d.dataset.such.replace(/\s/g,"").indexOf(w)<0)z=false;});}else if(d.dataset.gruppe!=="aktiv"&&!d.dataset.auf){z=false;}if(o.checked&&d.dataset.offen!=="1")z=false;d.hidden=!z;});}'
			. 's.addEventListener("input",f);o.addEventListener("change",f);'
			. 'r.querySelectorAll(".hkl-gr-auf").forEach(function(a){a.addEventListener("click",function(e){e.preventDefault();var g=a.parentNode.dataset.gruppe,auf=a.textContent==="anzeigen";r.querySelectorAll("#hkl-liste details.m").forEach(function(d){if(d.dataset.gruppe===g){if(auf){d.dataset.auf="1";}else{delete d.dataset.auf;}}});a.textContent=auf?"ausblenden":"anzeigen";f();});});'
			. 'var w=document.getElementById("hkl-wahl-such");if(w){w.addEventListener("input",function(){var q=w.value.toLowerCase();document.querySelectorAll("#hkl-wahl label").forEach(function(l){l.style.display=l.dataset.such.indexOf(q)<0?"none":"";});});}'
			. 'function oeffne(h){var el=h&&h.length>1?document.querySelector(h):null;if(!el)return false;var t=el.closest(".tab");if(t)zeige(t.id.slice(4));if(el.matches("details.m")){el.hidden=false;el.dataset.auf="1";el.open=true;}setTimeout(function(){el.scrollIntoView({block:"start"});},50);return true;}'
			. 'r.addEventListener("click",function(e){var a=e.target.closest("a.hkl-zu-m");if(a){e.preventDefault();oeffne(a.getAttribute("href"));}});'
			. 'if(!oeffne(location.hash)){var g=null;try{g=sessionStorage.getItem("hkl-tab");}catch(e){}if(g&&document.getElementById("tab-"+g))zeige(g);}})();</script>';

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
