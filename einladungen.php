<?php
/**
 * Mitglieder-Import und persönliche Einladungslinks.
 *
 * Ablauf: Vorstand importiert eine CSV (Vorname, Nachname, E-Mail, optional Adresse usw.) → Konten
 * mit Rolle «Mitglied» werden angelegt, ohne dass WordPress E-Mails verschickt → CSV mit persönlichen
 * Links wird heruntergeladen und in die Beitragsmail eingesetzt. Das Mitglied klickt den Link, füllt
 * den ganzen Anmeldebogen aus (bekannte Angaben sind vorausgefüllt) und ist danach eingeloggt.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class HKL_Einladungen {

	const META_HASH = 'hkl_einladung_hash';
	const META_BIS  = 'hkl_einladung_bis';
	const META_AKT  = 'hkl_aktiviert';
	const OPT_ZIEL  = 'hkl_ziel_url';
	const OPT_TAGE  = 'hkl_einladung_tage';
	const CAP       = 'create_users';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ) );
		add_action( 'admin_post_hkl_import', array( __CLASS__, 'handle_import' ) );
		add_action( 'admin_post_hkl_links_neu', array( __CLASS__, 'handle_links_neu' ) );
		add_action( 'admin_post_hkl_einladung_einstellungen', array( __CLASS__, 'handle_einstellungen' ) );
		add_action( 'login_form_hkl_einladung', array( __CLASS__, 'aktivierungsseite' ) );
		add_filter( 'auth_cookie_expiration', array( __CLASS__, 'cookie_dauer' ), 10, 3 );
	}

	/* ------------------------------------------------------------------ *
	 * Hilfsfunktionen
	 * ------------------------------------------------------------------ */

	private static function tage() {
		return max( 7, (int) get_option( self::OPT_TAGE, 90 ) );
	}

	private static function ziel_url() {
		$url = HKL_Bereich::seite_url( 'kalender' ); // Trainingsanmeldung im Mitgliederbereich
		$url = $url ? $url : (string) get_option( self::OPT_ZIEL, '' );
		return $url ? $url : home_url( '/' );
	}

	/** Erzeugt einen neuen Link (alter Link wird ungültig). */
	public static function neuer_link( $user_id ) {
		$token = wp_generate_password( 32, false, false );
		update_user_meta( $user_id, self::META_HASH, wp_hash_password( $token ) );
		update_user_meta( $user_id, self::META_BIS, time() + self::tage() * DAY_IN_SECONDS );
		return add_query_arg(
			array(
				'action' => 'hkl_einladung',
				'u'      => (int) $user_id,
				'k'      => $token,
			),
			wp_login_url()
		);
	}

	/** Für den Anmeldebogen (HKL_Beitritt): ist der persönliche Link gültig? */
	public static function token_ok( $user_id, $token ) {
		return self::pruefe_token( (int) $user_id, (string) $token );
	}

	/** Optionale Import-Spalten: Kopfzeilen-Varianten => Profilfeld. */
	private static function zusatz_spalten() {
		return array(
			'strasse'        => 'hkl_strasse',
			'adresse'        => 'hkl_strasse',
			'strasseundnr'   => 'hkl_strasse',
			'plz'            => 'hkl_plz',
			'postleitzahl'   => 'hkl_plz',
			'ort'            => 'hkl_ort',
			'wohnort'        => 'hkl_ort',
			'geburtsdatum'   => 'hkl_geburtsdatum',
			'geburtstag'     => 'hkl_geburtsdatum',
			'telefon'        => 'hkl_telefon',
			'tel'            => 'hkl_telefon',
			'mobile'         => 'hkl_telefon',
			'natel'          => 'hkl_telefon',
			'handy'          => 'hkl_telefon',
			'notfallkontakt' => 'hkl_notfall_name',
			'notfallname'    => 'hkl_notfall_name',
			'notfalltelefon' => 'hkl_notfall_tel',
			'notfalltel'     => 'hkl_notfall_tel',
		);
	}

	/** Geburtsdatum aus 31.12.1990, 31.12.90 oder 1990-12-31 in JJJJ-MM-TT umwandeln. */
	private static function datum( $s ) {
		$s = trim( (string) $s );
		if ( preg_match( '/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $s, $m ) ) {
			list( , $j, $mo, $t ) = $m;
		} elseif ( preg_match( '/^(\d{1,2})[.\/](\d{1,2})[.\/](\d{2}|\d{4})$/', $s, $m ) ) {
			list( , $t, $mo, $j ) = $m;
			if ( strlen( $j ) === 2 ) {
				$j = ( (int) $j > (int) wp_date( 'y' ) ? '19' : '20' ) . $j;
			}
		} else {
			return '';
		}
		return checkdate( (int) $mo, (int) $t, (int) $j ) ? sprintf( '%04d-%02d-%02d', $j, $mo, $t ) : '';
	}

	private static function pruefe_token( $user_id, $token ) {
		$hash = (string) get_user_meta( $user_id, self::META_HASH, true );
		$bis  = (int) get_user_meta( $user_id, self::META_BIS, true );
		if ( ! $hash || ! $token || $bis < time() ) {
			return false;
		}
		return wp_check_password( $token, $hash, $user_id );
	}

	/** Mitglieder bleiben ein Jahr eingeloggt (bei «angemeldet bleiben»). */
	public static function cookie_dauer( $dauer, $user_id, $remember ) {
		if ( $remember ) {
			$user = get_userdata( $user_id );
			if ( $user && in_array( HKL_Trainings::ROLE, (array) $user->roles, true ) ) {
				return YEAR_IN_SECONDS;
			}
		}
		return $dauer;
	}

	/** Liest CSV-Text (Komma, Semikolon oder Tab). Erkennt Kopfzeile mit Vorname/Nachname/E-Mail. */
	public static function parse_csv( $text ) {
		$text  = preg_replace( '/^\xEF\xBB\xBF/', '', (string) $text );
		$zeilen = preg_split( '/\r\n|\r|\n/', trim( $text ) );
		if ( ! $zeilen || '' === trim( $zeilen[0] ) ) {
			return array();
		}
		$erste = $zeilen[0];
		$trenn = ';';
		foreach ( array( ';', "\t", ',' ) as $t ) {
			if ( substr_count( $erste, $t ) >= 1 ) {
				$trenn = $t;
				break;
			}
		}
		$idx  = array( 'vorname' => 0, 'nachname' => 1, 'email' => 2 );
		$zus  = array();
		$map  = self::zusatz_spalten();
		$kopf = array_map( 'strtolower', array_map( 'trim', str_getcsv( $erste, $trenn ) ) );
		$hat_kopf = false;
		foreach ( $kopf as $i => $k ) {
			$k = str_replace( array( '-', ' ', '_' ), '', $k );
			if ( in_array( $k, array( 'vorname', 'firstname' ), true ) ) {
				$idx['vorname'] = $i;
				$hat_kopf       = true;
			} elseif ( in_array( $k, array( 'nachname', 'name', 'lastname' ), true ) ) {
				$idx['nachname'] = $i;
				$hat_kopf        = true;
			} elseif ( in_array( $k, array( 'email', 'mail', 'emailadresse' ), true ) ) {
				$idx['email'] = $i;
				$hat_kopf     = true;
			} elseif ( isset( $map[ $k ] ) && ! in_array( $map[ $k ], $zus, true ) ) {
				$zus[ $i ] = $map[ $k ];
			}
		}
		if ( $hat_kopf ) {
			array_shift( $zeilen );
		}
		$out = array();
		foreach ( $zeilen as $z ) {
			if ( '' === trim( $z ) ) {
				continue;
			}
			$f     = array_map( 'trim', str_getcsv( $z, $trenn ) );
			$zeile = array(
				'vorname'  => isset( $f[ $idx['vorname'] ] ) ? sanitize_text_field( $f[ $idx['vorname'] ] ) : '',
				'nachname' => isset( $f[ $idx['nachname'] ] ) ? sanitize_text_field( $f[ $idx['nachname'] ] ) : '',
				'email'    => isset( $f[ $idx['email'] ] ) ? sanitize_text_field( $f[ $idx['email'] ] ) : '',
				'profil'   => array(),
			);
			if ( $hat_kopf ) {
				foreach ( $zus as $i => $feld ) {
					$wert = isset( $f[ $i ] ) ? sanitize_text_field( $f[ $i ] ) : '';
					if ( 'hkl_geburtsdatum' === $feld ) {
						$wert = self::datum( $wert );
					}
					if ( '' !== $wert ) {
						$zeile['profil'][ $feld ] = $wert;
					}
				}
			}
			$out[] = $zeile;
		}
		return $out;
	}

	private static function csv_download( $rows, $name ) {
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $name . '"' );
		$fh = fopen( 'php://output', 'w' );
		fwrite( $fh, "\xEF\xBB\xBF" ); // Damit Excel die Umlaute korrekt anzeigt.
		fputcsv( $fh, array( 'Vorname', 'Nachname', 'E-Mail', 'Status', 'Einladungslink', 'Gueltig bis' ), ';' );
		foreach ( $rows as $r ) {
			fputcsv( $fh, $r, ';' );
		}
		fclose( $fh );
		exit;
	}

	private static function mitglieder() {
		return get_users(
			array(
				'role'    => HKL_Trainings::ROLE,
				'orderby' => 'display_name',
				'order'   => 'ASC',
			)
		);
	}

	/* ------------------------------------------------------------------ *
	 * Admin-Seite
	 * ------------------------------------------------------------------ */

	public static function admin_menu() {
		add_users_page( 'Mitglieder einladen', 'Mitglieder einladen', self::CAP, 'hkl-einladen', array( __CLASS__, 'page' ) );
	}

	public static function page() {
		$mitglieder = self::mitglieder();
		$offen      = 0;
		foreach ( $mitglieder as $m ) {
			if ( ! get_user_meta( $m->ID, self::META_AKT, true ) ) {
				$offen++;
			}
		}
		?>
		<div class="wrap">
			<h1>Mitglieder einladen</h1>
			<?php if ( isset( $_GET['fehler'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
				<div class="notice notice-error"><p>Keine gültigen Zeilen gefunden. Bitte Vorname, Nachname und E-Mail angeben.</p></div>
			<?php endif; ?>

			<h2>1. Mitglieder importieren</h2>
			<p>Eine Zeile pro Mitglied mit <strong>Vorname; Nachname; E-Mail</strong>. Du kannst die Spalten direkt aus der Tabelle «Finanzen» kopieren und hier einfügen (eine Kopfzeile ist erlaubt). Es werden <strong>keine E-Mails verschickt</strong>.</p>
			<p>Optional mit Kopfzeile weitere Spalten: <strong>Strasse, PLZ, Ort, Geburtsdatum, Telefon, Notfallkontakt, Notfalltelefon</strong> (Reihenfolge egal). Diese Angaben sind im Anmeldebogen bereits eingetragen, das Mitglied prüft und ergänzt sie nur noch. Bei bestehenden Konten werden nur leere Felder ergänzt.</p>
			<p>Nach dem Import lädt dein Browser eine CSV-Datei mit dem persönlichen Einladungslink jedes Mitglieds herunter. Diese Links setzt du in die Beitragsmail ein. Über den Link füllt das Mitglied den ganzen Anmeldebogen aus (Personalien, Notfallkontakt, Passwort, Ausrüstung, Teilnahmebedingungen). Bereits vorhandene Konten werden nicht doppelt angelegt, erhalten aber einen neuen Link.</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="hkl_import">
				<?php wp_nonce_field( 'hkl_import' ); ?>
				<textarea name="csv" rows="10" class="large-text code" placeholder="Vorname;Nachname;E-Mail;Strasse;PLZ;Ort;Geburtsdatum;Telefon&#10;Anna;Muster;anna@example.ch;Musterweg 1;6000;Luzern;31.12.1990;079 123 45 67"></textarea>
				<p><label><input type="checkbox" name="bestehend" value="1" checked> <strong>Bestehende Mitglieder:</strong> keine Willkommensmail, wenn sie ihr Konto aktivieren (sie erhalten den Link mit der Jahresrechnung)</label><br><span class="description">Häkchen nur entfernen, wenn du ganz neue Mitglieder importierst.</span></p>
				<?php submit_button( 'Importieren und Links herunterladen' ); ?>
			</form>

			<h2>2. Stand der Konten</h2>
			<p><?php echo (int) count( $mitglieder ); ?> Mitglieder, davon <?php echo (int) $offen; ?> noch nicht aktiviert.</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-bottom:1em">
				<input type="hidden" name="action" value="hkl_links_neu">
				<?php wp_nonce_field( 'hkl_links_neu' ); ?>
				<button class="button">Neue Links für alle nicht aktivierten Mitglieder herunterladen</button>
				<span class="description">Ältere Links dieser Mitglieder werden dabei ungültig (z.B. für eine Erinnerung).</span>
			</form>
			<?php if ( $mitglieder ) : ?>
				<table class="widefat striped" style="max-width:900px">
					<thead><tr><th>Name</th><th>E-Mail</th><th>Konto</th><th>Ausrüstung</th></tr></thead>
					<tbody>
					<?php
					$stati = HKL_Trainings::stati();
					foreach ( $mitglieder as $m ) :
						$akt = get_user_meta( $m->ID, self::META_AKT, true );
						$st  = HKL_Trainings::user_status( $m->ID );
						?>
						<tr>
							<td><?php echo esc_html( $m->display_name ); ?></td>
							<td><?php echo esc_html( $m->user_email ); ?></td>
							<td><?php echo $akt ? '✓ aktiviert am ' . esc_html( wp_date( 'd.m.Y', (int) $akt ) ) : 'noch nicht aktiviert'; ?></td>
							<td><?php echo $st ? HKL_Trainings::icon_svg( $st ) . ' ' . esc_html( $stati[ $st ]['kurz'] ) : '–'; // phpcs:ignore WordPress.Security.EscapeOutput ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>

			<h2>Einstellungen</h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="hkl_einladung_einstellungen">
				<?php wp_nonce_field( 'hkl_einladung_einstellungen' ); ?>
				<table class="form-table">
					<tr><th><label for="ziel">Seite nach der Aktivierung</label></th>
						<td><input type="url" class="regular-text" id="ziel" name="ziel" value="<?php echo esc_attr( get_option( self::OPT_ZIEL, '' ) ); ?>" placeholder="<?php echo esc_attr( home_url( '/trainings/' ) ); ?>">
						<p class="description">Wird nur verwendet, falls die Seite «Trainings &amp; Anmeldung» im Mitgliederbereich fehlt. Sonst landen neue Mitglieder direkt dort.</p></td></tr>
					<tr><th><label for="tage">Links gültig für</label></th>
						<td><input type="number" min="7" max="365" id="tage" name="tage" value="<?php echo (int) self::tage(); ?>"> Tage</td></tr>
				</table>
				<?php submit_button( 'Einstellungen speichern', 'secondary' ); ?>
			</form>
		</div>
		<?php
	}

	public static function handle_einstellungen() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'Keine Berechtigung.' );
		}
		check_admin_referer( 'hkl_einladung_einstellungen' );
		update_option( self::OPT_ZIEL, esc_url_raw( wp_unslash( isset( $_POST['ziel'] ) ? $_POST['ziel'] : '' ) ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		update_option( self::OPT_TAGE, max( 7, min( 365, (int) ( isset( $_POST['tage'] ) ? $_POST['tage'] : 90 ) ) ) );
		wp_safe_redirect( admin_url( 'users.php?page=hkl-einladen' ) );
		exit;
	}

	private static function zeile( $user, $vorname, $nachname, $status ) {
		$link = self::neuer_link( $user->ID );
		return array(
			$vorname ? $vorname : $user->first_name,
			$nachname ? $nachname : $user->last_name,
			$user->user_email,
			$status,
			$link,
			wp_date( 'd.m.Y', (int) get_user_meta( $user->ID, self::META_BIS, true ) ),
		);
	}

	public static function handle_import() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'Keine Berechtigung.' );
		}
		check_admin_referer( 'hkl_import' );
		$daten = self::parse_csv( wp_unslash( isset( $_POST['csv'] ) ? $_POST['csv'] : '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$rows  = array();
		$best  = ! empty( $_POST['bestehend'] ); // phpcs:ignore WordPress.Security.NonceVerification
		foreach ( $daten as $d ) {
			if ( ! is_email( $d['email'] ) || sanitize_email( $d['email'] ) !== $d['email'] ) {
				$rows[] = array( $d['vorname'], $d['nachname'], $d['email'], 'FEHLER: ungültige E-Mail', '', '' );
				continue;
			}
			$user = get_user_by( 'email', $d['email'] );
			if ( $user ) {
				if ( user_can( $user, 'edit_posts' ) ) {
					$rows[] = array( $d['vorname'], $d['nachname'], $d['email'], 'übersprungen: Konto mit Admin-/Redaktionsrechten', '', '' );
					continue;
				}
				if ( ! in_array( HKL_Trainings::ROLE, (array) $user->roles, true ) ) {
					$user->add_role( HKL_Trainings::ROLE );
				}
				if ( $best ) {
					update_user_meta( $user->ID, 'hkl_bestehend', '1' );
				}
				self::profil_speichern( $user->ID, $d['profil'], false );
				$status = get_user_meta( $user->ID, self::META_AKT, true ) ? 'bestehend, bereits aktiviert' : 'bestehend';
				$rows[] = self::zeile( $user, $d['vorname'], $d['nachname'], $status );
				continue;
			}
			$id = wp_insert_user(
				array(
					'user_login'           => $d['email'],
					'user_email'           => $d['email'],
					'user_pass'            => wp_generate_password( 24 ),
					'first_name'           => $d['vorname'],
					'last_name'            => $d['nachname'],
					'display_name'         => trim( $d['vorname'] . ' ' . $d['nachname'] ),
					'role'                 => HKL_Trainings::ROLE,
					'show_admin_bar_front' => 'false',
				)
			);
			if ( is_wp_error( $id ) ) {
				$rows[] = array( $d['vorname'], $d['nachname'], $d['email'], 'FEHLER: ' . $id->get_error_message(), '', '' );
				continue;
			}
			if ( $best ) {
				update_user_meta( $id, 'hkl_bestehend', '1' );
			}
			self::profil_speichern( $id, $d['profil'], true );
			$rows[] = self::zeile( get_userdata( $id ), $d['vorname'], $d['nachname'], 'neu angelegt' );
		}
		if ( ! $rows ) {
			wp_safe_redirect( admin_url( 'users.php?page=hkl-einladen&fehler=1' ) );
			exit;
		}
		self::csv_download( $rows, 'einladungslinks-' . wp_date( 'Y-m-d' ) . '.csv' );
	}

	/** Importierte Profilangaben speichern. Bei bestehenden Konten nur leere Felder ergänzen. */
	private static function profil_speichern( $user_id, $profil, $ueberschreiben ) {
		foreach ( (array) $profil as $k => $v ) {
			if ( $ueberschreiben || '' === (string) get_user_meta( $user_id, $k, true ) ) {
				update_user_meta( $user_id, $k, $v );
			}
		}
	}

	public static function handle_links_neu() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'Keine Berechtigung.' );
		}
		check_admin_referer( 'hkl_links_neu' );
		$rows = array();
		foreach ( self::mitglieder() as $m ) {
			if ( ! get_user_meta( $m->ID, self::META_AKT, true ) ) {
				$rows[] = self::zeile( $m, '', '', 'nicht aktiviert' );
			}
		}
		self::csv_download( $rows, 'einladungslinks-erinnerung-' . wp_date( 'Y-m-d' ) . '.csv' );
	}

	/* ------------------------------------------------------------------ *
	 * Aktivierungsseite (wp-login.php?action=hkl_einladung&u=…&k=…)
	 * ------------------------------------------------------------------ */

	public static function aktivierungsseite() {
		$user_id = isset( $_REQUEST['u'] ) ? (int) $_REQUEST['u'] : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$token   = isset( $_REQUEST['k'] ) ? preg_replace( '/[^A-Za-z0-9]/', '', wp_unslash( $_REQUEST['k'] ) ) : ''; // phpcs:ignore WordPress.Security
		$user    = $user_id ? get_userdata( $user_id ) : false;
		$gueltig = $user && self::pruefe_token( $user_id, $token );

		if ( ! $gueltig ) {
			if ( $user && get_user_meta( $user_id, self::META_AKT, true ) ) {
				$text = 'Dein Konto ist bereits aktiviert. Du kannst dich mit deiner E-Mail-Adresse und deinem Passwort einloggen.';
			} else {
				$text = 'Dieser Link ist ungültig oder abgelaufen. Bitte melde dich beim Vorstand, dann erhältst du einen neuen.';
			}
			login_header( 'Konto aktivieren', '<p class="message">' . esc_html( $text ) . '</p>' );
			echo '<p id="nav"><a href="' . esc_url( HKL_Konto::login_url( self::ziel_url() ) ) . '">Zum Login</a> | <a href="' . esc_url( wp_lostpassword_url() ) . '">Passwort vergessen?</a></p>';
			login_footer();
			exit;
		}

		// Seit 2.33: Der persönliche Link führt zum ganzen Anmeldebogen (Personalien, Notfallkontakt,
		// Teilnahmebedingungen), vorausgefüllt mit den bekannten Angaben. Das kurze Formular unten
		// bleibt nur als Rückfall, falls die Seite «Beitritt» fehlt.
		$bogen = class_exists( 'HKL_Beitritt' ) ? HKL_Beitritt::einladung_url( $user_id, $token ) : '';
		if ( $bogen ) {
			wp_safe_redirect( $bogen );
			exit;
		}

		$fehler = new WP_Error();
		if ( 'POST' === $_SERVER['REQUEST_METHOD'] ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			check_admin_referer( 'hkl_aktivieren_' . $user_id );
			$pw1    = isset( $_POST['pw1'] ) ? (string) wp_unslash( $_POST['pw1'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			$pw2    = isset( $_POST['pw2'] ) ? (string) wp_unslash( $_POST['pw2'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			$status = isset( $_POST['ausruestung'] ) ? sanitize_key( $_POST['ausruestung'] ) : '';
			if ( strlen( $pw1 ) < 8 ) {
				$fehler->add( 'pw', 'Das Passwort muss mindestens 8 Zeichen lang sein.' );
			} elseif ( $pw1 !== $pw2 ) {
				$fehler->add( 'pw', 'Die beiden Passwörter stimmen nicht überein.' );
			}
			if ( ! isset( HKL_Trainings::stati()[ $status ] ) ) {
				$fehler->add( 'st', 'Bitte wähle deine Ausrüstung.' );
			}
			if ( ! $fehler->has_errors() ) {
				wp_set_password( $pw1, $user_id );
				update_user_meta( $user_id, HKL_Trainings::USER_META, $status );
				update_user_meta( $user_id, self::META_AKT, time() );
				delete_user_meta( $user_id, self::META_HASH );
				delete_user_meta( $user_id, self::META_BIS );
				do_action( 'hkl_neues_mitglied', $user_id );
				wp_set_current_user( $user_id );
				wp_set_auth_cookie( $user_id, true );
				wp_safe_redirect( add_query_arg( 'hkl_msg', 'willkommen', self::ziel_url() ) );
				exit;
			}
		}

		$vorname = $user->first_name ? $user->first_name : $user->display_name;
		$akt     = isset( $_POST['ausruestung'] ) ? sanitize_key( $_POST['ausruestung'] ) : HKL_Trainings::user_status( $user_id ); // phpcs:ignore WordPress.Security.NonceVerification
		login_header( 'Konto aktivieren', '<p class="message">Hallo ' . esc_html( $vorname ) . ', willkommen! Wähle ein Passwort und deine Ausrüstung, dann bist du startklar.</p>', $fehler );
		?>
		<form method="post" action="<?php echo esc_url( add_query_arg( array( 'action' => 'hkl_einladung', 'u' => $user_id, 'k' => $token ), wp_login_url() ) ); ?>">
			<?php wp_nonce_field( 'hkl_aktivieren_' . $user_id ); ?>
			<p><label>Dein Login (E-Mail)<br><input type="text" class="input" value="<?php echo esc_attr( $user->user_email ); ?>" readonly autocomplete="username"></label></p>
			<p><label for="pw1">Neues Passwort (mind. 8 Zeichen)</label>
				<input type="password" name="pw1" id="pw1" class="input" autocomplete="new-password" required minlength="8"></p>
			<p><label for="pw2">Passwort wiederholen</label>
				<input type="password" name="pw2" id="pw2" class="input" autocomplete="new-password" required minlength="8"></p>
			<fieldset style="margin:0 0 16px">
				<legend style="margin-bottom:6px">Meine Fechtausrüstung</legend>
				<?php foreach ( HKL_Trainings::stati() as $k => $s ) : ?>
					<label style="display:flex;align-items:center;gap:6px;margin-bottom:8px">
						<input type="radio" name="ausruestung" value="<?php echo esc_attr( $k ); ?>" <?php checked( $akt, $k ); ?> required>
						<?php echo HKL_Trainings::icon_svg( $k ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
						<?php echo esc_html( $s['label'] ); ?>
					</label>
				<?php endforeach; ?>
				<p style="font-size:12px;color:#666;margin-top:4px">Du kannst das später jederzeit und auch pro Training ändern.</p>
			</fieldset>
			<p class="submit"><button type="submit" class="button button-primary button-large">Konto aktivieren</button></p>
		</form>
		<?php
		login_footer();
		exit;
	}
}
