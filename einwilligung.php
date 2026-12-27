<?php
/**
 * Schriftliche Einwilligung der Eltern für Mitglieder von 14 bis 17 Jahren (Statuten Art. 5).
 *
 * - Formular zum Ausdrucken (vorausgefüllt, wenn eingeloggt): ?hkl_einwilligung=formular
 * - Unterschriebenes Formular hochladen: das Mitglied unter «Mein Konto» oder der Vorstand im Benutzerprofil.
 * - Die Dateien liegen in einem geschützten Ordner und sind nur für das Mitglied selbst und den Vorstand abrufbar.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class HKL_Einwilligung {

	const META   = 'hkl_einwilligung_datei';
	const ORDNER = 'hkl-privat/einwilligungen';
	const MAX    = 10485760; // 10 MB
	const CAP    = 'edit_users';

	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'formular' ) );
		add_action( 'delete_user', array( __CLASS__, 'loeschen' ) ); // Datei mit dem Konto löschen
		add_action( 'admin_post_hkl_einwilligung_upload', array( __CLASS__, 'handle_upload' ) );
		add_action( 'admin_post_hkl_einwilligung_datei', array( __CLASS__, 'handle_datei' ) );
		add_action( 'user_edit_form_tag', array( __CLASS__, 'form_tag' ) );
		add_action( 'show_user_profile', array( __CLASS__, 'profil' ), 6 );
		add_action( 'edit_user_profile', array( __CLASS__, 'profil' ), 6 );
		add_action( 'personal_options_update', array( __CLASS__, 'profil_speichern' ) );
		add_action( 'edit_user_profile_update', array( __CLASS__, 'profil_speichern' ) );
	}

	/* ------------------------------------------------------------------ *
	 * Hilfsfunktionen
	 * ------------------------------------------------------------------ */

	/** Alter in Jahren aus dem Geburtsdatum (JJJJ-MM-TT), -1 wenn unbekannt. */
	public static function alter( $user_id ) {
		$geb = (string) get_user_meta( $user_id, 'hkl_geburtsdatum', true );
		$d   = DateTimeImmutable::createFromFormat( '!Y-m-d', $geb, wp_timezone() );
		return $d ? (int) $d->diff( new DateTimeImmutable( 'today', wp_timezone() ) )->y : -1;
	}

	/** Braucht das Mitglied eine schriftliche Einwilligung (14 bis 17 Jahre)? */
	public static function noetig( $user_id ) {
		$a = self::alter( $user_id );
		return $a >= 0 && $a < 18;
	}

	/** Gespeicherte Datei (Array mit datei, name, am, von) oder null. */
	public static function datei( $user_id ) {
		$d = get_user_meta( $user_id, self::META, true );
		return ( is_array( $d ) && ! empty( $d['datei'] ) && is_file( self::pfad( $d['datei'] ) ) ) ? $d : null;
	}

	public static function formular_url() {
		return add_query_arg( 'hkl_einwilligung', 'formular', home_url( '/' ) );
	}

	private static function datei_url( $user_id ) {
		return wp_nonce_url( add_query_arg( array( 'action' => 'hkl_einwilligung_datei', 'u' => (int) $user_id ), admin_url( 'admin-post.php' ) ), 'hkl_einwilligung_datei_' . (int) $user_id );
	}

	/** Geschützter Ordner: kein direkter Abruf über die Web-Adresse. */
	private static function ordner() {
		$up  = wp_upload_dir();
		$dir = trailingslashit( $up['basedir'] ) . self::ORDNER;
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		$basis = trailingslashit( $up['basedir'] ) . 'hkl-privat';
		if ( ! file_exists( $basis . '/.htaccess' ) ) {
			file_put_contents( $basis . '/.htaccess', "Require all denied\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		foreach ( array( $basis, $dir ) as $d ) {
			if ( ! file_exists( $d . '/index.php' ) ) {
				file_put_contents( $d . '/index.php', "<?php // Kein Zugriff.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			}
		}
		return $dir;
	}

	private static function pfad( $datei ) {
		$up = wp_upload_dir();
		return trailingslashit( $up['basedir'] ) . self::ORDNER . '/' . basename( (string) $datei );
	}

	private static function ist_vorstand() {
		return current_user_can( self::CAP );
	}

	/** Darf der aktuelle Benutzer die Datei von $user_id sehen bzw. hochladen? */
	private static function darf( $user_id ) {
		return is_user_logged_in() && ( get_current_user_id() === (int) $user_id || self::ist_vorstand() );
	}

	/**
	 * Hochgeladene Datei prüfen und speichern. Gibt true oder eine Fehlermeldung zurück.
	 *
	 * @param int   $user_id Mitglied.
	 * @param array $f       Eintrag aus $_FILES.
	 */
	private static function speichern( $user_id, $f ) {
		if ( empty( $f['tmp_name'] ) || ! is_uploaded_file( $f['tmp_name'] ) || ! empty( $f['error'] ) ) {
			return 'Bitte eine Datei auswählen.';
		}
		if ( (int) $f['size'] > self::MAX ) {
			return 'Die Datei ist zu gross (höchstens 10 MB).';
		}
		$typen = array(
			'pdf'  => 'application/pdf',
			'jpg'  => 'image/jpeg',
			'jpeg' => 'image/jpeg',
			'png'  => 'image/png',
		);
		$check = wp_check_filetype_and_ext( $f['tmp_name'], $f['name'], $typen );
		if ( empty( $check['ext'] ) ) {
			return 'Bitte ein PDF oder ein Foto (JPG, PNG) hochladen.';
		}
		$alt  = self::datei( $user_id );
		$name = 'einwilligung-' . (int) $user_id . '-' . wp_generate_password( 24, false, false ) . '.' . $check['ext'];
		$ziel = trailingslashit( self::ordner() ) . $name;
		if ( ! move_uploaded_file( $f['tmp_name'], $ziel ) ) {
			return 'Die Datei konnte nicht gespeichert werden.';
		}
		if ( $alt ) {
			wp_delete_file( self::pfad( $alt['datei'] ) );
		}
		update_user_meta(
			$user_id,
			self::META,
			array(
				'datei' => $name,
				'typ'   => $check['type'],
				'am'    => current_time( 'mysql' ),
				'von'   => get_current_user_id(),
			)
		);
		return true;
	}

	public static function loeschen( $user_id ) {
		$d = self::datei( $user_id );
		if ( $d ) {
			wp_delete_file( self::pfad( $d['datei'] ) );
		}
		delete_user_meta( $user_id, self::META );
	}

	/* ------------------------------------------------------------------ *
	 * Formular zum Ausdrucken
	 * ------------------------------------------------------------------ */

	public static function formular() {
		if ( ! isset( $_GET['hkl_einwilligung'] ) || 'formular' !== $_GET['hkl_einwilligung'] ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		nocache_headers();
		$u      = is_user_logged_in() ? wp_get_current_user() : null;
		$name   = $u ? trim( $u->first_name . ' ' . $u->last_name ) : '';
		$geb    = $u ? (string) get_user_meta( $u->ID, 'hkl_geburtsdatum', true ) : '';
		$geb    = $geb ? wp_date( 'd.m.Y', strtotime( $geb . ' 12:00' ) ) : '';
		$adr    = $u ? trim( get_user_meta( $u->ID, 'hkl_strasse', true ) . ', ' . get_user_meta( $u->ID, 'hkl_plz', true ) . ' ' . get_user_meta( $u->ID, 'hkl_ort', true ), ' ,' ) : '';
		$h      = $u ? get_user_meta( $u->ID, 'hkl_haftung', true ) : '';
		$eltern = is_array( $h ) && ! empty( $h['erziehungsberechtigt'] ) ? $h['erziehungsberechtigt'] : '';
		$feld   = function ( $label, $wert ) {
			return '<div class="feld"><span class="l">' . esc_html( $label ) . '</span><span class="w">' . esc_html( $wert ) . '</span></div>';
		};
		header( 'Content-Type: text/html; charset=utf-8' );
		echo '<!DOCTYPE html><html lang="de-CH"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">';
		echo '<title>Einwilligung der Eltern – Historische Kampfkunst Luzern</title><style>';
		echo 'body{font:15px/1.5 -apple-system,Segoe UI,Roboto,Arial,sans-serif;color:#111;max-width:720px;margin:24px auto;padding:0 20px}';
		echo 'h1{font-size:1.4em;margin:0 0 4px}h2{font-size:1.05em;margin:22px 0 8px}.sub{color:#555;margin:0 0 18px}';
		echo '.feld{display:flex;gap:10px;align-items:flex-end;margin:12px 0}.feld .l{white-space:nowrap;min-width:220px}.feld .w{flex:1;border-bottom:1px solid #333;min-height:1.4em;padding:0 4px}';
		echo '.box{border:1px solid #bbb;border-radius:6px;padding:10px 14px;margin:14px 0}.knopf{display:inline-block;margin:0 0 18px;padding:8px 16px;background:#1565c0;color:#fff;border:0;border-radius:6px;font-size:1em;cursor:pointer}';
		echo '.unter{display:flex;gap:30px;margin-top:34px}.unter div{flex:1}.unter .w{display:block;border-bottom:1px solid #333;height:40px}.klein{font-size:.85em;color:#555}';
		echo '@media print{.knopf,.hinweis{display:none}body{margin:0}}';
		echo '</style></head><body>';
		echo '<p class="hinweis"><button class="knopf" type="button" id="drucken">🖨️ Drucken / als PDF speichern</button><br><span class="klein">Ausdrucken, von dir und einer erziehungsberechtigten Person unterschreiben lassen und danach unter «Mein Konto» als PDF oder Foto hochladen. Du kannst es auch im Training dem Vorstand abgeben.</span></p>';
		echo '<h1>Einwilligung der Eltern</h1><p class="sub">Verein Historische Kampfkunst Luzern – Mitgliedschaft und Training für Jugendliche von 14 bis 17 Jahren (Statuten Art. 5)</p>';
		echo '<h2>Mitglied</h2>' . $feld( 'Vorname und Name', $name ) . $feld( 'Geburtsdatum', $geb ) . $feld( 'Adresse', $adr ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<h2>Erziehungsberechtigte Person</h2>' . $feld( 'Vorname und Name', $eltern ) . $feld( 'Telefon', '' ) . $feld( 'E-Mail', '' ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<div class="box"><p>Ich bin damit einverstanden, dass die oben genannte Person Mitglied des Vereins Historische Kampfkunst Luzern wird und an den Trainings teilnimmt.</p>';
		echo '<p>Ich habe die Vereinsstatuten und die Teilnahmebedingungen zur Kenntnis genommen und mit der jugendlichen Person besprochen. Mir ist bekannt, dass das Fechttraining mit Risiken verbunden ist, die Teilnahme auf eigene Gefahr erfolgt und die Versicherung Sache der Teilnehmenden ist.</p>';
		echo '<p>Ich nehme zur Kenntnis, dass der Jahresbeitrag gemäss Statuten geschuldet ist.</p></div>';
		echo '<div class="unter"><div><span class="w"></span>Ort, Datum</div><div><span class="w"></span>Unterschrift erziehungsberechtigte Person</div></div>';
		echo '<div class="unter"><div><span class="w"></span>Ort, Datum</div><div><span class="w"></span>Unterschrift Mitglied</div></div>';
		echo '<script>document.getElementById("drucken").addEventListener("click",function(){window.print();});</script>';
		echo '</body></html>';
		exit;
	}

	/* ------------------------------------------------------------------ *
	 * Hochladen und Abrufen
	 * ------------------------------------------------------------------ */

	public static function handle_upload() {
		$uid = isset( $_POST['u'] ) ? (int) $_POST['u'] : get_current_user_id(); // phpcs:ignore WordPress.Security.NonceVerification
		check_admin_referer( 'hkl_einwilligung_upload_' . $uid );
		if ( ! self::darf( $uid ) ) {
			wp_die( 'Keine Berechtigung.' );
		}
		$zurueck = wp_get_referer() ? remove_query_arg( 'hkl_msg', wp_get_referer() ) : HKL_Konto::seite_url();
		$r       = isset( $_FILES['datei'] ) ? self::speichern( $uid, $_FILES['datei'] ) : 'Bitte eine Datei auswählen.'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( true !== $r ) {
			set_transient( 'hkl_einw_fehler_' . get_current_user_id(), $r, 5 * MINUTE_IN_SECONDS );
			wp_safe_redirect( add_query_arg( 'hkl_msg', 'einw_fehler', $zurueck ) . '#hkl-einwilligung' );
			exit;
		}
		if ( get_current_user_id() === $uid ) {
			self::mail_vorstand( $uid );
		}
		wp_safe_redirect( add_query_arg( 'hkl_msg', 'einw_ok', $zurueck ) . '#hkl-einwilligung' );
		exit;
	}

	public static function handle_datei() {
		$uid = isset( $_GET['u'] ) ? (int) $_GET['u'] : 0; // phpcs:ignore WordPress.Security.NonceVerification
		check_admin_referer( 'hkl_einwilligung_datei_' . $uid );
		$d = self::darf( $uid ) ? self::datei( $uid ) : null;
		if ( ! $d ) {
			wp_die( 'Datei nicht gefunden oder keine Berechtigung.' );
		}
		$p    = self::pfad( $d['datei'] );
		$user = get_userdata( $uid );
		$ext  = pathinfo( $p, PATHINFO_EXTENSION );
		nocache_headers();
		header( 'Content-Type: ' . ( ! empty( $d['typ'] ) ? $d['typ'] : 'application/octet-stream' ) );
		header( 'Content-Disposition: inline; filename="' . sanitize_file_name( 'Einwilligung ' . ( $user ? $user->display_name : $uid ) ) . '.' . $ext . '"' );
		header( 'Content-Length: ' . filesize( $p ) );
		header( 'X-Robots-Tag: noindex' );
		readfile( $p ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}

	private static function mail_vorstand( $user_id ) {
		$an = class_exists( 'HKL_Beitritt' ) ? (string) get_option( HKL_Beitritt::OPT_MAIL, get_option( 'admin_email' ) ) : (string) get_option( 'admin_email' );
		$u  = get_userdata( $user_id );
		if ( ! is_email( $an ) || ! $u ) {
			return;
		}
		wp_mail(
			$an,
			'Einwilligung der Eltern hochgeladen: ' . $u->display_name,
			$u->display_name . " hat die unterschriebene Einwilligung der Eltern hochgeladen.\n\nAnsehen (nur mit Vorstands-Login): " . admin_url( 'user-edit.php?user_id=' . (int) $user_id ) . "#hkl-einwilligung\n"
		);
	}

	/* ------------------------------------------------------------------ *
	 * Anzeige: Mein Konto (Mitglied) und Benutzerprofil (Vorstand)
	 * ------------------------------------------------------------------ */

	/** Kasten unter «Mein Konto», nur für Mitglieder unter 18. */
	public static function kasten() {
		$uid = get_current_user_id();
		if ( ! $uid || ! self::noetig( $uid ) ) {
			return '';
		}
		$msg = isset( $_GET['hkl_msg'] ) ? sanitize_key( $_GET['hkl_msg'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$d   = self::datei( $uid );
		$h   = '<div class="hkl-abschnitt" id="hkl-einwilligung"><h4>Einwilligung der Eltern</h4>';
		if ( 'einw_ok' === $msg ) {
			$h .= '<div class="hkl-okbox">Danke, die Einwilligung ist hochgeladen.</div>';
		} elseif ( 'einw_fehler' === $msg ) {
			$f  = get_transient( 'hkl_einw_fehler_' . $uid );
			$h .= '<div class="hkl-fehlerbox">' . esc_html( $f ? $f : 'Das Hochladen hat nicht geklappt.' ) . '</div>';
		}
		if ( $d ) {
			$h .= '<p class="hkl-klein" style="text-align:left;margin:0 0 8px">✅ Hochgeladen am ' . esc_html( wp_date( 'd.m.Y', strtotime( get_gmt_from_date( $d['am'] ) ) ) ) . ' · <a href="' . esc_url( self::datei_url( $uid ) ) . '" target="_blank" rel="noopener">ansehen</a>. Du kannst sie bei Bedarf ersetzen.</p>';
		} else {
			$h .= '<p class="hkl-klein" style="text-align:left;margin:0 0 8px">Unter 18 braucht es laut Statuten die <strong>schriftliche Einwilligung</strong> einer erziehungsberechtigten Person. <a href="' . esc_url( self::formular_url() ) . '" target="_blank" rel="noopener">📄 Formular öffnen und ausdrucken</a>, unterschreiben lassen und hier als PDF oder Foto hochladen. Du kannst es auch im Training dem Vorstand abgeben.</p>';
		}
		$h .= '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		$h .= '<input type="hidden" name="action" value="hkl_einwilligung_upload"><input type="hidden" name="u" value="' . (int) $uid . '">' . wp_nonce_field( 'hkl_einwilligung_upload_' . $uid, '_wpnonce', true, false );
		$h .= '<input type="file" name="datei" accept="application/pdf,image/jpeg,image/png" required>';
		$h .= '<button type="submit">' . ( $d ? 'Ersetzen' : 'Hochladen' ) . '</button></form>';
		$h .= '<p class="hkl-klein" style="text-align:left;margin:6px 0 0">Nur du und der Vorstand können die Datei sehen.</p></div>';
		return $h;
	}

	public static function form_tag() {
		echo ' enctype="multipart/form-data"';
	}

	public static function profil( $user ) {
		if ( ! self::ist_vorstand() ) {
			return;
		}
		$d = self::datei( $user->ID );
		if ( ! $d && ! self::noetig( $user->ID ) ) {
			return;
		}
		echo '<h2 id="hkl-einwilligung">Einwilligung der Eltern (unter 18)</h2><table class="form-table"><tr><th>Unterschriebenes Formular</th><td>';
		if ( $d ) {
			$von = get_userdata( (int) $d['von'] );
			echo '✅ <a href="' . esc_url( self::datei_url( $user->ID ) ) . '" target="_blank" rel="noopener">ansehen</a> · hochgeladen am ' . esc_html( wp_date( 'd.m.Y', strtotime( get_gmt_from_date( $d['am'] ) ) ) ) . ( $von ? ' von ' . esc_html( $von->display_name ) : '' );
			echo '<br><label><input type="checkbox" name="hkl_einw_loeschen" value="1"> Datei löschen</label><br>';
		} else {
			echo '<strong>fehlt noch</strong> · <a href="' . esc_url( self::formular_url() ) . '" target="_blank" rel="noopener">leeres Formular zum Ausdrucken</a><br>';
		}
		echo '<input type="file" name="hkl_einwilligung" accept="application/pdf,image/jpeg,image/png" style="margin-top:6px">';
		echo '<p class="description">PDF oder Foto des unterschriebenen Formulars, höchstens 10 MB. Wird geschützt gespeichert (nicht in der Mediathek) und ist nur für den Vorstand und das Mitglied sichtbar.</p></td></tr></table>';
	}

	public static function profil_speichern( $user_id ) {
		if ( ! self::ist_vorstand() ) {
			return;
		}
		// Nonce prüft WordPress beim Speichern des Profils (update-user_{id}).
		if ( ! empty( $_POST['hkl_einw_loeschen'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			self::loeschen( $user_id );
		}
		if ( ! empty( $_FILES['hkl_einwilligung']['tmp_name'] ) ) {
			$r = self::speichern( $user_id, $_FILES['hkl_einwilligung'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			if ( true !== $r ) {
				add_action(
					'user_profile_update_errors',
					function ( $errors ) use ( $r ) {
						$errors->add( 'hkl_einwilligung', 'Einwilligung: ' . $r );
					}
				);
			}
		}
	}
}
