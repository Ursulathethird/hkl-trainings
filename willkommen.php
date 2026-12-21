<?php
/**
 * Willkommensmail für neue Mitglieder und Link zur WhatsApp-Gruppe.
 *
 * - Text, Betreff und WhatsApp-Link sind im Reiter «✉️ Willkommensmail» unter Mitglieder & Beiträge
 *   (und im Backend unter Einstellungen › Willkommensmail) bearbeitbar, mit Vorschau und Testmail an sich selbst.
 * - Die Mail geht automatisch an neue Mitglieder, sobald ihr Konto aktiv ist (Beitrittsformular oder Einladungslink).
 * - Der WhatsApp-Link erscheint nur eingeloggten Mitgliedern (Menü im Mitgliederbereich und «Mein Konto»).
 *
 * @package HKL_Trainings
 */

defined( 'ABSPATH' ) || exit;

class HKL_Willkommen {

	const OPT_LINK   = 'hkl_whatsapp_link';
	const OPT_AKTIV  = 'hkl_willkommen_aktiv';
	const OPT_BETREFF = 'hkl_willkommen_betreff';
	const OPT_TEXT   = 'hkl_willkommen_text';
	const META_GES   = 'hkl_willkommen_gesendet';
	const META_BEST  = 'hkl_bestehend';
	const OPT_AB     = 'hkl_willkommen_ab';

	const BETREFF = 'Willkommen bei der Historischen Kampfkunst Luzern';
	const TEXT    = "Hallo {vorname}\n\nHerzlich willkommen bei der Historischen Kampfkunst Luzern! Schön, dass du dabei bist.\n\nDein Mitgliederkonto ist aktiv. Du loggst dich mit deiner E-Mail-Adresse {email} ein:\n{login}\n\nSo geht es weiter:\n- Trainings anschauen und anmelden: {kalender}\n- Deine Standardausrüstung und dein Passwort findest du unter «Mein Konto»: {konto}\n\nTritt auch unserer WhatsApp-Gruppe bei. Dort informieren wir kurzfristig über Trainings und Vereinsanlässe:\n{whatsapp}\n\nBei Fragen melde dich jederzeit beim Vorstand.\n\nWir freuen uns auf dich im Training!\nHistorische Kampfkunst Luzern";

	public static function init() {
		add_action( 'hkl_neues_mitglied', array( __CLASS__, 'senden' ) );
		add_action( 'admin_post_hkl_wk_speichern', array( __CLASS__, 'handle_speichern' ) );
		add_action( 'admin_post_hkl_wk_test', array( __CLASS__, 'handle_test' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menue' ) );
		// Stichtag: Konten, die vor Einführung der Willkommensmail angelegt wurden, gelten als bestehende Mitglieder.
		if ( false === get_option( self::OPT_AB, false ) ) {
			add_option( self::OPT_AB, current_time( 'mysql', true ), '', false );
		}
	}

	/** Bestehendes Mitglied (importiert oder schon vor der Willkommensmail vorhanden): bekommt keine Willkommensmail. */
	public static function bestehend( $user_id ) {
		if ( get_user_meta( $user_id, self::META_BEST, true ) ) {
			return true;
		}
		$u  = get_userdata( $user_id );
		$ab = (string) get_option( self::OPT_AB, '' );
		return $u && $ab && $u->user_registered && $u->user_registered < $ab;
	}

	public static function link() {
		$l = trim( (string) get_option( self::OPT_LINK, '' ) );
		return $l ? esc_url_raw( $l ) : '';
	}

	public static function aktiv() {
		return '0' !== get_option( self::OPT_AKTIV, '1' );
	}

	public static function betreff() {
		$b = trim( (string) get_option( self::OPT_BETREFF, '' ) );
		return '' !== $b ? $b : self::BETREFF;
	}

	public static function text() {
		$t = (string) get_option( self::OPT_TEXT, '' );
		return '' !== trim( $t ) ? $t : self::TEXT;
	}

	/** Platzhalter ersetzen. Zeilen mit {whatsapp} fallen weg, solange kein Link hinterlegt ist. */
	public static function fuellen( $text, $user ) {
		$link = self::link();
		if ( ! $link ) {
			$zeilen = explode( "\n", $text );
			$raus   = array();
			foreach ( $zeilen as $i => $z ) {
				if ( false !== strpos( $z, '{whatsapp}' ) ) {
					$raus[] = $i;
					// Einleitungssatz direkt davor (ohne Leerzeile) ebenfalls weglassen.
					if ( $i > 0 && '' !== trim( $zeilen[ $i - 1 ] ) ) {
						$raus[] = $i - 1;
					}
				}
			}
			foreach ( array_unique( $raus ) as $i ) {
				unset( $zeilen[ $i ] );
			}
			$text = preg_replace( "/\n{3,}/", "\n\n", implode( "\n", $zeilen ) );
		}
		$kal = HKL_Bereich::seite_url( 'kalender' );
		$map = array(
			'{vorname}'  => $user->first_name ? $user->first_name : $user->display_name,
			'{nachname}' => $user->last_name,
			'{email}'    => $user->user_email,
			'{login}'    => HKL_Konto::seite_url() ? HKL_Konto::seite_url() : wp_login_url(),
			'{kalender}' => $kal ? $kal : home_url( '/' ),
			'{konto}'    => HKL_Konto::seite_url() ? HKL_Konto::seite_url() : home_url( '/' ),
			'{whatsapp}' => $link,
		);
		return strtr( $text, $map );
	}

	/** Automatisch nach Beitritt bzw. Kontoaktivierung. Jede Person erhält die Mail nur einmal. */
	public static function senden( $user_id ) {
		$u = get_userdata( $user_id );
		if ( ! $u || ! self::aktiv() || get_user_meta( $user_id, self::META_GES, true ) || self::bestehend( $user_id ) ) {
			return;
		}
		if ( wp_mail( $u->user_email, self::fuellen( self::betreff(), $u ), self::fuellen( self::text(), $u ) ) ) {
			update_user_meta( $user_id, self::META_GES, current_time( 'mysql' ) );
		}
	}

	/* ------------------------------------------------------------------ *
	 * Bearbeiten
	 * ------------------------------------------------------------------ */

	private static function pruefen( $nonce ) {
		if ( ! current_user_can( HKL_Zahlungen::CAP ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Keine Berechtigung.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( $nonce );
	}

	private static function zurueck( $msg ) {
		$url = wp_get_referer() ? wp_get_referer() : home_url( '/' );
		$url = remove_query_arg( array( 'hkl_msg', 'hkl_n' ), strtok( $url, '#' ) );
		wp_safe_redirect( add_query_arg( 'hkl_msg', $msg, $url ) . '#hkl-wk' );
		exit;
	}

	public static function handle_speichern() {
		self::pruefen( 'hkl_wk_speichern' );
		$p    = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$link = isset( $p['link'] ) ? trim( (string) $p['link'] ) : '';
		if ( '' !== $link && ! preg_match( '#^https://(chat\.whatsapp\.com|wa\.me|whatsapp\.com)/#i', $link ) ) {
			self::zurueck( 'wk_link' );
		}
		update_option( self::OPT_LINK, esc_url_raw( $link ), false );
		update_option( self::OPT_AKTIV, empty( $p['aktiv'] ) ? '0' : '1', false );
		$b = isset( $p['betreff'] ) ? sanitize_text_field( $p['betreff'] ) : '';
		update_option( self::OPT_BETREFF, self::BETREFF === $b ? '' : $b, false );
		$t = isset( $p['text'] ) ? sanitize_textarea_field( $p['text'] ) : '';
		update_option( self::OPT_TEXT, str_replace( "\r\n", "\n", $t ) === self::TEXT ? '' : $t, false );
		if ( ! empty( $p['standard'] ) ) {
			delete_option( self::OPT_BETREFF );
			delete_option( self::OPT_TEXT );
			self::zurueck( 'wk_standard' );
		}
		self::zurueck( 'wk_ok' );
	}

	public static function handle_test() {
		self::pruefen( 'hkl_wk_test' );
		$u  = wp_get_current_user();
		$ok = wp_mail( $u->user_email, '[Test] ' . self::fuellen( self::betreff(), $u ), self::fuellen( self::text(), $u ) );
		self::zurueck( $ok ? 'wk_test' : 'wk_test_f' );
	}

	public static function meldungen() {
		return array(
			'wk_ok'       => array( 'Willkommensmail gespeichert.', true ),
			'wk_standard' => array( 'Betreff und Text sind auf den Standard zurückgesetzt.', true ),
			'wk_link'     => array( 'Der Link muss mit https://chat.whatsapp.com/ beginnen.', false ),
			'wk_test'     => array( 'Testmail an deine eigene Adresse gesendet.', true ),
			'wk_test_f'   => array( 'Die Testmail konnte nicht gesendet werden. Bitte WP Mail SMTP prüfen.', false ),
		);
	}

	private static function form( $action ) {
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="hkl_wk_' . esc_attr( $action ) . '">' . wp_nonce_field( 'hkl_wk_' . $action, '_wpnonce', true, false );
	}

	/** Editor mit Vorschau. Wird im Reiter unter Mitglieder & Beiträge und im Backend gezeigt. */
	public static function abschnitt() {
		$u    = wp_get_current_user();
		$link = self::link();
		$h    = '<div id="hkl-wk" class="hkl-wk"><style>
.hkl-wk label.b{display:block;font-weight:600;margin:12px 0 4px}
.hkl-wk input[type=text],.hkl-wk input[type=url],.hkl-wk textarea{width:100%;box-sizing:border-box;font:inherit;padding:7px 9px;border:1px solid #ccc;border-radius:6px}
.hkl-wk textarea{min-height:330px;font-family:ui-monospace,Menlo,Consolas,monospace;font-size:.9em;line-height:1.45}
.hkl-wk .raster{display:grid;grid-template-columns:1fr 1fr;gap:18px;align-items:start}
@media(max-width:800px){.hkl-wk .raster{grid-template-columns:1fr}}
.hkl-wk .vorschau{border:1px solid #ddd;border-radius:8px;background:#fafafa;padding:12px 14px}
.hkl-wk .vorschau .kopf{font-size:.85em;color:#555;border-bottom:1px solid #e5e5e5;padding-bottom:8px;margin-bottom:10px}
.hkl-wk .vorschau pre{white-space:pre-wrap;word-break:break-word;font:inherit;margin:0;line-height:1.5}
.hkl-wk .hinweis{font-size:.85em;color:#555}
.hkl-wk code{background:#eef3f8;padding:1px 4px;border-radius:3px}
.hkl-wk .knoepfe{display:flex;flex-wrap:wrap;gap:8px;margin-top:12px}
</style>';
		$h .= '<h3>✉️ Willkommensmail für neue Mitglieder</h3>';
		$h .= '<p class="hinweis">Geht automatisch an jedes <strong>neue</strong> Mitglied, sobald sein Konto aktiv ist (Beitrittsformular oder Einladungslink). Jede Person erhält sie nur einmal. <strong>Bestehende Mitglieder</strong>, die du unter «Mitglieder einladen» importierst, und alle Konten, die es schon vor dieser Funktion gab, erhalten sie nicht, auch wenn sie ihr Konto später über den Link in der Jahresrechnung aktivieren.</p>';
		$h .= '<div class="raster"><div>' . self::form( 'speichern' );
		$h .= '<label class="b" for="hkl-wk-link">Link zur WhatsApp-Gruppe</label><input type="url" id="hkl-wk-link" name="link" value="' . esc_attr( $link ) . '" placeholder="https://chat.whatsapp.com/…">';
		$h .= '<p class="hinweis">Erscheint nur eingeloggten Mitgliedern: im Menü des Mitgliederbereichs und unter «Mein Konto». Leer lassen, um ihn überall auszublenden.</p>';
		$h .= '<label><input type="checkbox" name="aktiv" value="1"' . checked( self::aktiv(), true, false ) . '> Willkommensmail automatisch senden</label>';
		$h .= '<label class="b" for="hkl-wk-betreff">Betreff</label><input type="text" id="hkl-wk-betreff" name="betreff" value="' . esc_attr( self::betreff() ) . '">';
		$h .= '<label class="b" for="hkl-wk-text">Text</label><textarea id="hkl-wk-text" name="text">' . esc_textarea( self::text() ) . '</textarea>';
		$h .= '<p class="hinweis">Platzhalter: <code>{vorname}</code> <code>{nachname}</code> <code>{email}</code> <code>{login}</code> <code>{kalender}</code> <code>{konto}</code> <code>{whatsapp}</code>. Ohne WhatsApp-Link fällt der Absatz mit <code>{whatsapp}</code> automatisch weg.</p>';
		$h .= '<div class="knoepfe"><button type="submit" class="button button-primary">Speichern</button><button type="submit" name="standard" value="1" class="button" onclick="return confirm(\'Betreff und Text auf den Standard zurücksetzen?\')">Standardtext wiederherstellen</button></div></form></div>';
		$h .= '<div><label class="b">Vorschau (mit deinem Namen, so wie gespeichert)</label><div class="vorschau"><div class="kopf"><strong>Betreff:</strong> ' . esc_html( self::fuellen( self::betreff(), $u ) ) . '<br><strong>An:</strong> neues Mitglied</div><pre>' . make_clickable( esc_html( self::fuellen( self::text(), $u ) ) ) . '</pre></div>';
		$h .= self::form( 'test' ) . '<div class="knoepfe"><button type="submit" class="button">📨 Testmail an mich senden (' . esc_html( $u->user_email ) . ')</button></div></form></div></div></div>';
		return $h;
	}

	/* ------------------------------------------------------------------ *
	 * Backend: Einstellungen › Willkommensmail
	 * ------------------------------------------------------------------ */

	public static function menue() {
		add_options_page( 'Willkommensmail', 'Willkommensmail', 'manage_options', 'hkl-willkommen', array( __CLASS__, 'seite' ) );
	}

	public static function seite() {
		$msg  = isset( $_GET['hkl_msg'] ) ? sanitize_key( $_GET['hkl_msg'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$meld = self::meldungen();
		echo '<div class="wrap"><h1>Willkommensmail</h1>';
		if ( isset( $meld[ $msg ] ) ) {
			echo '<div class="notice notice-' . ( $meld[ $msg ][1] ? 'success' : 'error' ) . '"><p>' . esc_html( $meld[ $msg ][0] ) . '</p></div>';
		}
		echo self::abschnitt(); // phpcs:ignore WordPress.Security.EscapeOutput
		echo '</div>';
	}

	/* ------------------------------------------------------------------ *
	 * Mitgliederbereich
	 * ------------------------------------------------------------------ */

	const META_MENUE_AUS = 'hkl_whatsapp_menue_aus';

	/** Hat das Mitglied den WhatsApp-Eintrag im Menü ausgeblendet? */
	public static function im_menue_aus( $uid = 0 ) {
		return (bool) get_user_meta( $uid ? $uid : get_current_user_id(), self::META_MENUE_AUS, true );
	}

	/** Kasten für «Mein Konto». */
	public static function kasten() {
		$link = self::link();
		if ( ! $link || ! is_user_logged_in() ) {
			return '';
		}
		return '<div class="hkl-wa" style="display:flex;gap:12px;align-items:center;border:1px solid #c8e6c9;background:#f1f8f2;border-radius:10px;padding:12px 14px;margin:0 0 1.2em">'
			. '<span style="font-size:1.8em;line-height:1" aria-hidden="true">💬</span><div style="flex:1"><strong>WhatsApp-Gruppe der Mitglieder</strong><br><small>Kurzfristige Infos zu Trainings und Vereinsanlässen.</small></div>'
			. '<a href="' . esc_url( $link ) . '" target="_blank" rel="noopener" style="background:#25d366;color:#fff!important;font-weight:700;text-decoration:none;padding:8px 14px;border-radius:20px;white-space:nowrap">Beitreten ↗</a></div>';
	}
}
