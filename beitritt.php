<?php
/**
 * Beitritt über einen privaten Link: Personalien erfassen, Teilnahmebedingungen (Haftungsausschluss)
 * akzeptieren, Konto anlegen. Der Vorstand erhält eine E-Mail mit dem Kontakt als vCard (für WhatsApp).
 * Shortcode [hkl_beitritt] auf der automatisch angelegten, nirgends verlinkten Seite «Beitritt».
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class HKL_Beitritt {

	const OPT_CODE   = 'hkl_beitritt_code';
	const OPT_AKTIV  = 'hkl_beitritt_aktiv';
	const OPT_MAIL   = 'hkl_beitritt_mail';
	const OPT_TEXT   = 'hkl_haftung_text';
	const OPT_ARCHIV = 'hkl_haftung_archiv';
	const OPT_SEITE  = 'hkl_seite_beitritt';
	const OPT_STAT   = 'hkl_statuten_url';
	const META_VERST = '_hkl_versteckt';

	/** Profilfelder: Schlüssel => [Bezeichnung, Pflicht, Typ]. */
	public static function felder() {
		return array(
			'hkl_strasse'      => array( 'Strasse und Nr.', true, 'text' ),
			'hkl_plz'          => array( 'PLZ', true, 'text' ),
			'hkl_ort'          => array( 'Ort', true, 'text' ),
			'hkl_geburtsdatum' => array( 'Geburtsdatum', true, 'date' ),
			'hkl_telefon'      => array( 'Telefon (Mobile, für WhatsApp)', true, 'tel' ),
			'hkl_medizin'      => array( 'Für das Training relevante medizinische Informationen (Allergien, Asthma, Erkrankungen …)', false, 'textarea' ),
			'hkl_notfall_name' => array( 'Notfallkontakt: Vorname und Name', true, 'text' ),
			'hkl_notfall_tel'  => array( 'Notfallkontakt: Telefon', true, 'tel' ),
		);
	}

	public static function init() {
		add_shortcode( 'hkl_beitritt', array( __CLASS__, 'shortcode' ) );
		add_action( 'admin_post_nopriv_hkl_beitritt', array( __CLASS__, 'handle' ) );
		add_action( 'admin_post_hkl_beitritt', array( __CLASS__, 'handle' ) );
		add_action( 'admin_post_hkl_beitritt_einstellungen', array( __CLASS__, 'handle_einstellungen' ) );
		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ) );
		add_filter( 'get_pages', array( __CLASS__, 'verstecken' ) );
		add_filter( 'wp_robots', array( __CLASS__, 'noindex' ) );
		add_action( 'show_user_profile', array( __CLASS__, 'profil' ), 5 );
		add_action( 'edit_user_profile', array( __CLASS__, 'profil' ), 5 );
	}

	/* ------------------------------------------------------------------ *
	 * Einrichtung
	 * ------------------------------------------------------------------ */

	public static function install() {
		if ( ! get_option( self::OPT_CODE ) ) {
			update_option( self::OPT_CODE, wp_generate_password( 20, false, false ) );
		}
		if ( false === get_option( self::OPT_AKTIV ) ) {
			update_option( self::OPT_AKTIV, '1' );
		}
		if ( ! get_option( self::OPT_MAIL ) ) {
			update_option( self::OPT_MAIL, get_option( 'admin_email' ) );
		}
		if ( ! get_option( self::OPT_TEXT ) ) {
			update_option( self::OPT_TEXT, self::standard_text() );
		} else {
			// 2.7.4: Überschrift und Vereinsname in bestehenden Bedingungen anpassen (ergibt automatisch eine neue Fassung).
			$alt = (string) get_option( self::OPT_TEXT );
			$neu = str_replace(
				array( "\nMaterial-Regelungen", '«Historische-kampfkunst.ch» lehnt', '«Historische-Kampfkunst.ch» lehnt', 'Historische-kampfkunst.ch lehnt' ),
				array( "\nMaterialregelungen", 'Der Verein Historische Kampfkunst Luzern lehnt', 'Der Verein Historische Kampfkunst Luzern lehnt', 'Der Verein Historische Kampfkunst Luzern lehnt' ),
				$alt
			);
			if ( $neu !== $alt ) {
				update_option( self::OPT_TEXT, $neu );
			}
		}
		$id = (int) get_option( self::OPT_SEITE );
		if ( ! $id || 'page' !== get_post_type( $id ) || 'trash' === get_post_status( $id ) ) {
			$id = (int) wp_insert_post(
				array(
					'post_type'    => 'page',
					'post_status'  => 'publish',
					'post_title'   => 'Beitritt',
					'post_name'    => 'beitritt',
					'post_content' => '<!-- wp:shortcode -->[hkl_beitritt]<!-- /wp:shortcode -->',
				)
			);
			if ( $id ) {
				update_option( self::OPT_SEITE, $id );
			}
		}
		if ( $id ) {
			update_post_meta( $id, self::META_VERST, '1' );
		}
	}

	public static function standard_text() {
		return "Teilnahmebedingungen «Historische Kampfkunst Luzern»

Verhaltensregeln
- Stop ist STOP. Jeder Teilnehmer hat jederzeit das Recht, eine Übung abzubrechen, und das muss anstandslos akzeptiert werden. Die Teilnahme an allen Übungen ist immer freiwillig und muss nach eigenem Ermessen der Physiologie und der Fähigkeiten vom Teilnehmenden selbst abgewogen werden.
- Den Anweisungen der Trainingsleitung ist Folge zu leisten. Die Trainingsleitung kann nach eigenem Ermessen Teilnehmer vom Training ausschliessen und der Halle verweisen, wenn deren Verhalten andere Teilnehmer gefährdet oder deren Grenzen überschreitet.
- Keine übermässige Gewalt. Alleine kann man nicht fechten. Sei der bestmögliche Trainingspartner und schone dein Gegenüber so gut wie möglich.

Materialregelungen
- Die Ausrüstung muss von der Trainingsleitung akzeptiert werden, um Schaden an der Ausrüstung anderer und Personen zu verhindern.
- Vor der Benutzung eigener Trainingsgegenstände sind die Mittrainierenden über besondere Risiken und Gefahren zu informieren.
- Insbesondere dürfen ohne ausdrückliche Erlaubnis der Trainingsleitung keine scharf geschliffenen Waffen oder waffenähnliche Gegenstände im Trainingsraum vorhanden sein bzw. benutzt werden. Scharfe Klingen müssen immer sicher und separiert von stumpfen Trainingsgeräten verstaut sein. Sie sollen gekennzeichnet sein, um Verwechslungen zu verhindern, und dürfen niemals ohne deutliche Erwähnung ihrer Eigenschaft weitergegeben werden.

Rechtliches
- Teilnehmen können alle, welche nicht an einer Krankheit oder einer psychischen oder physischen Beeinträchtigung leiden, welche beim Training eine Gefahr für die eigene Gesundheit oder die Gesundheit anderer Personen darstellen kann.
- Die Teilnahme an den Trainingseinheiten ist mit Risiken verbunden und erfolgt auf eigene Gefahr.
- Versicherung ist Sache der Teilnehmer.
- Der Verein Historische Kampfkunst Luzern lehnt jede Haftung für alle Schäden ab, die im (direkten oder indirekten) Zusammenhang mit der Teilnahme an Trainingseinheiten entstehen können. Speziell dann, wenn die vorliegenden Teilnahmebedingungen missachtet, umgangen oder verletzt wurden.
- Die Teilnehmenden erklären sich hiermit bereit, im Training gelernte Techniken nicht missbräuchlich zu nutzen.
- Bei Verstössen gegen die Teilnahmebedingungen kann ein Ausschluss von der Trainingsleitung verhängt werden. Dabei besteht kein Anspruch auf eine Erstattung des Kostenbeitrages.
- Die Teilnahmebedingungen sind von allen Teilnehmern vor dem ersten Training zu studieren und anzuerkennen. Bei Jugendlichen (ab 14 Jahren bis unter 18 Jahren) muss eine erziehungsberechtigte Person die Teilnahmebedingungen mit dem Jugendlichen besprechen und das Einverständnis ebenfalls bestätigen.";
	}

	public static function link() {
		$id = (int) get_option( self::OPT_SEITE );
		return $id ? add_query_arg( 'code', get_option( self::OPT_CODE ), get_permalink( $id ) ) : '';
	}

	private static function code_ok( $code ) {
		return '1' === (string) get_option( self::OPT_AKTIV ) && $code && hash_equals( (string) get_option( self::OPT_CODE ), (string) $code );
	}

	/**
	 * Persönlicher Link aus der Jahresrechnung (u + k): vorbereitetes, noch nicht aktiviertes Konto.
	 * Gibt den Benutzer zurück, wenn der Link gültig ist, sonst null.
	 */
	private static function einladung( $quelle ) {
		$u = isset( $quelle['u'] ) ? (int) $quelle['u'] : 0;
		$k = isset( $quelle['k'] ) ? preg_replace( '/[^A-Za-z0-9]/', '', (string) wp_unslash( $quelle['k'] ) ) : '';
		if ( ! $u || ! $k || ! class_exists( 'HKL_Einladungen' ) || ! HKL_Einladungen::token_ok( $u, $k ) ) {
			return null;
		}
		$user = get_userdata( $u );
		return $user ? array( 'user' => $user, 'u' => $u, 'k' => $k ) : null;
	}

	/** Adresse des Anmeldebogens für einen persönlichen Link. */
	public static function einladung_url( $user_id, $token ) {
		$id = (int) get_option( self::OPT_SEITE );
		if ( ! $id || 'publish' !== get_post_status( $id ) ) {
			return '';
		}
		return add_query_arg( array( 'u' => (int) $user_id, 'k' => $token ), get_permalink( $id ) );
	}

	/** Adresse des Statuten-PDFs (Einstellung unter Benutzer › Beitrittslink), leer = kein Statuten-Häkchen. */
	public static function statuten_url() {
		$u = (string) get_option( self::OPT_STAT, '' );
		return wp_http_validate_url( $u ) ? $u : '';
	}

	public static function verstecken( $pages ) {
		if ( is_admin() || ! is_array( $pages ) ) {
			return $pages;
		}
		return array_values(
			array_filter(
				$pages,
				function ( $p ) {
					return ! get_post_meta( $p->ID, HKL_Beitritt::META_VERST, true );
				}
			)
		);
	}

	public static function noindex( $robots ) {
		if ( is_singular( 'page' ) && get_post_meta( get_queried_object_id(), self::META_VERST, true ) ) {
			$robots['noindex']  = true;
			$robots['nofollow'] = true;
		}
		return $robots;
	}

	/** Hash der aktuellen Fassung; jede Fassung wird archiviert, damit belegbar bleibt, was akzeptiert wurde. */
	/** Bedingungen formatieren: erste Zeile = Titel, Zeilen ohne «-» = Zwischentitel, «- …» = Aufzählung. */
	public static function text_html( $text ) {
		$html  = '';
		$liste = false;
		$erste = true;
		foreach ( preg_split( '/\r?\n/', $text ) as $z ) {
			$z = trim( $z );
			if ( '' === $z ) {
				continue;
			}
			if ( preg_match( '/^[-•]\s*(.+)$/u', $z, $m ) ) {
				$html .= ( $liste ? '' : '<ul>' ) . '<li>' . esc_html( $m[1] ) . '</li>';
				$liste = true;
				continue;
			}
			if ( $liste ) {
				$html .= '</ul>';
				$liste = false;
			}
			$html .= $erste ? '<h4 class="titel">' . esc_html( $z ) . '</h4>' : ( mb_strlen( $z ) <= 40 ? '<h5>' . esc_html( $z ) . '</h5>' : '<p>' . esc_html( $z ) . '</p>' );
			$erste = false;
		}
		return $html . ( $liste ? '</ul>' : '' );
	}

	private static function text_version() {
		$text   = (string) get_option( self::OPT_TEXT );
		$hash   = substr( md5( $text ), 0, 10 );
		$archiv = (array) get_option( self::OPT_ARCHIV, array() );
		if ( ! isset( $archiv[ $hash ] ) ) {
			$archiv[ $hash ] = array( 'datum' => current_time( 'mysql' ), 'text' => $text );
			update_option( self::OPT_ARCHIV, $archiv, false );
		}
		return $hash;
	}

	/* ------------------------------------------------------------------ *
	 * Formular
	 * ------------------------------------------------------------------ */

	private static function css() {
		return '<style>
.hkl-beitritt{max-width:640px;background:#fff;color:#1f1f1f!important;border:1px solid #ddd;border-radius:10px;padding:22px 24px}
.hkl-beitritt *{position:static!important;float:none!important;color:inherit}
.hkl-beitritt h3{margin:1.4em 0 .6em;font-size:1.15em}
.hkl-beitritt h3:first-child{margin-top:0}
.hkl-beitritt .reihe{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:0 14px}
.hkl-beitritt label{display:block;font-size:.9em;font-weight:600;margin:0 0 4px}
.hkl-beitritt input[type=text],.hkl-beitritt input[type=email],.hkl-beitritt input[type=tel],.hkl-beitritt input[type=date],.hkl-beitritt input[type=password],.hkl-beitritt textarea{width:100%;box-sizing:border-box;padding:9px;font-size:1em;border:1px solid #bbb;border-radius:6px;background:#fff;margin:0 0 12px}
.hkl-beitritt .text h4,.hkl-beitritt .text h5{font-family:inherit!important;color:inherit;letter-spacing:0;text-transform:none}.hkl-beitritt .text h4{margin:0 0 8px;font-size:1.15em}.hkl-beitritt .text h5{margin:16px 0 4px;font-size:1.05em;font-weight:700}.hkl-beitritt .text ul{margin:0 0 0 1.2em;padding:0}.hkl-beitritt .text li{margin:3px 0}.hkl-beitritt .text p{margin:6px 0}
.hkl-beitritt .text{max-height:300px;overflow:auto;border:1px solid #ccc;border-radius:6px;padding:12px;font-size:.88em;background:#fafafa;margin-bottom:12px}
.hkl-beitritt .check{display:flex;gap:10px;align-items:flex-start;font-weight:400;margin:10px 0}
.hkl-beitritt .check input{margin-top:4px}
.hkl-beitritt .radio label{display:flex;gap:8px;align-items:center;font-weight:400}
.hkl-beitritt button{width:100%;padding:12px;font-size:1.05em;font-weight:700;border:0;border-radius:6px;background:#1565c0;color:#fff!important;cursor:pointer;margin-top:10px}
.hkl-beitritt .fehler{background:#fdecea;border:1px solid #f5c2bd;border-radius:6px;padding:10px 12px;margin-bottom:14px}
.hkl-beitritt .klein{font-size:.85em;color:#555!important}
.hkl-beitritt .hp{display:none!important}
.hkl-beitritt .hinweis{background:#e8f1fb;border:1px solid #b9d3f0;border-radius:6px;padding:10px 12px;margin:0 0 14px}
.hkl-beitritt #hkl-jugend{border-left:4px solid #d98200;padding-left:12px;margin:6px 0 10px}
</style>';
	}

	public static function shortcode() {
		$code = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$html = self::css() . '<div class="hkl-beitritt">';
		$einl = isset( $_GET['u'] ) ? self::einladung( $_GET ) : null; // phpcs:ignore WordPress.Security.NonceVerification
		if ( isset( $_GET['u'] ) && ! defined( 'DONOTCACHEPAGE' ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			define( 'DONOTCACHEPAGE', true ); // Persönliche, vorausgefüllte Angaben nie im Seiten-Cache ablegen.
		}
		if ( isset( $_GET['u'] ) && ! $einl ) { // phpcs:ignore WordPress.Security.NonceVerification
			$u = get_userdata( (int) $_GET['u'] ); // phpcs:ignore WordPress.Security.NonceVerification
			if ( $u && get_user_meta( $u->ID, HKL_Einladungen::META_AKT, true ) ) {
				return $html . '<p>Deine Anmeldung ist bereits abgeschlossen. <a href="' . esc_url( HKL_Konto::login_url() ) . '">Zum Login</a></p></div>';
			}
			return $html . '<p>Dieser persönliche Link ist ungültig oder abgelaufen. Bitte melde dich beim Vorstand, dann erhältst du einen neuen.</p></div>';
		}
		if ( ! $einl && ! self::code_ok( $code ) ) {
			return $html . '<p>Dieser Beitrittslink ist ungültig oder nicht mehr aktiv. Bitte melde dich beim Vorstand.</p></div>';
		}
		if ( ! $einl && is_user_logged_in() && ! current_user_can( 'edit_users' ) ) {
			return $html . '<p>Du bist bereits eingeloggt und damit schon Mitglied. <a href="' . esc_url( HKL_Konto::login_url() ) . '">Zu deinem Konto</a></p></div>';
		}

		$alt    = get_transient( 'hkl_beitritt_' . md5( isset( $_GET['f'] ) ? sanitize_key( $_GET['f'] ) : '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$alt    = is_array( $alt ) ? $alt : array( 'fehler' => array(), 'werte' => array() );
		$w      = $alt['werte'];
		if ( $einl && ! $w ) {
			$w = self::vorausfuellen( $einl['user'] );
		}
		$v      = function ( $k ) use ( $w ) {
			return isset( $w[ $k ] ) ? esc_attr( $w[ $k ] ) : '';
		};

		if ( $alt['fehler'] ) {
			$html .= '<div class="fehler"><strong>Bitte prüfe deine Angaben:</strong><br>' . implode( '<br>', array_map( 'esc_html', $alt['fehler'] ) ) . '</div>';
		}
		$html .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		$html .= '<input type="hidden" name="action" value="hkl_beitritt">';
		if ( $einl ) {
			$html .= '<input type="hidden" name="u" value="' . (int) $einl['u'] . '"><input type="hidden" name="k" value="' . esc_attr( $einl['k'] ) . '">';
			$vn    = $einl['user']->first_name ? $einl['user']->first_name : $einl['user']->display_name;
			$html .= '<p class="hinweis">Hallo ' . esc_html( $vn ) . '! Bitte prüfe und ergänze deine Angaben, wähle ein Passwort und bestätige die Teilnahmebedingungen. Was wir schon von dir wissen, ist bereits eingetragen.</p>';
		} else {
			$html .= '<input type="hidden" name="code" value="' . esc_attr( $code ) . '">';
		}
		$html .= '<div class="hp" aria-hidden="true"><label>Firma<input type="text" name="firma" tabindex="-1" autocomplete="off"></label></div>';

		$html .= '<h3>1. Persönliche Angaben</h3><div class="reihe">';
		$html .= '<div><label for="b-vorname">Vorname</label><input type="text" id="b-vorname" name="vorname" value="' . $v( 'vorname' ) . '" required autocomplete="given-name"></div>';
		$html .= '<div><label for="b-name">Name</label><input type="text" id="b-name" name="nachname" value="' . $v( 'nachname' ) . '" required autocomplete="family-name"></div></div>';
		$auto  = array( 'hkl_strasse' => 'street-address', 'hkl_plz' => 'postal-code', 'hkl_ort' => 'address-level2', 'hkl_geburtsdatum' => 'bday', 'hkl_telefon' => 'tel' );
		$reihe = false;
		foreach ( self::felder() as $k => $f ) {
			if ( 'hkl_notfall_name' === $k ) {
				$html .= '<h3>2. Notfallkontakt</h3>';
			}
			if ( in_array( $k, array( 'hkl_plz', 'hkl_notfall_name' ), true ) ) {
				$html .= '<div class="reihe">';
				$reihe = true;
			}
			$req   = $f[1] ? ' required' : '';
			$ac    = isset( $auto[ $k ] ) ? ' autocomplete="' . $auto[ $k ] . '"' : '';
			$label = $f[0] . ( $f[1] ? '' : ' <span class="klein">(freiwillig)</span>' );
			$html .= '<div><label for="b-' . esc_attr( $k ) . '">' . wp_kses( $label, array( 'span' => array( 'class' => true ) ) ) . '</label>';
			if ( 'textarea' === $f[2] ) {
				$html .= '<textarea id="b-' . esc_attr( $k ) . '" name="' . esc_attr( $k ) . '" rows="2">' . esc_textarea( isset( $w[ $k ] ) ? $w[ $k ] : '' ) . '</textarea>';
			} else {
				$html .= '<input type="' . esc_attr( $f[2] ) . '" id="b-' . esc_attr( $k ) . '" name="' . esc_attr( $k ) . '" value="' . $v( $k ) . '"' . $req . $ac . '>';
			}
			$html .= '</div>';
			if ( $reihe && in_array( $k, array( 'hkl_ort', 'hkl_notfall_tel' ), true ) ) {
				$html .= '</div>';
				$reihe = false;
			}
		}

		$html .= '<h3>3. Dein Konto</h3>';
		$html .= '<label for="b-mail">E-Mail (gleichzeitig dein Login)</label><input type="email" id="b-mail" name="email" value="' . $v( 'email' ) . '" required autocomplete="email">';
		$html .= '<div class="reihe"><div><label for="b-pw1">Passwort (mind. 8 Zeichen)</label><input type="password" id="b-pw1" name="pw1" minlength="8" required autocomplete="new-password"></div>';
		$html .= '<div><label for="b-pw2">Passwort wiederholen</label><input type="password" id="b-pw2" name="pw2" minlength="8" required autocomplete="new-password"></div></div>';
		$html .= '<label>Meine Fechtausrüstung</label><div class="radio">';
		foreach ( HKL_Trainings::stati() as $k => $s ) {
			$html .= '<label><input type="radio" name="ausruestung" value="' . esc_attr( $k ) . '"' . checked( isset( $w['ausruestung'] ) ? $w['ausruestung'] : '', $k, false ) . ' required> ' . HKL_Trainings::icon_svg( $k ) . ' ' . esc_html( $s['label'] ) . '</label>';
		}
		$html .= '</div>';

		$html .= '<h3>4. Teilnahmebedingungen</h3>';
		$html .= '<div class="text" tabindex="0">' . self::text_html( (string) get_option( self::OPT_TEXT ) ) . '</div>';
		$html .= '<div id="hkl-jugend" style="display:none"><p class="klein">Du bist unter 18. Eine erziehungsberechtigte Person muss die Teilnahmebedingungen mit dir besprechen und zustimmen.</p>';
		$html .= '<label for="b-erz">Name der erziehungsberechtigten Person</label><input type="text" id="b-erz" name="erziehungsberechtigt" value="' . $v( 'erziehungsberechtigt' ) . '">';
		$html .= '<label class="check"><input type="checkbox" name="erz_ok" value="1"> Die erziehungsberechtigte Person hat die Teilnahmebedingungen mit mir besprochen und ist einverstanden.</label>';
		if ( class_exists( 'HKL_Einwilligung' ) ) {
			$html .= '<p class="klein">Laut Statuten braucht es zusätzlich die <strong>schriftliche Einwilligung</strong>: <a href="' . esc_url( HKL_Einwilligung::formular_url() ) . '" target="_blank" rel="noopener">📄 Formular zum Ausdrucken</a>. Unterschrieben kannst du es nach der Anmeldung unter «Mein Konto» hochladen oder im Training dem Vorstand abgeben.</p>';
		}
		$html .= '</div>';
		$html .= '<label class="check"><input type="checkbox" name="akzeptiert" value="1" required> Ich habe die Teilnahmebedingungen gelesen und akzeptiere sie. Die Teilnahme erfolgt auf eigene Gefahr.</label>';
		$stat  = self::statuten_url();
		if ( $stat ) {
			$html .= '<h3>5. Vereinsstatuten</h3>';
			$html .= '<p class="klein">Mit dem Beitritt wirst du Mitglied des Vereins Historische Kampfkunst Luzern. Bitte lies die <a href="' . esc_url( $stat ) . '" target="_blank" rel="noopener">📄 Vereinsstatuten (PDF)</a>.</p>';
			$html .= '<label class="check"><input type="checkbox" name="statuten" value="1" required> Ich habe die Vereinsstatuten gelesen und akzeptiere sie.</label>';
		}
		$html .= '<p class="klein">Deine Angaben sind nur für den Vorstand sichtbar und werden für die Vereinsverwaltung und im Notfall verwendet.</p>';
		$html .= '<button type="submit">' . ( $einl ? 'Anmeldung abschliessen' : 'Mitglied werden' ) . '</button></form>';
		$html .= '<script>(function(){var g=document.getElementById("b-hkl_geburtsdatum"),j=document.getElementById("hkl-jugend");function u(){if(!g.value){j.style.display="none";return;}var d=new Date(g.value),h=new Date(),a=h.getFullYear()-d.getFullYear();if(h<new Date(h.getFullYear(),d.getMonth(),d.getDate()))a--;j.style.display=(a<18)?"":"none";}g.addEventListener("change",u);u();})();</script>';
		return $html . '</div>';
	}

	/** Bekannte Angaben eines vorbereiteten Kontos für den Anmeldebogen. */
	private static function vorausfuellen( $user ) {
		$w = array(
			'vorname'     => $user->first_name,
			'nachname'    => $user->last_name,
			'email'       => $user->user_email,
			'ausruestung' => HKL_Trainings::user_status( $user->ID ),
		);
		foreach ( array_keys( self::felder() ) as $k ) {
			$w[ $k ] = (string) get_user_meta( $user->ID, $k, true );
		}
		return $w;
	}

	private static function alter( $geb ) {
		$d = DateTimeImmutable::createFromFormat( '!Y-m-d', (string) $geb, wp_timezone() );
		return $d ? (int) $d->diff( new DateTimeImmutable( 'today', wp_timezone() ) )->y : -1;
	}

	public static function handle() {
		$code    = isset( $_POST['code'] ) ? sanitize_text_field( wp_unslash( $_POST['code'] ) ) : '';
		$zurueck = wp_get_referer() ? remove_query_arg( 'f', wp_get_referer() ) : home_url( '/' );
		$einl    = isset( $_POST['u'] ) ? self::einladung( $_POST ) : null; // phpcs:ignore WordPress.Security.NonceVerification
		if ( isset( $_POST['u'] ) && ! $einl ) { // phpcs:ignore WordPress.Security.NonceVerification
			wp_safe_redirect( $zurueck );
			exit;
		}
		if ( ! $einl && ! self::code_ok( $code ) ) {
			wp_safe_redirect( $zurueck );
			exit;
		}
		// Kein WordPress-Nonce: Die Seite kann von einem Cache ausgeliefert werden, ein Nonce liefe dann ab
		// («Der Link, dem du gefolgt bist, ist abgelaufen»). Schutz: geheimer Code, Honeypot, Mengenbegrenzung.
		$ip_key = 'hkl_beitritt_ip_' . md5( isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '' );
		if ( (int) get_transient( $ip_key ) >= 20 ) {
			wp_die( 'Zu viele Versuche. Bitte später nochmals probieren.' );
		}
		set_transient( $ip_key, (int) get_transient( $ip_key ) + 1, HOUR_IN_SECONDS );
		if ( ! empty( $_POST['firma'] ) ) { // Honeypot: Bots füllen das versteckte Feld aus.
			wp_safe_redirect( home_url( '/' ) );
			exit;
		}
		$p = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$w = array(
			'vorname'              => sanitize_text_field( isset( $p['vorname'] ) ? $p['vorname'] : '' ),
			'nachname'             => sanitize_text_field( isset( $p['nachname'] ) ? $p['nachname'] : '' ),
			'email'                => strtolower( sanitize_email( isset( $p['email'] ) ? $p['email'] : '' ) ),
			'ausruestung'          => sanitize_key( isset( $p['ausruestung'] ) ? $p['ausruestung'] : '' ),
			'erziehungsberechtigt' => sanitize_text_field( isset( $p['erziehungsberechtigt'] ) ? $p['erziehungsberechtigt'] : '' ),
		);
		foreach ( self::felder() as $k => $f ) {
			$w[ $k ] = 'textarea' === $f[2] ? sanitize_textarea_field( isset( $p[ $k ] ) ? $p[ $k ] : '' ) : sanitize_text_field( isset( $p[ $k ] ) ? $p[ $k ] : '' );
		}

		$fehler = array();
		if ( '' === $w['vorname'] || '' === $w['nachname'] ) {
			$fehler[] = 'Vorname und Name angeben.';
		}
		foreach ( self::felder() as $k => $f ) {
			if ( $f[1] && '' === $w[ $k ] ) {
				$fehler[] = $f[0] . ' fehlt.';
			}
		}
		$alter = self::alter( $w['hkl_geburtsdatum'] );
		if ( $w['hkl_geburtsdatum'] && ( $alter < 0 || $alter > 110 ) ) {
			$fehler[] = 'Geburtsdatum prüfen.';
		} elseif ( $alter >= 0 && $alter < 14 ) {
			$fehler[] = 'Die Teilnahme ist ab 14 Jahren möglich. Bitte melde dich beim Vorstand.';
		} elseif ( $alter >= 14 && $alter < 18 && ( '' === $w['erziehungsberechtigt'] || empty( $p['erz_ok'] ) ) ) {
			$fehler[] = 'Unter 18: Name der erziehungsberechtigten Person angeben und deren Einverständnis bestätigen.';
		}
		if ( ! is_email( $w['email'] ) ) {
			$fehler[] = 'Gültige E-Mail-Adresse angeben.';
		} elseif ( $einl ) {
			$frei = email_exists( $w['email'] );
			if ( $frei && (int) $frei !== (int) $einl['u'] ) {
				$fehler[] = 'Diese E-Mail-Adresse gehört schon zu einem anderen Konto. Bitte gib deine eigene Adresse an oder melde dich beim Vorstand.';
			}
		} elseif ( email_exists( $w['email'] ) || username_exists( $w['email'] ) ) {
			$fehler[] = 'Für diese E-Mail-Adresse gibt es schon ein Konto. Bitte logge dich ein oder nutze «Passwort vergessen».';
		}
		$pw1 = isset( $p['pw1'] ) ? (string) $p['pw1'] : '';
		if ( strlen( $pw1 ) < 8 ) {
			$fehler[] = 'Das Passwort muss mindestens 8 Zeichen lang sein.';
		} elseif ( ! isset( $p['pw2'] ) || $pw1 !== (string) $p['pw2'] ) {
			$fehler[] = 'Die beiden Passwörter stimmen nicht überein.';
		}
		if ( ! isset( HKL_Trainings::stati()[ $w['ausruestung'] ] ) ) {
			$fehler[] = 'Bitte deine Ausrüstung wählen.';
		}
		if ( empty( $p['akzeptiert'] ) ) {
			$fehler[] = 'Bitte die Teilnahmebedingungen akzeptieren.';
		}
		if ( self::statuten_url() && empty( $p['statuten'] ) ) {
			$fehler[] = 'Bitte die Vereinsstatuten lesen und akzeptieren.';
		}

		if ( $fehler ) {
			$f = wp_generate_password( 12, false, false );
			set_transient( 'hkl_beitritt_' . md5( strtolower( $f ) ), array( 'fehler' => $fehler, 'werte' => $w ), 30 * MINUTE_IN_SECONDS );
			wp_safe_redirect( add_query_arg( 'f', strtolower( $f ), $zurueck ) );
			exit;
		}

		if ( $einl ) {
			$user_id = self::einladung_abschliessen( $einl['u'], $w, $pw1 );
		} else {
			$user_id = wp_insert_user(
				array(
					'user_login'           => $w['email'],
					'user_email'           => $w['email'],
					'user_pass'            => $pw1,
					'first_name'           => $w['vorname'],
					'last_name'            => $w['nachname'],
					'display_name'         => trim( $w['vorname'] . ' ' . $w['nachname'] ),
					'role'                 => HKL_Trainings::ROLE,
					'show_admin_bar_front' => 'false',
				)
			);
		}
		if ( is_wp_error( $user_id ) ) {
			wp_die( esc_html( 'Das Konto konnte nicht angelegt werden: ' . $user_id->get_error_message() ) );
		}
		foreach ( array_keys( self::felder() ) as $k ) {
			update_user_meta( $user_id, $k, $w[ $k ] );
		}
		update_user_meta( $user_id, HKL_Trainings::USER_META, $w['ausruestung'] );
		update_user_meta( $user_id, 'hkl_beitritt', current_time( 'mysql' ) );
		update_user_meta( $user_id, HKL_Einladungen::META_AKT, time() );
		update_user_meta(
			$user_id,
			'hkl_haftung',
			array(
				'akzeptiert_am'        => current_time( 'mysql' ),
				'version'              => self::text_version(),
				'erziehungsberechtigt' => $alter < 18 ? $w['erziehungsberechtigt'] : '',
			)
		);
		if ( self::statuten_url() ) {
			update_user_meta( $user_id, 'hkl_statuten', array( 'akzeptiert_am' => current_time( 'mysql' ), 'datei' => self::statuten_url() ) );
		}

		self::mail_vorstand( $user_id, $w, (bool) $einl );
		do_action( 'hkl_neues_mitglied', $user_id );

		wp_set_current_user( $user_id );
		wp_set_auth_cookie( $user_id, true );
		$ziel = HKL_Bereich::seite_url( 'kalender' );
		$ziel = $ziel ? $ziel : (string) get_option( HKL_Einladungen::OPT_ZIEL, '' );
		wp_safe_redirect( add_query_arg( 'hkl_msg', 'willkommen', $ziel ? $ziel : HKL_Konto::login_url() ) );
		exit;
	}

	/* ------------------------------------------------------------------ *
	 * Mail an den Vorstand mit vCard
	 * ------------------------------------------------------------------ */

	/** Vorbereitetes Konto mit den Angaben aus dem Bogen ergänzen und den persönlichen Link verbrauchen. */
	private static function einladung_abschliessen( $user_id, $w, $pw ) {
		$r = wp_update_user(
			array(
				'ID'           => (int) $user_id,
				'user_email'   => $w['email'],
				'first_name'   => $w['vorname'],
				'last_name'    => $w['nachname'],
				'display_name' => trim( $w['vorname'] . ' ' . $w['nachname'] ),
			)
		);
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		wp_set_password( $pw, $user_id );
		delete_user_meta( $user_id, HKL_Einladungen::META_HASH );
		delete_user_meta( $user_id, HKL_Einladungen::META_BIS );
		return (int) $user_id;
	}

	private static function vcard( $w ) {
		$e = function ( $s ) {
			return str_replace( array( '\\', ',', ';', "\n" ), array( '\\\\', '\,', '\;', '\n' ), (string) $s );
		};
		$z   = array();
		$z[] = 'BEGIN:VCARD';
		$z[] = 'VERSION:3.0';
		$z[] = 'N:' . $e( $w['nachname'] ) . ';' . $e( $w['vorname'] ) . ';;;';
		$z[] = 'FN:' . $e( $w['vorname'] . ' ' . $w['nachname'] );
		$z[] = 'ORG:Historische Kampfkunst Luzern';
		// Schweizer Nummern international schreiben (079 … → +41 79 …), damit WhatsApp sie erkennt.
		$tel = preg_replace( '/[^\d+]/', '', (string) $w['hkl_telefon'] );
		if ( 0 === strpos( $tel, '00' ) ) {
			$tel = '+' . substr( $tel, 2 );
		} elseif ( preg_match( '/^0\d{9}$/', $tel ) ) {
			$tel = '+41' . substr( $tel, 1 );
		}
		$z[] = 'TEL;TYPE=CELL:' . $e( $tel );
		$z[] = 'EMAIL:' . $e( $w['email'] );
		$z[] = 'ADR;TYPE=HOME:;;' . $e( $w['hkl_strasse'] ) . ';' . $e( $w['hkl_ort'] ) . ';;' . $e( $w['hkl_plz'] ) . ';Schweiz';
		$z[] = 'END:VCARD';
		return implode( "\r\n", $z ) . "\r\n";
	}

	private static function mail_vorstand( $user_id, $w, $einladung = false ) {
		$an = (string) get_option( self::OPT_MAIL, get_option( 'admin_email' ) );
		if ( ! is_email( $an ) ) {
			return;
		}
		$name  = trim( $w['vorname'] . ' ' . $w['nachname'] );
		$text  = $einladung ? "Anmeldung über den persönlichen Link (Jahresrechnung) abgeschlossen:\n\n" : "Neues Mitglied über den Beitrittslink:\n\n";
		$text .= "Name: {$name}\nTelefon: {$w['hkl_telefon']}\nE-Mail: {$w['email']}\nAdresse: {$w['hkl_strasse']}, {$w['hkl_plz']} {$w['hkl_ort']}\n";
		$text .= 'Geburtsdatum: ' . ( $w['hkl_geburtsdatum'] ? wp_date( 'd.m.Y', strtotime( $w['hkl_geburtsdatum'] . ' 12:00' ) ) : '' ) . "\n";
		$text .= 'Ausrüstung: ' . HKL_Trainings::stati()[ $w['ausruestung'] ]['label'] . "\n\n";
		$text .= "Der Kontakt hängt als vCard an: öffnen bzw. auf dem Handy speichern, dann kannst du die Person in die WhatsApp-Gruppe aufnehmen.\n";
		if ( ! $einladung ) {
			$text .= "Nicht vergessen: in der Tabelle «Finanzen» eintragen und Jahresbeitrag in Rechnung stellen.\n";
		}
		$text .= "\n";
		$text .= 'Notfallkontakt und medizinische Angaben stehen im Benutzerprofil: ' . admin_url( 'user-edit.php?user_id=' . (int) $user_id ) . "\n";

		$vcf   = self::vcard( $w );
		$datei = sanitize_file_name( $name ) . '.vcf';
		$hook  = function ( $phpmailer ) use ( $vcf, $datei ) {
			$phpmailer->addStringAttachment( $vcf, $datei, 'base64', 'text/vcard' );
		};
		add_action( 'phpmailer_init', $hook );
		wp_mail( $an, ( $einladung ? 'Anmeldung abgeschlossen: ' : 'Neues Mitglied: ' ) . $name, $text );
		remove_action( 'phpmailer_init', $hook );
	}

	/* ------------------------------------------------------------------ *
	 * Admin: Link, Einstellungen, Teilnahmebedingungen
	 * ------------------------------------------------------------------ */

	public static function admin_menu() {
		add_users_page( 'Beitrittslink', 'Beitrittslink', 'create_users', 'hkl-beitritt', array( __CLASS__, 'page' ) );
	}

	public static function page() {
		$aktiv = '1' === (string) get_option( self::OPT_AKTIV );
		?>
		<div class="wrap">
			<h1>Beitrittslink</h1>
			<?php if ( isset( $_GET['ok'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
				<div class="notice notice-success"><p>Gespeichert.</p></div>
			<?php endif; ?>
			<p>Wer diesen Link hat, kann sich selbst als Mitglied anmelden: Personalien, Notfallkontakt, Konto und Zustimmung zu den Teilnahmebedingungen. Danach erhältst du eine E-Mail mit dem Kontakt (vCard) für WhatsApp. Die Seite ist nirgends verlinkt und für Suchmaschinen gesperrt.</p>
			<p><input type="text" id="hkl-beitrittslink" class="large-text code" readonly value="<?php echo esc_attr( self::link() ); ?>" onclick="this.select()"></p>
			<p><button type="button" class="button button-primary" onclick="var f=document.getElementById('hkl-beitrittslink');f.select();(navigator.clipboard?navigator.clipboard.writeText(f.value):Promise.reject()).then(function(){},function(){document.execCommand('copy');});this.textContent='✓ Kopiert';">Link kopieren</button>
				<a class="button" href="<?php echo esc_url( self::link() ); ?>" target="_blank" rel="noopener">Beitrittsseite öffnen ↗</a>
				<span class="description">Zum Testen am besten in einem privaten Fenster öffnen, sonst siehst du die Seite als Admin.</span></p>
			<p>Status: <?php echo $aktiv ? '<strong style="color:#2e7d32">aktiv</strong>' : '<strong style="color:#c62828">deaktiviert</strong>'; ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="hkl_beitritt_einstellungen">
				<?php wp_nonce_field( 'hkl_beitritt_einstellungen' ); ?>
				<table class="form-table">
					<tr><th>Link</th><td>
						<label><input type="checkbox" name="aktiv" value="1" <?php checked( $aktiv ); ?>> Beitritt über den Link erlauben</label><br>
						<label><input type="checkbox" name="neu" value="1"> Neuen Link erzeugen (der bisherige funktioniert dann nicht mehr)</label></td></tr>
					<tr><th><label for="mail">Benachrichtigung an</label></th>
						<td><input type="email" class="regular-text" id="mail" name="mail" value="<?php echo esc_attr( get_option( self::OPT_MAIL ) ); ?>"></td></tr>
					<tr><th><label for="statuten">Vereinsstatuten (PDF-Adresse)</label></th>
						<td><input type="url" class="large-text" id="statuten" name="statuten" value="<?php echo esc_attr( get_option( self::OPT_STAT, '' ) ); ?>" placeholder="<?php echo esc_attr( home_url( '/wp-content/uploads/…/HKL-Statuten-2020.pdf' ) ); ?>">
						<p class="description">PDF in der Mediathek hochladen und die Adresse hier einfügen. Dann verlinkt der Anmeldebogen die Statuten mit Pflicht-Häkchen «gelesen und akzeptiert». Leer lassen = kein Statuten-Häkchen.</p></td></tr>
					<tr><th><label for="text">Teilnahmebedingungen</label></th>
						<td><textarea id="text" name="text" rows="18" class="large-text"><?php echo esc_textarea( get_option( self::OPT_TEXT ) ); ?></textarea>
						<p class="description">Jede Fassung wird archiviert. Pro Mitglied wird gespeichert, wann es welche Fassung akzeptiert hat.</p></td></tr>
				</table>
				<?php submit_button( 'Speichern' ); ?>
			</form>
		</div>
		<?php
	}

	public static function handle_einstellungen() {
		if ( ! current_user_can( 'create_users' ) ) {
			wp_die( 'Keine Berechtigung.' );
		}
		check_admin_referer( 'hkl_beitritt_einstellungen' );
		$p = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		update_option( self::OPT_AKTIV, empty( $p['aktiv'] ) ? '0' : '1' );
		if ( ! empty( $p['neu'] ) ) {
			update_option( self::OPT_CODE, wp_generate_password( 20, false, false ) );
		}
		if ( isset( $p['mail'] ) && is_email( $p['mail'] ) ) {
			update_option( self::OPT_MAIL, sanitize_email( $p['mail'] ) );
		}
		if ( isset( $p['text'] ) && '' !== trim( $p['text'] ) ) {
			update_option( self::OPT_TEXT, sanitize_textarea_field( $p['text'] ) );
		}
		if ( isset( $p['statuten'] ) ) {
			update_option( self::OPT_STAT, esc_url_raw( trim( $p['statuten'] ) ) );
		}
		wp_safe_redirect( admin_url( 'users.php?page=hkl-beitritt&ok=1' ) );
		exit;
	}

	/** Angaben im Benutzerprofil (nur für Benutzerverwalter sichtbar, bzw. die eigenen). */
	public static function profil( $user ) {
		$h = get_user_meta( $user->ID, 'hkl_haftung', true );
		if ( ! get_user_meta( $user->ID, 'hkl_beitritt', true ) && ! $h ) {
			return;
		}
		echo '<h2>Mitgliedsangaben</h2><table class="form-table">';
		foreach ( self::felder() as $k => $f ) {
			$val = (string) get_user_meta( $user->ID, $k, true );
			if ( 'hkl_geburtsdatum' === $k && $val ) {
				$val = wp_date( 'd.m.Y', strtotime( $val . ' 12:00' ) );
			}
			echo '<tr><th>' . esc_html( $f[0] ) . '</th><td>' . nl2br( esc_html( $val ) ) . '</td></tr>';
		}
		if ( is_array( $h ) ) {
			echo '<tr><th>Teilnahmebedingungen</th><td>akzeptiert am ' . esc_html( wp_date( 'd.m.Y H:i', strtotime( get_gmt_from_date( $h['akzeptiert_am'] ) ) ) ) . ' (Fassung ' . esc_html( $h['version'] ) . ')' . ( ! empty( $h['erziehungsberechtigt'] ) ? '<br>Einverständnis erziehungsberechtigte Person: ' . esc_html( $h['erziehungsberechtigt'] ) : '' ) . '</td></tr>';
		}
		$st = get_user_meta( $user->ID, 'hkl_statuten', true );
		if ( is_array( $st ) && ! empty( $st['akzeptiert_am'] ) ) {
			echo '<tr><th>Vereinsstatuten</th><td>gelesen und akzeptiert am ' . esc_html( wp_date( 'd.m.Y H:i', strtotime( get_gmt_from_date( $st['akzeptiert_am'] ) ) ) ) . '</td></tr>';
		}
		echo '</table>';
	}
}
