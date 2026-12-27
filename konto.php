<?php
/**
 * Mitglieder-Login im Design der Website ([hkl_login]) und «Mein Konto» für Eingeloggte.
 * Die Seite «Mitglieder-Login» wird bei der Aktivierung automatisch angelegt.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class HKL_Konto {

	const OPT_SEITE = 'hkl_login_seite';

	public static function init() {
		add_shortcode( 'hkl_login', array( __CLASS__, 'shortcode' ) );
		add_action( 'admin_post_nopriv_hkl_login', array( __CLASS__, 'handle_login' ) );
		add_action( 'admin_post_hkl_login', array( __CLASS__, 'handle_login' ) );
		add_action( 'admin_post_hkl_passwort', array( __CLASS__, 'handle_passwort' ) );
		add_action( 'admin_post_hkl_email', array( __CLASS__, 'handle_email' ) );
		add_action( 'admin_post_hkl_menue', array( __CLASS__, 'handle_menue' ) );
	}

	/* ------------------------------------------------------------------ *
	 * Seite und Links
	 * ------------------------------------------------------------------ */

	/** Legt die Seite «Mitglieder-Login» an, falls es noch keine Seite mit [hkl_login] gibt. */
	public static function seite_anlegen() {
		$id = (int) get_option( self::OPT_SEITE );
		if ( $id && 'page' === get_post_type( $id ) && 'trash' !== get_post_status( $id ) ) {
			// Ab 2.7 heisst die Seite nur noch «Login».
			if ( 'Mitglieder-Login' === get_the_title( $id ) ) {
				wp_update_post( array( 'ID' => $id, 'post_title' => 'Login' ) );
			}
			return;
		}
		global $wpdb;
		$gefunden = (int) $wpdb->get_var( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'page' AND post_status IN ('publish','private','draft') AND post_content LIKE '%[hkl_login%' ORDER BY ID ASC LIMIT 1" ); // phpcs:ignore WordPress.DB
		if ( ! $gefunden ) {
			$gefunden = (int) wp_insert_post(
				array(
					'post_type'    => 'page',
					'post_status'  => 'publish',
					'post_title'   => 'Login',
					'post_name'    => 'login',
					'post_content' => '<!-- wp:shortcode -->[hkl_login]<!-- /wp:shortcode -->',
				)
			);
		}
		if ( $gefunden ) {
			update_option( self::OPT_SEITE, $gefunden );
		}
	}

	public static function seite_url() {
		$id = (int) get_option( self::OPT_SEITE );
		return ( $id && 'publish' === get_post_status( $id ) ) ? get_permalink( $id ) : '';
	}

	/** Login-Link zur eigenen Seite (Fallback: WordPress-Login). */
	public static function login_url( $zurueck = '' ) {
		$seite = self::seite_url();
		if ( ! $seite ) {
			return wp_login_url( $zurueck );
		}
		return $zurueck ? add_query_arg( 'redirect_to', rawurlencode( $zurueck ), $seite ) : $seite;
	}

	private static function ziel( $wunsch ) {
		$ziel = wp_validate_redirect( (string) $wunsch, '' );
		if ( ! $ziel || false !== strpos( $ziel, 'wp-login.php' ) || ( self::seite_url() && 0 === strpos( $ziel, self::seite_url() ) ) ) {
			$ziel = HKL_Bereich::seite_url( 'kalender' ); // nach dem Login direkt zum Kalender
		}
		if ( ! $ziel ) {
			$ziel = (string) get_option( HKL_Einladungen::OPT_ZIEL, '' );
		}
		return $ziel ? $ziel : home_url( '/' );
	}

	private static function ip_schluessel() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		return 'hkl_login_' . md5( $ip );
	}

	/* ------------------------------------------------------------------ *
	 * Verarbeitung
	 * ------------------------------------------------------------------ */

	public static function handle_login() {
		$zurueck = wp_get_referer();
		$zurueck = $zurueck ? remove_query_arg( array( 'hkl_login', 'hkl_msg' ), $zurueck ) : self::login_url();
		$redirect = isset( $_POST['redirect_to'] ) ? esc_url_raw( wp_unslash( $_POST['redirect_to'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification

		// Einfache Bremse gegen Passwort-Raten: max. 10 Fehlversuche pro 15 Minuten und IP.
		$key = self::ip_schluessel();
		if ( (int) get_transient( $key ) >= 10 ) {
			wp_safe_redirect( add_query_arg( 'hkl_login', 'gesperrt', $zurueck ) );
			exit;
		}

		$user = wp_signon(
			array(
				'user_login'    => isset( $_POST['log'] ) ? sanitize_text_field( wp_unslash( $_POST['log'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification
				'user_password' => isset( $_POST['pwd'] ) ? (string) wp_unslash( $_POST['pwd'] ) : '', // phpcs:ignore WordPress.Security
				'remember'      => ! empty( $_POST['rememberme'] ), // phpcs:ignore WordPress.Security.NonceVerification
			),
			is_ssl()
		);
		if ( is_wp_error( $user ) ) {
			set_transient( $key, (int) get_transient( $key ) + 1, 15 * MINUTE_IN_SECONDS );
			wp_safe_redirect( add_query_arg( 'hkl_login', 'fehler', $zurueck ) );
			exit;
		}
		delete_transient( $key );
		wp_safe_redirect( self::ziel( $redirect ) );
		exit;
	}

	/** Persönliche Menü-Einstellung: WhatsApp im Menü ausblenden. */
	public static function handle_menue() {
		if ( ! is_user_logged_in() ) {
			wp_die( 'Keine Berechtigung.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'hkl_menue' );
		$uid = get_current_user_id();
		if ( ! empty( $_POST['wa_aus'] ) ) {
			update_user_meta( $uid, HKL_Willkommen::META_MENUE_AUS, '1' );
		} else {
			delete_user_meta( $uid, HKL_Willkommen::META_MENUE_AUS );
		}
		wp_safe_redirect( add_query_arg( 'hkl_msg', 'menue_ok', self::seite_url() ) . '#hkl-konto' );
		exit;
	}

	public static function handle_email() {
		check_admin_referer( 'hkl_email' );
		$user    = wp_get_current_user();
		$zurueck = wp_get_referer() ? remove_query_arg( 'hkl_msg', wp_get_referer() ) : self::login_url();
		$neu     = strtolower( sanitize_email( wp_unslash( isset( $_POST['email'] ) ? $_POST['email'] : '' ) ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$pw      = isset( $_POST['pw'] ) ? (string) wp_unslash( $_POST['pw'] ) : ''; // phpcs:ignore WordPress.Security
		if ( ! $user->exists() || ! wp_check_password( $pw, $user->user_pass, $user->ID ) ) {
			$msg = 'pw_alt';
		} elseif ( ! is_email( $neu ) ) {
			$msg = 'mail_ungueltig';
		} elseif ( strtolower( $user->user_email ) === $neu ) {
			$msg = 'mail_gleich';
		} elseif ( email_exists( $neu ) || ( username_exists( $neu ) && (int) username_exists( $neu ) !== (int) $user->ID ) ) {
			$msg = 'mail_vergeben';
		} else {
			$r   = wp_update_user( array( 'ID' => $user->ID, 'user_email' => $neu ) ); // Posten wandern mit (HKL_Verein::email_geaendert)
			$msg = is_wp_error( $r ) ? 'mail_ungueltig' : 'mail_ok';
		}
		wp_safe_redirect( add_query_arg( 'hkl_msg', $msg, $zurueck ) . '#hkl-konto' );
		exit;
	}

	public static function handle_passwort() {
		check_admin_referer( 'hkl_passwort' );
		$user    = wp_get_current_user();
		$zurueck = wp_get_referer() ? remove_query_arg( 'hkl_msg', wp_get_referer() ) : self::login_url();
		$alt     = isset( $_POST['pw_alt'] ) ? (string) wp_unslash( $_POST['pw_alt'] ) : ''; // phpcs:ignore WordPress.Security
		$neu1    = isset( $_POST['pw1'] ) ? (string) wp_unslash( $_POST['pw1'] ) : ''; // phpcs:ignore WordPress.Security
		$neu2    = isset( $_POST['pw2'] ) ? (string) wp_unslash( $_POST['pw2'] ) : ''; // phpcs:ignore WordPress.Security
		if ( ! $user->exists() || ! wp_check_password( $alt, $user->user_pass, $user->ID ) ) {
			$msg = 'pw_alt';
		} elseif ( strlen( $neu1 ) < 8 ) {
			$msg = 'pw_kurz';
		} elseif ( $neu1 !== $neu2 ) {
			$msg = 'pw_ungleich';
		} else {
			wp_set_password( $neu1, $user->ID ); // meldet überall ab …
			wp_set_current_user( $user->ID );
			wp_set_auth_cookie( $user->ID, true ); // … darum hier gleich wieder anmelden.
			$msg = 'pw_ok';
		}
		wp_safe_redirect( add_query_arg( 'hkl_msg', $msg, $zurueck ) . '#hkl-konto' );
		exit;
	}

	/* ------------------------------------------------------------------ *
	 * Darstellung
	 * ------------------------------------------------------------------ */

	private static function styles() {
		return '<style>
.hkl-konto{max-width:440px;margin:0 auto 2em;background:#fff;color:#1f1f1f!important;border:1px solid #ddd;border-radius:10px;padding:22px 24px}
.hkl-konto *{position:static!important;color:inherit}
.hkl-konto h3{margin:0 0 14px;font-size:1.3em}
.hkl-konto label{display:block;font-size:.9em;margin:0 0 4px;font-weight:600}
.hkl-konto input[type=email],.hkl-konto input[type=text],.hkl-konto input[type=password]{width:100%;box-sizing:border-box;padding:10px;font-size:1em;border:1px solid #bbb;border-radius:6px;background:#fff;margin:0 0 14px}
.hkl-konto .hkl-check{display:flex;align-items:center;gap:8px;font-weight:400;margin-bottom:16px}
.hkl-konto button{width:100%;padding:11px;font-size:1em;font-weight:700;border:0;border-radius:6px;background:#1565c0;color:#fff!important;cursor:pointer}
.hkl-konto .hkl-klein{font-size:.85em;text-align:center;margin-top:12px}
.hkl-konto a{color:#1565c0!important}
.hkl-konto .hkl-fehlerbox{background:#fdecea;border:1px solid #f5c2bd;border-radius:6px;padding:10px 12px;margin-bottom:14px}
.hkl-konto .hkl-okbox{background:#eef6ee;border:1px solid #b9dcb9;border-radius:6px;padding:10px 12px;margin-bottom:14px}
.hkl-konto ul.hkl-menu{list-style:none;margin:0 0 16px;padding:0}
.hkl-konto ul.hkl-menu li{margin:0 0 8px}
.hkl-konto ul.hkl-menu a{display:block;padding:10px 12px;border:1px solid #ddd;border-radius:6px;text-decoration:none;font-weight:600}
.hkl-konto .hkl-abschnitt{border-top:1px solid #eee;padding-top:16px;margin-top:16px}
.hkl-konto h4{margin:0 0 8px;font-size:1.05em}
.hkl-konto .hkl-wahl{margin-bottom:8px!important;cursor:pointer}
.hkl-konto details{border-top:1px solid #eee;padding-top:12px;margin-top:12px}
.hkl-konto summary{cursor:pointer;font-weight:600}
.hkl-konto .hkl-form{margin-top:8px}
.hkl-konto .hkl-form button{width:auto;padding:7px 14px}
</style>';
	}

	public static function shortcode() {
		$html = self::styles() . '<div class="hkl-konto" id="hkl-konto">';
		if ( is_user_logged_in() ) {
			return $html . self::konto() . '</div>';
		}

		$status   = isset( $_GET['hkl_login'] ) ? sanitize_key( $_GET['hkl_login'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$redirect = isset( $_GET['redirect_to'] ) ? esc_url_raw( wp_unslash( $_GET['redirect_to'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$html    .= '<h3>Login für Mitglieder</h3>';
		if ( 'fehler' === $status ) {
			$html .= '<div class="hkl-fehlerbox">E-Mail-Adresse oder Passwort stimmt nicht. Bitte nochmals versuchen.</div>';
		} elseif ( 'gesperrt' === $status ) {
			$html .= '<div class="hkl-fehlerbox">Zu viele Fehlversuche. Bitte warte 15 Minuten oder setze dein Passwort zurück.</div>';
		}
		$html .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		$html .= '<input type="hidden" name="action" value="hkl_login"><input type="hidden" name="redirect_to" value="' . esc_attr( $redirect ) . '">';
		$html .= '<label for="hkl-log">E-Mail-Adresse</label><input type="text" id="hkl-log" name="log" autocomplete="username" inputmode="email" required>';
		$html .= '<label for="hkl-pwd">Passwort</label><input type="password" id="hkl-pwd" name="pwd" autocomplete="current-password" required>';
		$html .= '<label class="hkl-check"><input type="checkbox" name="rememberme" value="1" checked> Angemeldet bleiben</label>';
		$html .= '<button type="submit">Einloggen</button></form>';
		$html .= '<p class="hkl-klein"><a href="' . esc_url( wp_lostpassword_url( self::seite_url() ) ) . '">Passwort vergessen?</a></p>';
		$html .= '<p class="hkl-klein">Noch kein Konto? Mitglieder erhalten ihren persönlichen Aktivierungslink per E-Mail vom Vorstand.</p>';
		return $html . '</div>';
	}

	private static function konto() {
		$u     = wp_get_current_user();
		$name  = $u->first_name ? $u->first_name : $u->display_name;
		$msg   = isset( $_GET['hkl_msg'] ) ? sanitize_key( $_GET['hkl_msg'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$texte = array(
			'pw_ok'          => array( 'Dein Passwort wurde geändert.', true ),
			'pw_alt'         => array( 'Das bisherige Passwort stimmt nicht.', false ),
			'pw_kurz'        => array( 'Das neue Passwort muss mindestens 8 Zeichen lang sein.', false ),
			'pw_ungleich'    => array( 'Die beiden neuen Passwörter stimmen nicht überein.', false ),
			'gespeichert'    => array( 'Deine Standardausrüstung wurde gespeichert.', true ),
			'mail_ok'        => array( 'Deine E-Mail-Adresse wurde geändert. Du loggst dich ab jetzt mit der neuen Adresse ein.', true ),
			'mail_ungueltig' => array( 'Bitte eine gültige E-Mail-Adresse eingeben.', false ),
			'mail_gleich'    => array( 'Das ist bereits deine E-Mail-Adresse.', false ),
			'mail_vergeben'  => array( 'Diese E-Mail-Adresse wird schon von einem anderen Konto verwendet.', false ),
			'menue_ok'       => array( 'Deine Menü-Einstellung wurde gespeichert.', true ),
		);
		$post  = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';

		$html = '<h3>Hallo ' . esc_html( $name ) . '</h3>';
		if ( isset( $texte[ $msg ] ) ) {
			$html .= '<div class="' . ( $texte[ $msg ][1] ? 'hkl-okbox' : 'hkl-fehlerbox' ) . '">' . esc_html( $texte[ $msg ][0] ) . '</div>';
		}
		$html .= class_exists( 'HKL_Willkommen' ) ? HKL_Willkommen::kasten() : '';
		$html .= class_exists( 'HKL_Einwilligung' ) ? HKL_Einwilligung::kasten() : '';

		// Menü.
		if ( class_exists( 'HKL_Willkommen' ) && HKL_Willkommen::link() ) {
			$html .= '<div class="hkl-wa-menue" style="margin:-.6em 0 1.2em;padding:0 4px">';
			$html .= $post . '<input type="hidden" name="action" value="hkl_menue">' . wp_nonce_field( 'hkl_menue', '_wpnonce', true, false );
			$html .= '<label class="hkl-check hkl-wahl"><input type="checkbox" name="wa_aus" value="1"' . checked( HKL_Willkommen::im_menue_aus( $u->ID ), true, false ) . '> «💬 WhatsApp» im Menü ausblenden</label>';
			$html .= '<p class="hkl-klein" style="text-align:left;margin:0 0 8px">Der Link zur Gruppe bleibt hier unter «Mein Konto» erreichbar.</p>';
			$html .= '<button type="submit" style="width:auto;padding:6px 14px">Speichern</button></form></div>';
		}


		// Standardausrüstung.
		if ( current_user_can( HKL_Trainings::CAP ) ) {
			$akt   = HKL_Trainings::user_status( $u->ID );
			$html .= '<div class="hkl-abschnitt"><h4>Standardausrüstung</h4><p class="hkl-klein" style="text-align:left;margin:0 0 8px">Wird bei jeder Trainingsanmeldung verwendet. Pro Training lässt sie sich ändern.</p>';
			$html .= $post . '<input type="hidden" name="action" value="hkl_ausruestung">' . wp_nonce_field( 'hkl_ausruestung', '_wpnonce', true, false );
			foreach ( HKL_Trainings::stati() as $k => $st ) {
				$html .= '<label class="hkl-check hkl-wahl"><input type="radio" name="ausruestung" value="' . esc_attr( $k ) . '"' . checked( $akt ? $akt : 'voll', $k, false ) . '> ' . HKL_Trainings::icon_svg( $k ) . ' ' . esc_html( $st['label'] ) . '</label>';
			}
			$html .= '<button type="submit">Speichern</button></form></div>';
		}

		// E-Mail-Adresse.
		$html .= '<div class="hkl-abschnitt"><h4>E-Mail-Adresse</h4><p class="hkl-klein" style="text-align:left;margin:0 0 8px">Aktuell: <strong>' . esc_html( $u->user_email ) . '</strong></p>';
		$html .= $post . '<input type="hidden" name="action" value="hkl_email">' . wp_nonce_field( 'hkl_email', '_wpnonce', true, false );
		$html .= '<label>Neue E-Mail-Adresse</label><input type="email" name="email" autocomplete="email" required>';
		$html .= '<label>Passwort zur Bestätigung</label><input type="password" name="pw" autocomplete="current-password" required>';
		$html .= '<button type="submit">E-Mail-Adresse ändern</button></form></div>';

		// Passwort.
		$html .= '<div class="hkl-abschnitt"><h4>Passwort ändern</h4>';
		$html .= $post . '<input type="hidden" name="action" value="hkl_passwort">' . wp_nonce_field( 'hkl_passwort', '_wpnonce', true, false );
		$html .= '<label>Bisheriges Passwort</label><input type="password" name="pw_alt" autocomplete="current-password" required>';
		$html .= '<label>Neues Passwort (mind. 8 Zeichen)</label><input type="password" name="pw1" autocomplete="new-password" minlength="8" required>';
		$html .= '<label>Neues Passwort wiederholen</label><input type="password" name="pw2" autocomplete="new-password" minlength="8" required>';
		$html .= '<button type="submit">Passwort ändern</button></form></div>';
		return $html;
	}
}
