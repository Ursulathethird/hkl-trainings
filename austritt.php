<?php
/**
 * Austritt per persönlichem Link (Platzhalter {abmeldelink} in der Jahresrechnungs-Mail).
 *
 * Der Link öffnet nur eine Bestätigungsseite (Mailprogramme rufen Links teils automatisch auf).
 * Erst ein Klick auf «Austritt bestätigen» löscht das Benutzerkonto. Der Link braucht kein Login und
 * keine gespeicherten Daten: Er wird aus Konto-ID und E-Mail mit einem geheimen Schlüssel berechnet und
 * stört den Anmeldelink nicht. Bezahlte Posten bleiben für die Buchhaltung erhalten. Offene Beitragsrechnungen
 * des laufenden und kommenden Jahres ohne Teilzahlung werden storniert, alles andere steht in der Mail. Der Kassier bekommt bei jedem Austritt eine Mail.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class HKL_Austritt {

	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'seite' ), 5 );
	}

	private static function token( $u ) {
		return substr( hash_hmac( 'sha256', 'austritt|' . $u->ID . '|' . strtolower( $u->user_email ), wp_salt( 'auth' ) ), 0, 32 );
	}

	/** Persönlicher Austrittslink eines Mitglieds. */
	public static function url( $u ) {
		$u = $u instanceof WP_User ? $u : get_userdata( (int) $u );
		if ( ! $u ) {
			return '';
		}
		return add_query_arg(
			array(
				'hkl_austritt' => (int) $u->ID,
				'k'            => self::token( $u ),
			),
			home_url( '/' )
		);
	}

	/** Vorstand, Kassier und Administratoren können sich nicht über den Link löschen. */
	public static function geschuetzt( $u ) {
		$rollen = array( 'administrator', 'editor', HKL_Trainings::ROLE_VS, 'hkl_kassier' );
		return (bool) array_intersect( $rollen, (array) $u->roles ) || user_can( $u, 'edit_posts' ) || user_can( $u, HKL_Zahlungen::CAP );
	}

	private static function ausgabe( $titel, $inhalt ) {
		nocache_headers();
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		echo '<!DOCTYPE html><html lang="de-CH"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>' . esc_html( $titel ) . ' – ' . esc_html( get_bloginfo( 'name' ) ) . '</title>';
		echo '<style>body{font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif;background:#f3f3f3;margin:0;padding:24px;color:#1d2228}.k{max-width:520px;margin:40px auto;background:#fff;border-radius:10px;padding:24px 28px;box-shadow:0 1px 4px rgba(0,0,0,.08)}h1{font-size:1.4em;margin:0 0 12px}button{background:#b3261e;color:#fff;border:0;border-radius:6px;padding:10px 18px;font-size:1em;cursor:pointer}a.z{display:inline-block;margin-left:12px;color:#1d2228}label{display:block;margin:14px 0}</style></head><body><div class="k">';
		echo '<h1>' . esc_html( $titel ) . '</h1>' . $inhalt; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<p style="margin-top:22px"><small><a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html( get_bloginfo( 'name' ) ) . '</a></small></p></div></body></html>';
		exit;
	}

	public static function seite() {
		if ( ! isset( $_GET['hkl_austritt'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$id  = (int) $_GET['hkl_austritt']; // phpcs:ignore WordPress.Security.NonceVerification
		$k   = isset( $_GET['k'] ) ? preg_replace( '/[^a-f0-9]/', '', (string) wp_unslash( $_GET['k'] ) ) : ''; // phpcs:ignore WordPress.Security
		$u   = $id ? get_userdata( $id ) : false;
		if ( ! $u || ! $k || ! hash_equals( self::token( $u ), $k ) ) {
			self::ausgabe( 'Link ungültig', '<p>Dieser Link ist ungültig oder das Konto wurde bereits gelöscht. Bei Fragen melde dich beim Vorstand.</p>' );
		}
		if ( self::geschuetzt( $u ) ) {
			self::ausgabe( 'Austritt', '<p>Konten von Vorstand, Kassier und Administratoren können nicht über diesen Link gelöscht werden. Bitte melde dich beim Vorstand.</p>' );
		}
		$name = HKL_Verein::name( $u );
		if ( 'POST' === $_SERVER['REQUEST_METHOD'] && ! empty( $_POST['bestaetigt'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			if ( ! wp_verify_nonce( isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '', 'hkl_austritt_' . $u->ID ) ) {
				self::ausgabe( 'Austritt', '<p>Die Seite war zu lange offen. Bitte öffne den Link aus der Mail nochmals.</p>' );
			}
			self::ausfuehren( $u );
			self::ausgabe( 'Austritt erfasst', '<p>Schade, dass du gehst, ' . esc_html( $u->first_name ? $u->first_name : $name ) . '. Dein Austritt ist erfasst und dein Benutzerkonto wurde gelöscht. Der Vorstand wurde informiert.</p><p>Vielen Dank für die gemeinsame Zeit und alles Gute!</p>' );
		}
		if ( 'POST' === $_SERVER['REQUEST_METHOD'] ) {
			self::ausgabe( 'Austritt', '<p>Bitte setze das Häkchen, um den Austritt zu bestätigen.</p><p><a href="' . esc_url( self::url( $u ) ) . '">Zurück</a></p>' );
		}
		$form  = '<p>Hallo ' . esc_html( $u->first_name ? $u->first_name : $name ) . '</p>';
		$form .= '<p>Hier kannst du aus der Historischen Kampfkunst Luzern austreten. Dein Benutzerkonto auf der Website wird dabei gelöscht. Eine noch offene Beitragsrechnung für dieses oder das kommende Jahr wird storniert. Bereits bezahlte Beiträge bleiben in der Vereinsbuchhaltung.</p>';
		$form .= '<form method="post" action="' . esc_url( self::url( $u ) ) . '">' . wp_nonce_field( 'hkl_austritt_' . $u->ID, '_wpnonce', false, false );
		$form .= '<label><input type="checkbox" name="bestaetigt" value="1" required> Ich trete aus dem Verein aus. Mein Konto soll gelöscht werden.</label>';
		$form .= '<button type="submit">Austritt bestätigen</button><a class="z" href="' . esc_url( home_url( '/' ) ) . '">Abbrechen</a></form>';
		self::ausgabe( 'Austritt aus dem Verein', $form );
	}

	/** Offene Beitragsrechnungen stornieren, Kassier informieren, Konto löschen. */
	private static function ausfuehren( $u ) {
		global $wpdb;
		$t      = HKL_Zahlungen::table();
		$email  = strtolower( $u->user_email );
		$offen  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE email = %s AND bezahlt_am IS NULL", $email ) ); // phpcs:ignore WordPress.DB
		$storno = array();
		$rest   = array();
		$jetzt  = (int) current_time( 'Y' );
		// Pro Jahr: wurde schon ein Teil bezahlt oder der Betrag von Hand geändert? Dann nicht stornieren.
		$teil = array();
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT bezeichnung, betrag, bezahlt_am FROM {$t} WHERE email = %s", $email ) ) as $r ) { // phpcs:ignore WordPress.DB
			if ( preg_match( '/^(?:Jahresbeitrag|Mitgliederbeitrag) (\d{4})/', $r->bezeichnung, $m ) && $r->bezahlt_am && (float) $r->betrag > 0 ) {
				$teil[ (int) $m[1] ] = true;
			}
		}
		$offen_jahr = array();
		foreach ( $offen as $r ) {
			if ( preg_match( '/^(?:Jahresbeitrag|Mitgliederbeitrag) (\d{4})/', $r->bezeichnung, $m ) ) {
				$offen_jahr[ (int) $m[1] ] = ( isset( $offen_jahr[ (int) $m[1] ] ) ? $offen_jahr[ (int) $m[1] ] : 0 ) + (float) $r->betrag;
			}
		}
		foreach ( $offen_jahr as $j => $sum ) {
			$soll = get_user_meta( $u->ID, 'hkl_jb_' . $j . '_summe', true );
			if ( '' !== $soll && abs( (float) $soll - $sum ) > 0.004 ) {
				$teil[ $j ] = true;
			}
		}
		foreach ( $offen as $r ) {
			$zeile = '- ' . $r->bezeichnung . ': ' . HKL_Zahlungen::chf( $r->betrag ) . ( $r->faellig ? ', fällig ' . wp_date( 'd.m.Y', strtotime( $r->faellig . ' 12:00' ) ) : '' );
			$j     = preg_match( '/^(?:Jahresbeitrag|Mitgliederbeitrag) (\d{4})/', $r->bezeichnung, $m ) ? (int) $m[1] : 0;
			if ( $j >= $jetzt && empty( $teil[ $j ] ) && (float) $r->betrag > 0 ) {
				$wpdb->delete( $t, array( 'id' => (int) $r->id ) ); // phpcs:ignore WordPress.DB
				$storno[] = $zeile;
			} elseif ( (float) $r->betrag > 0 ) {
				$rest[] = $zeile . ( $j && ! empty( $teil[ $j ] ) ? ' (teilweise bezahlt oder angepasst)' : '' );
			}
		}

		$name = HKL_Verein::name( $u );
		$tel  = (string) get_user_meta( $u->ID, 'hkl_telefon', true );
		$text  = "{$name} ist über den Austrittslink aus dem Verein ausgetreten.\n\n";
		$text .= 'Datum: ' . wp_date( 'd.m.Y H:i' ) . "\nE-Mail: {$u->user_email}\n" . ( $tel ? "Telefon: {$tel}\n" : '' );
		$text .= "\nStornierte offene Beitragsrechnungen:\n" . ( $storno ? implode( "\n", $storno ) : '- keine' ) . "\n";
		if ( $rest ) {
			$text .= "\nWeiterhin offen, nicht storniert (frühere Jahre, Teilzahlungen, Shop usw., bitte von Hand klären):\n" . implode( "\n", $rest ) . "\n";
		}
		$text .= "\nDas Benutzerkonto wurde gelöscht. Bezahlte Posten bleiben in der Buchhaltung.\nNicht vergessen: in der Tabelle «Finanzen» und in der WhatsApp-Gruppe nachführen.\n";

		$an = array();
		foreach ( get_users( array( 'role__in' => array( 'hkl_kassier' ), 'fields' => array( 'user_email' ) ) ) as $k ) {
			if ( is_email( $k->user_email ) ) {
				$an[] = $k->user_email;
			}
		}
		$vs = (string) get_option( 'hkl_beitritt_mail', get_option( 'admin_email' ) );
		if ( is_email( $vs ) ) {
			$an[] = $vs;
		}
		$an = array_values( array_unique( array_map( 'strtolower', $an ) ) );
		if ( $an ) {
			wp_mail( $an, 'Austritt: ' . $name, $text );
		}

		require_once ABSPATH . 'wp-admin/includes/user.php';
		$admin = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
		wp_delete_user( $u->ID, $admin ? (int) $admin[0] : null ); // allfällige Beiträge (z. B. Forum) bleiben beim Administrator
	}
}
