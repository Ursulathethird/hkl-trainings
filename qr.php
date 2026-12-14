<?php
/**
 * Swiss QR-Rechnung pro Posten (Zahlteil mit QR-Code, wie auf einem Einzahlungsschein).
 * Der QR-Code wird im Browser gezeichnet (assets/qrcode.js, MIT), es werden keine Daten an Dritte gesendet.
 * Das Plugin löst keine Zahlungen aus: Mitglieder scannen den Code selbst in ihrer Banking-App.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class HKL_QR {

	const OPT = 'hkl_qr'; // array: iban, name, strasse, plz, ort

	public static function init() {
		add_action( 'admin_post_hkl_qr_einstellungen', array( __CLASS__, 'handle_einstellungen' ) );
	}

	public static function daten() {
		$d = get_option( self::OPT, array() );
		return wp_parse_args( is_array( $d ) ? $d : array(), array( 'iban' => '', 'name' => 'Historische Kampfkunst Luzern', 'strasse' => '', 'plz' => '', 'ort' => 'Luzern', 'twint' => '' ) );
	}

	/** TWINT-Zahlungslink oder ''. */
	public static function twint() {
		return (string) self::daten()['twint'];
	}

	/**
	 * Personalisierter TWINT-Zahlungslink pro Posten (gemäss TWINT «Paylink-Personalisierung»):
	 * …acq.<Code>.&trxInfo=<Zweck>&amount=<Betrag>. Der Zweck enthält keine Personendaten, nur die Posten-Nummer.
	 */
	public static function twint_link( $posten ) {
		$basis = rtrim( strtok( self::twint(), '&' ), '.' ) . '.';
		$zweck = 'HKL' . (int) $posten->id . ' ' . $posten->bezeichnung;
		return $basis . '&trxInfo=' . rawurlencode( mb_substr( $zweck, 0, 60 ) ) . '&amount=' . number_format( (float) $posten->betrag, 2, '.', '' );
	}

	public static function bereit() {
		$d = self::daten();
		return self::iban_ok( $d['iban'] ) && '' !== $d['name'] && '' !== $d['plz'] && '' !== $d['ort'];
	}

	/* ------------------------------ Prüfziffern ------------------------------ */

	private static function mod97( $s ) {
		$num = '';
		foreach ( str_split( strtoupper( $s ) ) as $c ) {
			$num .= ctype_alpha( $c ) ? (string) ( ord( $c ) - 55 ) : $c;
		}
		$rest = 0;
		foreach ( str_split( $num, 7 ) as $teil ) {
			$rest = (int) ( ( $rest . $teil ) % 97 );
		}
		return $rest;
	}

	public static function iban_ok( $iban ) {
		$iban = strtoupper( preg_replace( '/\s+/', '', (string) $iban ) );
		if ( ! preg_match( '/^(CH|LI)\d{2}[0-9A-Z]{17}$/', $iban ) ) {
			return false;
		}
		return 1 === self::mod97( substr( $iban, 4 ) . substr( $iban, 0, 4 ) );
	}

	/** QR-IBAN: Institut-Identifikation 30000–31999. */
	public static function ist_qr_iban( $iban ) {
		$iid = (int) substr( preg_replace( '/\s+/', '', (string) $iban ), 4, 5 );
		return $iid >= 30000 && $iid <= 31999;
	}

	/** QR-Referenz: 26 Ziffern + Prüfziffer Modulo 10 rekursiv. */
	public static function qrr( $nummer ) {
		$ref   = str_pad( preg_replace( '/\D/', '', (string) $nummer ), 26, '0', STR_PAD_LEFT );
		$tab   = array( 0, 9, 4, 6, 8, 2, 7, 1, 3, 5 );
		$carry = 0;
		foreach ( str_split( $ref ) as $z ) {
			$carry = $tab[ ( $carry + (int) $z ) % 10 ];
		}
		return $ref . ( ( 10 - $carry ) % 10 );
	}

	/** Creditor Reference nach ISO 11649 (RF…), funktioniert mit jeder normalen IBAN. */
	public static function scor( $basis ) {
		$basis = strtoupper( preg_replace( '/[^0-9A-Za-z]/', '', (string) $basis ) );
		$p     = 98 - self::mod97( $basis . 'RF00' );
		return 'RF' . str_pad( (string) $p, 2, '0', STR_PAD_LEFT ) . $basis;
	}

	public static function referenz( $posten_id ) {
		$d = self::daten();
		return self::ist_qr_iban( $d['iban'] ) ? array( 'QRR', self::qrr( $posten_id ) ) : array( 'SCOR', self::scor( 'HKL' . $posten_id ) );
	}

	private static function feld( $s, $max ) {
		$s = trim( preg_replace( '/[\r\n]+/', ' ', (string) $s ) );
		return mb_substr( $s, 0, $max );
	}

	/** Inhalt des Swiss QR Codes (Version 0200). */
	public static function payload( $posten, $user = null ) {
		$d    = self::daten();
		list( $typ, $ref ) = self::referenz( $posten->id );
		$z    = array( 'SPC', '0200', '1', strtoupper( preg_replace( '/\s+/', '', $d['iban'] ) ) );
		$z    = array_merge( $z, array( 'S', self::feld( $d['name'], 70 ), self::feld( $d['strasse'], 70 ), '', self::feld( $d['plz'], 16 ), self::feld( $d['ort'], 35 ), 'CH' ) );
		$z    = array_merge( $z, array( '', '', '', '', '', '', '' ) ); // endgültiger Zahlungsempfänger (leer)
		$z[]  = number_format( (float) $posten->betrag, 2, '.', '' );
		$z[]  = 'CHF';
		$plz  = $user ? (string) get_user_meta( $user->ID, 'hkl_plz', true ) : '';
		$ort  = $user ? (string) get_user_meta( $user->ID, 'hkl_ort', true ) : '';
		if ( $user && '' !== $plz && '' !== $ort ) {
			$name = trim( $user->first_name . ' ' . $user->last_name );
			$z    = array_merge( $z, array( 'S', self::feld( $name ? $name : $user->display_name, 70 ), self::feld( get_user_meta( $user->ID, 'hkl_strasse', true ), 70 ), '', self::feld( $plz, 16 ), self::feld( $ort, 35 ), 'CH' ) );
		} else {
			$z = array_merge( $z, array( '', '', '', '', '', '', '' ) );
		}
		$z[] = $typ;
		$z[] = $ref;
		$z[] = self::feld( $posten->bezeichnung, 140 );
		$z[] = 'EPD';
		return implode( "\n", $z );
	}

	private static function iban_format( $iban ) {
		return trim( chunk_split( strtoupper( preg_replace( '/\s+/', '', $iban ) ), 4, ' ' ) );
	}

	private static function ref_format( $typ, $ref ) {
		if ( 'QRR' === $typ ) {
			return substr( $ref, 0, 2 ) . ' ' . trim( chunk_split( substr( $ref, 2 ), 5, ' ' ) );
		}
		return trim( chunk_split( $ref, 4, ' ' ) );
	}

	/** Zahlteil als HTML; der Code wird per JavaScript in das SVG-Feld gezeichnet. */
	public static function zahlteil( $posten, $user ) {
		if ( ! self::bereit() || (float) $posten->betrag <= 0 ) {
			return '';
		}
		$d = self::daten();
		list( $typ, $ref ) = self::referenz( $posten->id );
		$payload = self::payload( $posten, $user );
		$plz     = (string) get_user_meta( $user->ID, 'hkl_plz', true );

		$html  = '<div class="hkl-qr-teil">';
		$html .= '<div class="hkl-qr-links"><div class="hkl-qr-titel">Zahlteil</div><div class="hkl-qr-code" data-qr="' . esc_attr( base64_encode( $payload ) ) . '" role="img" aria-label="Swiss QR Code"></div>';
		$html .= '<div class="hkl-qr-betrag"><div><b>Währung</b><br>CHF</div><div><b>Betrag</b><br>' . esc_html( number_format( (float) $posten->betrag, 2, '.', ' ' ) ) . '</div></div></div>';
		$html .= '<div class="hkl-qr-rechts">';
		$html .= '<b>Konto / Zahlbar an</b><br>' . esc_html( self::iban_format( $d['iban'] ) ) . '<br>' . esc_html( $d['name'] ) . ( $d['strasse'] ? '<br>' . esc_html( $d['strasse'] ) : '' ) . '<br>' . esc_html( $d['plz'] . ' ' . $d['ort'] );
		$html .= '<br><br><b>Referenz</b><br>' . esc_html( self::ref_format( $typ, $ref ) );
		$html .= '<br><br><b>Zusätzliche Informationen</b><br>' . esc_html( $posten->bezeichnung );
		if ( '' !== $plz ) {
			$html .= '<br><br><b>Zahlbar durch</b><br>' . esc_html( trim( $user->first_name . ' ' . $user->last_name ) ) . '<br>' . esc_html( (string) get_user_meta( $user->ID, 'hkl_strasse', true ) ) . '<br>' . esc_html( $plz . ' ' . get_user_meta( $user->ID, 'hkl_ort', true ) );
		}
		$html .= '</div></div>';
		return $html;
	}

	public static function assets() {
		static $done = false;
		if ( $done ) {
			return '';
		}
		$done = true;
		$css  = '.hkl-qr-teil{display:flex;flex-wrap:wrap;gap:18px;border:1px dashed #999;border-radius:6px;padding:14px;background:#fff;color:#000!important;font-family:Arial,Helvetica,sans-serif;font-size:13px;line-height:1.35;margin:8px 0 4px;max-width:560px}'
			. '.hkl-qr-teil *{color:#000!important}.hkl-qr-titel{font-weight:700;font-size:15px;margin-bottom:8px}.hkl-qr-code{width:184px;height:184px}.hkl-qr-code svg{width:100%;height:100%;display:block}'
			. '.hkl-qr-betrag{display:flex;gap:24px;margin-top:10px}.hkl-qr-rechts{flex:1;min-width:200px}.hkl-qr-rechts b,.hkl-qr-betrag b{font-size:11px}'
			. '@media print{body *{visibility:hidden}.hkl-qr-druck,.hkl-qr-druck *{visibility:visible}.hkl-qr-druck{position:absolute!important;left:0;top:0}}';
		$js   = 'function hklQr(){if(typeof qrcode!=="function")return;document.querySelectorAll(".hkl-qr-code[data-qr]:not([data-ok])").forEach(function(el){var t=decodeURIComponent(escape(atob(el.getAttribute("data-qr"))));qrcode.stringToBytes=qrcode.stringToBytesFuncs["UTF-8"];var q=qrcode(0,"M");q.addData(t,"Byte");q.make();var n=q.getModuleCount(),r=[];for(var y=0;y<n;y++)for(var x=0;x<n;x++)if(q.isDark(y,x))r.push("M"+x+" "+y+"h1v1h-1z");var c=n*7/46,o=(n-c)/2,b=c*0.06,k=c-2*b,a=k*0.6,w=k*0.18,ox=o+b+(k-a)/2,oy=o+b+(k-w)/2,ow=o+b+(k-w)/2,oa=o+b+(k-a)/2;'
			. 'el.innerHTML="<svg xmlns=\'http://www.w3.org/2000/svg\' viewBox=\'-2 -2 "+(n+4)+" "+(n+4)+"\' shape-rendering=\'crispEdges\'><rect x=\'-2\' y=\'-2\' width=\'"+(n+4)+"\' height=\'"+(n+4)+"\' fill=\'#fff\'/><path d=\'"+r.join("")+"\' fill=\'#000\'/><g shape-rendering=\'geometricPrecision\'><rect x=\'"+o+"\' y=\'"+o+"\' width=\'"+c+"\' height=\'"+c+"\' fill=\'#fff\'/><rect x=\'"+(o+b)+"\' y=\'"+(o+b)+"\' width=\'"+k+"\' height=\'"+k+"\' fill=\'#000\'/><rect x=\'"+ox+"\' y=\'"+oy+"\' width=\'"+a+"\' height=\'"+w+"\' fill=\'#fff\'/><rect x=\'"+ow+"\' y=\'"+oa+"\' width=\'"+w+"\' height=\'"+a+"\' fill=\'#fff\'/></g></svg>";el.setAttribute("data-ok","1");});}'
			. 'document.addEventListener("toggle",function(){hklQr();},true);document.addEventListener("DOMContentLoaded",hklQr);'
			. 'document.addEventListener("click",function(e){var b=e.target.closest(".hkl-qr-print");if(!b)return;var t=b.closest("details").querySelector(".hkl-qr-teil");document.querySelectorAll(".hkl-qr-druck").forEach(function(x){x.classList.remove("hkl-qr-druck");});t.classList.add("hkl-qr-druck");hklQr();window.print();});';
		return '<style>' . $css . '</style><script src="' . esc_url( plugins_url( 'assets/qrcode.js', __FILE__ ) ) . '?v=' . HKL_Trainings::VERSION . '"></script><script>' . $js . '</script>';
	}

	/* ------------------------------ Einstellungen ------------------------------ */

	public static function einstellungen_html() {
		$d = self::daten();
		ob_start();
		?>
		<h2>QR-Rechnung</h2>
		<p>Mitglieder sehen bei jedem offenen Posten eine QR-Rechnung, die sie mit der Banking-App scannen. Ausgelöst wird die Zahlung nur vom Mitglied selbst.
			<?php echo self::bereit() ? '<strong style="color:#2e7d32">✓ aktiv</strong>' : '<strong style="color:#c62828">noch nicht aktiv: IBAN und Adresse fehlen</strong>'; ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="hkl_qr_einstellungen"><?php wp_nonce_field( 'hkl_qr_einstellungen' ); ?>
			<table class="form-table">
				<tr><th><label for="qr_iban">IBAN oder QR-IBAN des Vereinskontos</label></th><td><input id="qr_iban" name="iban" class="regular-text code" value="<?php echo esc_attr( $d['iban'] ); ?>" placeholder="CH.. .... .... .... .... ."><p class="description">Normale IBAN: Referenz im Format RF… (z.B. RF18HKL42). QR-IBAN (Bank liefert sie): 27-stellige QR-Referenz. Beides ordnet die Zahlung dem Posten zu.</p></td></tr>
				<tr><th><label for="qr_name">Kontoinhaber</label></th><td><input id="qr_name" name="name" class="regular-text" value="<?php echo esc_attr( $d['name'] ); ?>"></td></tr>
				<tr><th><label for="qr_strasse">Strasse und Nr.</label></th><td><input id="qr_strasse" name="strasse" class="regular-text" value="<?php echo esc_attr( $d['strasse'] ); ?>"></td></tr>
				<tr><th><label for="qr_plz">PLZ / Ort</label></th><td><input id="qr_plz" name="plz" size="6" value="<?php echo esc_attr( $d['plz'] ); ?>"> <input name="ort" value="<?php echo esc_attr( $d['ort'] ); ?>"></td></tr>
				<tr><th><label for="qr_twint">TWINT-Zahlungslink (optional)</label></th><td><input id="qr_twint" name="twint" type="url" class="large-text code" value="<?php echo esc_attr( $d['twint'] ); ?>" placeholder="https://go.twint.ch/…"><p class="description">Wenn ausgefüllt, sehen Mitglieder bei jedem offenen Posten «Mit TWINT bezahlen». Sie geben Betrag und Mitteilung selbst ein; die Zahlung musst du danach von Hand als bezahlt markieren. Gebühr gemäss TWINT-Vertrag.</p></td></tr>
			</table>
			<?php submit_button( 'QR-Einstellungen speichern', 'secondary' ); ?>
		</form>
		<?php
		return ob_get_clean();
	}

	public static function handle_einstellungen() {
		if ( ! current_user_can( HKL_Zahlungen::CAP ) ) {
			wp_die( 'Keine Berechtigung.' );
		}
		check_admin_referer( 'hkl_qr_einstellungen' );
		$p    = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$iban = strtoupper( preg_replace( '/\s+/', '', sanitize_text_field( isset( $p['iban'] ) ? $p['iban'] : '' ) ) );
		$neu  = array(
			'iban'    => $iban,
			'name'    => sanitize_text_field( isset( $p['name'] ) ? $p['name'] : '' ),
			'strasse' => sanitize_text_field( isset( $p['strasse'] ) ? $p['strasse'] : '' ),
			'plz'     => sanitize_text_field( isset( $p['plz'] ) ? $p['plz'] : '' ),
			'ort'     => sanitize_text_field( isset( $p['ort'] ) ? $p['ort'] : '' ),
			'twint'   => isset( $p['twint'] ) && preg_match( '#^https://([a-z0-9-]+\.)*twint\.ch/#i', trim( $p['twint'] ) ) ? esc_url_raw( trim( $p['twint'] ) ) : '',
		);
		update_option( self::OPT, $neu );
		$ok = '' === $iban || self::iban_ok( $iban ) ? '1' : 'iban';
		wp_safe_redirect( admin_url( 'admin.php?page=hkl-zahlungen&qr=' . $ok . '#qr' ) );
		exit;
	}
}
