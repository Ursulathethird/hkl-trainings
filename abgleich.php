<?php
/**
 * Zahlungsabgleich: Zahlungseingänge (TWINT- und LUKB-Benachrichtigungen aus dem Vereins-Gmail,
 * camt.054/053-Dateien aus dem E-Banking) den offenen Rechnungen zuordnen.
 *
 * Es wird nie Geld bewegt. Das Plugin liest nur Eingänge und markiert Rechnungen als bezahlt.
 * Automatisch verbucht wird nur, wenn die Rechnungsnummer (HKL…, QR- oder RF-Referenz) und der Betrag
 * genau passen. Alles andere schlägt es dem Kassier vor.
 */
defined( 'ABSPATH' ) || exit;

class HKL_Abgleich {
	const OPT_TOKEN = 'hkl_abgleich_token';
	const OPT_SUCHE = 'hkl_abgleich_suche';
	const OPT_LETZT = 'hkl_abgleich_letzter';
	const SUCHE     = '(from:twint.ch OR from:twintpay.ch OR from:lukb.ch)';

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'hkl_eingaenge';
	}

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'rest' ) );
		foreach ( array( 'aktion', 'camt', 'token', 'suche' ) as $a ) {
			add_action( 'admin_post_hkl_ab_' . $a, array( __CLASS__, 'handle_' . $a ) );
		}
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$t = self::table();
		dbDelta(
			"CREATE TABLE {$t} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				quelle varchar(20) NOT NULL DEFAULT '',
				extern_id varchar(120) NOT NULL DEFAULT '',
				datum date NULL,
				betrag decimal(10,2) NOT NULL DEFAULT 0,
				name varchar(190) NOT NULL DEFAULT '',
				mitteilung varchar(255) NOT NULL DEFAULT '',
				posten_id bigint(20) unsigned NULL,
				status varchar(20) NOT NULL DEFAULT 'offen',
				hinweis varchar(190) NOT NULL DEFAULT '',
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY extern (quelle,extern_id),
				KEY status (status)
			) {$wpdb->get_charset_collate()};"
		);
		if ( ! get_option( self::OPT_TOKEN ) ) {
			update_option( self::OPT_TOKEN, wp_generate_password( 32, false, false ), false );
		}
	}

	/* ------------------------------------------------------------------ *
	 * Schnittstelle für das Google-Apps-Script im Vereins-Gmail
	 * ------------------------------------------------------------------ */

	public static function rest() {
		register_rest_route(
			'hkl/v1',
			'/eingang',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_eingang' ),
				'permission_callback' => function ( $req ) {
					$soll = (string) get_option( self::OPT_TOKEN );
					return '' !== $soll && hash_equals( $soll, (string) $req->get_header( 'x_hkl_token' ) );
				},
			)
		);
	}

	public static function rest_eingang( $req ) {
		$mails = (array) $req->get_param( 'mails' );
		$res   = array( 'neu' => 0, 'verbucht' => 0, 'doppelt' => 0, 'unbekannt' => 0 );
		foreach ( array_slice( $mails, 0, 100 ) as $m ) {
			if ( ! is_array( $m ) ) {
				continue;
			}
			$e = self::aus_mail( $m );
			if ( ! $e ) {
				$res['unbekannt']++;
				continue;
			}
			$r = self::speichern( $e );
			$res[ 'doppelt' === $r ? 'doppelt' : 'neu' ] += 1;
			if ( 'verbucht' === $r ) {
				$res['verbucht']++;
			}
		}
		update_option( self::OPT_LETZT, current_time( 'mysql' ), false );
		return rest_ensure_response( $res );
	}

	/* ------------------------------------------------------------------ *
	 * Auslesen
	 * ------------------------------------------------------------------ */

	private static function betrag( $s ) {
		$s = str_replace( array( "'", '’', ' ', "\xc2\xa0" ), '', (string) $s );
		if ( preg_match( '/^\d+,\d{2}$/', $s ) ) {
			$s = str_replace( ',', '.', $s );
		}
		$s = str_replace( ',', '', $s );
		return is_numeric( $s ) ? round( (float) $s, 2 ) : null;
	}

	private static function datum( $s ) {
		if ( preg_match( '/(\d{1,2})\.(\d{1,2})\.(\d{4})/', (string) $s, $m ) ) {
			return sprintf( '%04d-%02d-%02d', $m[3], $m[2], $m[1] );
		}
		if ( preg_match( '/(\d{4})-(\d{2})-(\d{2})/', (string) $s, $m ) ) {
			return $m[1] . '-' . $m[2] . '-' . $m[3];
		}
		return null;
	}

	/** Text zwischen zwei Überschriften einer TWINT-Mail. */
	private static function block( $text, $von, $bis ) {
		$p = '/(?:^|\n)\s*' . preg_quote( $von, '/' ) . '\s*\n(.*?)(?:\n\s*(?:' . $bis . ')\b|$)/su';
		return preg_match( $p, $text, $m ) ? trim( preg_replace( '/\s+/', ' ', $m[1] ) ) : '';
	}

	/** Eine Benachrichtigungsmail in einen Eingang umwandeln, oder null. */
	public static function aus_mail( $m ) {
		$von    = strtolower( isset( $m['von'] ) ? (string) $m['von'] : '' );
		$text   = str_replace( "\r", '', isset( $m['text'] ) ? (string) $m['text'] : '' );
		$betr   = isset( $m['betreff'] ) ? (string) $m['betreff'] : '';
		$id     = isset( $m['id'] ) ? substr( sanitize_text_field( (string) $m['id'] ), 0, 120 ) : '';
		$mdatum = self::datum( isset( $m['datum'] ) ? (string) $m['datum'] : '' );
		if ( '' === $text || '' === $id ) {
			return null;
		}
		if ( false !== strpos( $von, 'twint' ) ) {
			if ( ! preg_match( '/Betrag\s*\n\s*CHF\s*([\d\'’.,]+)/u', $text, $b ) ) {
				return null;
			}
			$trx = preg_match( '/Transaktions-Nr\.\s*\n\s*([0-9a-f-]{8,})/i', $text, $x ) ? $x[1] : $id;
			$dat = preg_match( '/Transaktionsdatum\s*\n\s*([\d.]+)/', $text, $d ) ? self::datum( $d[1] ) : $mdatum;
			return array(
				'quelle'     => 'twint',
				'extern_id'  => $trx,
				'datum'      => $dat ? $dat : current_time( 'Y-m-d' ),
				'betrag'     => self::betrag( $b[1] ),
				'name'       => self::block( $text, 'Name', 'Nachricht|Bitte|Freundliche' ),
				'mitteilung' => self::block( $text, 'Nachricht', 'Bitte|Möchten|Freundliche' ),
			);
		}
		// Bank (LUKB und andere): nur Gutschriften / Eingänge, Betrag nach «CHF».
		$alles = $betr . "\n" . $text;
		if ( preg_match( '/belastung|lastschrift|abbuchung/i', $alles ) && ! preg_match( '/gutschrift|eingang/i', $alles ) ) {
			return null;
		}
		if ( ! preg_match( '/(?:CHF|Fr\.)\s*([\d\'’]+(?:[.,]\d{2})?)/u', $alles, $b ) && ! preg_match( '/([\d\'’]+[.,]\d{2})\s*CHF/u', $alles, $b ) ) {
			return null;
		}
		$name = '';
		if ( preg_match( '/(?:Auftraggeber(?:in)?|Absender(?:in)?|Zahlungspflichtige[rn]?|Von|Debitor)\s*:?\s*\n?\s*([^\n]{2,80})/iu', $text, $n ) ) {
			$name = trim( $n[1] );
		}
		$mitteil = '';
		if ( preg_match( '/(?:Mitteilung|Referenz|Zahlungszweck|Zusätzliche Informationen)\s*:?\s*\n?\s*([^\n]{2,140})/iu', $text, $t ) ) {
			$mitteil = trim( $t[1] );
		}
		$dat = null;
		if ( preg_match( '/(?:Valuta|Buchungsdatum|Datum)\s*:?\s*\n?\s*(\d{1,2}\.\d{1,2}\.\d{4})/iu', $text, $d ) ) {
			$dat = self::datum( $d[1] );
		}
		return array(
			'quelle'     => 'bank',
			'extern_id'  => $id,
			'datum'      => $dat ? $dat : ( $mdatum ? $mdatum : current_time( 'Y-m-d' ) ),
			'betrag'     => self::betrag( $b[1] ),
			'name'       => $name,
			'mitteilung' => $mitteil ? $mitteil : mb_substr( trim( preg_replace( '/\s+/', ' ', $text ) ), 0, 250 ),
			'roh'        => $alles,
		);
	}

	/** camt.054 / camt.053 (XML oder ZIP mit XML) in Eingänge umwandeln. */
	public static function aus_camt( $inhalt ) {
		$xmls = array();
		if ( 'PK' === substr( $inhalt, 0, 2 ) && class_exists( 'ZipArchive' ) ) {
			$tmp = wp_tempnam( 'camt' );
			file_put_contents( $tmp, $inhalt ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			$z = new ZipArchive();
			if ( true === $z->open( $tmp ) ) {
				for ( $i = 0; $i < $z->numFiles; $i++ ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName
					if ( preg_match( '/\.xml$/i', $z->getNameIndex( $i ) ) ) {
						$xmls[] = $z->getFromIndex( $i );
					}
				}
				$z->close();
			}
			wp_delete_file( $tmp );
		} else {
			$xmls[] = $inhalt;
		}
		$out = array();
		foreach ( $xmls as $x ) {
			$alt = libxml_use_internal_errors( true );
			$doc = simplexml_load_string( $x, 'SimpleXMLElement', LIBXML_NONET );
			libxml_use_internal_errors( $alt );
			if ( ! $doc ) {
				continue;
			}
			$q = function ( $el, $pfad ) {
				$r = $el->xpath( $pfad );
				return $r ? trim( (string) $r[0] ) : '';
			};
			foreach ( (array) $doc->xpath( '//*[local-name()="Ntry"]' ) as $n ) {
				if ( 'CRDT' !== $q( $n, './*[local-name()="CdtDbtInd"]' ) ) {
					continue;
				}
				$dat = $q( $n, './*[local-name()="BookgDt"]/*' );
				$dat = $dat ? $dat : $q( $n, './*[local-name()="ValDt"]/*' );
				$txs = (array) $n->xpath( './/*[local-name()="TxDtls"]' );
				if ( ! $txs ) {
					$txs = array( $n );
				}
				foreach ( $txs as $k => $tx ) {
					$amt = $q( $tx, './*[local-name()="Amt"]' );
					$amt = '' !== $amt ? $amt : $q( $tx, './/*[local-name()="TxAmt"]/*[local-name()="Amt"]' );
					$amt = '' !== $amt ? $amt : $q( $n, './*[local-name()="Amt"]' );
					$ref = $q( $tx, './/*[local-name()="CdtrRefInf"]/*[local-name()="Ref"]' );
					$ust = $q( $tx, './/*[local-name()="RmtInf"]/*[local-name()="Ustrd"]' );
					$nm  = $q( $tx, './/*[local-name()="RltdPties"]/*[local-name()="Dbtr"]//*[local-name()="Nm"]' );
					$eid = $q( $tx, './/*[local-name()="Refs"]/*[local-name()="AcctSvcrRef"]' );
					if ( ! $eid ) {
						$nr  = $q( $n, './*[local-name()="AcctSvcrRef"]' );
						$eid = $nr ? $nr . '-' . $k : md5( $dat . '|' . $amt . '|' . $ref . '|' . $ust . '|' . $nm . '|' . $k );
					}
					$out[] = array(
						'quelle'     => 'camt',
						'extern_id'  => substr( $eid, 0, 120 ),
						'datum'      => self::datum( $dat ) ? self::datum( $dat ) : current_time( 'Y-m-d' ),
						'betrag'     => round( (float) $amt, 2 ),
						'name'       => $nm,
						'mitteilung' => trim( $ref . ( $ref && $ust ? ' · ' : '' ) . $ust ),
						'roh'        => $ref . ' ' . $ust,
					);
				}
			}
		}
		return $out;
	}

	/* ------------------------------------------------------------------ *
	 * Zuordnen
	 * ------------------------------------------------------------------ */

	/** Rechnungsnummer aus HKL-Nummer, QR-Referenz (27 Ziffern) oder RF-Referenz. */
	public static function posten_aus_text( $text ) {
		$text = (string) $text;
		if ( preg_match( '/HKL\s*-?\s*0*(\d{1,9})\b/i', $text, $m ) ) {
			return (int) $m[1];
		}
		if ( preg_match_all( '/(?:\d[ ]?){27}/', $text, $mm ) ) {
			foreach ( $mm[0] as $r ) {
				$r = str_replace( ' ', '', $r );
				if ( strlen( $r ) === 27 && HKL_QR::qrr( substr( $r, 0, 26 ) ) === $r && (int) substr( $r, 0, 26 ) > 0 ) {
					return (int) substr( $r, 0, 26 );
				}
			}
		}
		return 0;
	}

	private static function posten( $id ) {
		global $wpdb;
		$t = HKL_Zahlungen::table();
		return $id ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", $id ) ) : null; // phpcs:ignore WordPress.DB
	}

	private static function norm( $s ) {
		$s = remove_accents( mb_strtolower( (string) $s ) );
		return trim( preg_replace( '/[^a-z0-9]+/', ' ', $s ) );
	}

	/** Passt der Name aus der Zahlung zum Mitglied der Rechnung? */
	private static function name_passt( $name, $email ) {
		$name = self::norm( $name );
		$u    = get_user_by( 'email', $email );
		if ( '' === $name || ! $u ) {
			return false;
		}
		$nn = self::norm( $u->last_name );
		$vn = self::norm( $u->first_name );
		return ( strlen( $nn ) > 1 && false !== strpos( ' ' . $name . ' ', ' ' . $nn . ' ' ) ) || ( strlen( $vn ) > 1 && strlen( $nn ) > 1 && false !== strpos( $name, $vn ) && false !== strpos( $name, substr( $nn, 0, 3 ) ) );
	}

	/** Ergebnis der Zuordnung: [status, posten_id, hinweis]. */
	public static function zuordnen( $e ) {
		global $wpdb;
		$pid = self::posten_aus_text( $e['mitteilung'] . ' ' . ( isset( $e['roh'] ) ? $e['roh'] : '' ) );
		$p   = self::posten( $pid );
		if ( ! $p && $pid && HKL_Kasse::ersetzt( $pid ) ) {
			return array( 'ersetzt', $pid, '' ); // Rechnung wurde durch einen neuen Zahlungsrhythmus ersetzt, siehe speichern()
		}
		if ( $p ) {
			if ( $p->bezahlt_am ) {
				return array( 'pruefen', (int) $p->id, 'Rechnung HKL' . (int) $p->id . ' ist bereits bezahlt. Doppelzahlung?' );
			}
			if ( abs( (float) $p->betrag - (float) $e['betrag'] ) < 0.005 ) {
				return array( 'verbucht', (int) $p->id, 'Rechnungsnummer und Betrag passen.' );
			}
			return array( 'pruefen', (int) $p->id, 'Betrag weicht ab: erwartet ' . HKL_Zahlungen::chf( $p->betrag ) . '.' );
		}
		$t     = HKL_Zahlungen::table();
		$kand  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE bezahlt_am IS NULL AND betrag > 0 AND ABS(betrag - %f) < 0.005 ORDER BY faellig ASC", (float) $e['betrag'] ) ); // phpcs:ignore WordPress.DB
		$namen = array_values( array_filter( $kand, function ( $r ) use ( $e ) { return self::name_passt( $e['name'], $r->email ); } ) );
		if ( count( $namen ) >= 1 ) {
			return array( 'vorschlag', (int) $namen[0]->id, 'Betrag und Name passen, keine Rechnungsnummer.' );
		}
		if ( 1 === count( $kand ) ) {
			return array( 'vorschlag', (int) $kand[0]->id, 'Nur der Betrag passt. Bitte prüfen.' );
		}
		if ( ! $kand ) {
			// Betrag einer ersetzten Rechnung (z.B. altes Semester bezahlt, inzwischen auf Quartal umgestellt)?
			foreach ( HKL_Kasse::ersetzt_mit_betrag( (float) $e['betrag'] ) as $id => $x ) {
				if ( self::name_passt( $e['name'], $x['email'] ) ) {
					return array( 'vorschlag', (int) $id, 'Betrag und Name passen zu einer ersetzten Rechnung (neuer Zahlungsrhythmus). Verbuchen rechnet sie an.' );
				}
			}
		}
		return array( 'offen', null, $kand ? count( $kand ) . ' offene Rechnungen mit diesem Betrag.' : 'Keine passende offene Rechnung gefunden.' );
	}

	private static function verbuchen( $pid, $datum ) {
		global $wpdb;
		$wpdb->update( HKL_Zahlungen::table(), array( 'bezahlt_am' => $datum, 'updated_at' => current_time( 'mysql' ) ), array( 'id' => (int) $pid ) );
	}

	/** Neuen Eingang speichern und zuordnen. Rückgabe: Status oder «doppelt». */
	public static function speichern( $e ) {
		global $wpdb;
		$t = self::table();
		if ( null === $e['betrag'] || $e['betrag'] <= 0 ) {
			return 'doppelt';
		}
		if ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t} WHERE quelle = %s AND extern_id = %s", $e['quelle'], $e['extern_id'] ) ) ) { // phpcs:ignore WordPress.DB
			return 'doppelt';
		}
		list( $st, $pid, $hinweis ) = self::zuordnen( $e );
		if ( 'ersetzt' === $st ) {
			list( $st, $pid, $hinweis ) = HKL_Kasse::ersetzt_bezahlt( $pid, (float) $e['betrag'], $e['datum'] );
		}
		$wpdb->insert(
			$t,
			array(
				'quelle'     => $e['quelle'],
				'extern_id'  => $e['extern_id'],
				'datum'      => $e['datum'],
				'betrag'     => $e['betrag'],
				'name'       => mb_substr( sanitize_text_field( $e['name'] ), 0, 190 ),
				'mitteilung' => mb_substr( sanitize_text_field( $e['mitteilung'] ), 0, 255 ),
				'posten_id'  => $pid,
				'status'     => $st,
				'hinweis'    => mb_substr( (string) $hinweis, 0, 190 ),
				'created_at' => current_time( 'mysql' ),
			)
		);
		if ( 'verbucht' === $st ) {
			self::verbuchen( $pid, $e['datum'] );
		}
		return $st;
	}

	/* ------------------------------------------------------------------ *
	 * Aktionen des Kassiers
	 * ------------------------------------------------------------------ */

	private static function pruefen( $nonce ) {
		if ( ! current_user_can( HKL_Zahlungen::CAP ) ) {
			wp_die( 'Keine Berechtigung.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( $nonce );
	}

	private static function zurueck( $msg, $n = null ) {
		$url = wp_get_referer() ? wp_get_referer() : home_url( '/' );
		$url = remove_query_arg( array( 'hkl_msg', 'hkl_n' ), strtok( $url, '#' ) );
		$arg = array( 'hkl_msg' => $msg );
		if ( null !== $n ) {
			$arg['hkl_n'] = (int) $n;
		}
		wp_safe_redirect( add_query_arg( $arg, $url ) . '#hkl-ab' );
		exit;
	}

	public static function handle_aktion() {
		global $wpdb;
		self::pruefen( 'hkl_ab_aktion' );
		$t   = self::table();
		$id  = isset( $_POST['id'] ) ? (int) $_POST['id'] : 0;
		$was = isset( $_POST['was'] ) ? sanitize_key( $_POST['was'] ) : '';
		$e   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB
		if ( ! $e ) {
			self::zurueck( 'ab_fehlt' );
		}
		if ( 'verbuchen' === $was ) {
			$pid = isset( $_POST['posten'] ) ? (int) $_POST['posten'] : 0;
			$p   = self::posten( $pid );
			if ( ! $p && $pid && HKL_Kasse::ersetzt( $pid ) ) {
				// Ersetzte Rechnung: wieder einsetzen und als bezahlt verbuchen (Betrag gilt wie auf der alten Rechnung).
				$x = HKL_Kasse::ersetzt( $pid );
				list( $st, $pid2, $hinweis ) = HKL_Kasse::ersetzt_bezahlt( $pid, (float) $x['betrag'], $e->datum ? $e->datum : current_time( 'Y-m-d' ) );
				if ( 'verbucht' !== $st ) {
					$wpdb->update( $t, array( 'status' => 'pruefen', 'hinweis' => mb_substr( (string) $hinweis, 0, 190 ) ), array( 'id' => $id ) );
					self::zurueck( 'ab_wahl' );
				}
				$wpdb->update( $t, array( 'status' => 'verbucht', 'posten_id' => $pid2, 'hinweis' => mb_substr( 'Vom Kassier zugeordnet. ' . $hinweis, 0, 190 ) ), array( 'id' => $id ) );
				self::zurueck( 'ab_verbucht' );
			}
			if ( ! $p ) {
				self::zurueck( 'ab_wahl' );
			}
			self::verbuchen( $pid, $e->datum ? $e->datum : current_time( 'Y-m-d' ) );
			$wpdb->update( $t, array( 'status' => 'verbucht', 'posten_id' => $pid, 'hinweis' => 'Vom Kassier zugeordnet.' ), array( 'id' => $id ) );
			self::zurueck( 'ab_verbucht' );
		} elseif ( 'ignorieren' === $was ) {
			$wpdb->update( $t, array( 'status' => 'ignoriert' ), array( 'id' => $id ) );
			self::zurueck( 'ab_ignoriert' );
		} elseif ( 'zurueck' === $was ) {
			if ( 'verbucht' === $e->status && $e->posten_id ) {
				$pt = HKL_Zahlungen::table();
				$wpdb->query( $wpdb->prepare( "UPDATE {$pt} SET bezahlt_am = NULL WHERE id = %d", (int) $e->posten_id ) ); // phpcs:ignore WordPress.DB
			}
			$wpdb->update( $t, array( 'status' => 'offen', 'hinweis' => 'Zurückgesetzt.' ), array( 'id' => $id ) );
			self::zurueck( 'ab_zurueck' );
		}
		self::zurueck( 'ab_fehlt' );
	}

	public static function handle_camt() {
		self::pruefen( 'hkl_ab_camt' );
		$f = isset( $_FILES['datei'] ) ? $_FILES['datei'] : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( ! $f || ! empty( $f['error'] ) || ! is_uploaded_file( $f['tmp_name'] ) || $f['size'] > 10 * MB_IN_BYTES ) {
			self::zurueck( 'ab_datei' );
		}
		$eingaenge = self::aus_camt( file_get_contents( $f['tmp_name'] ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( ! $eingaenge ) {
			self::zurueck( 'ab_leer' );
		}
		$neu = 0;
		foreach ( $eingaenge as $e ) {
			$neu += 'doppelt' === self::speichern( $e ) ? 0 : 1;
		}
		self::zurueck( 'ab_camt', $neu );
	}

	public static function handle_token() {
		self::pruefen( 'hkl_ab_token' );
		update_option( self::OPT_TOKEN, wp_generate_password( 32, false, false ), false );
		self::zurueck( 'ab_token' );
	}

	public static function handle_suche() {
		self::pruefen( 'hkl_ab_suche' );
		$s = isset( $_POST['suche'] ) ? sanitize_text_field( wp_unslash( $_POST['suche'] ) ) : '';
		update_option( self::OPT_SUCHE, '' !== $s ? $s : self::SUCHE, false );
		self::zurueck( 'ab_suche' );
	}

	/* ------------------------------------------------------------------ *
	 * Darstellung (Reiter «Zahlungseingänge» unter Mitglieder & Beiträge)
	 * ------------------------------------------------------------------ */

	public static function meldungen() {
		return array(
			'ab_verbucht'  => array( 'Zahlung verbucht. Die Rechnung ist jetzt als bezahlt markiert.', true ),
			'ab_ignoriert' => array( 'Eingang ignoriert.', true ),
			'ab_zurueck'   => array( 'Zurückgesetzt. Die Rechnung ist wieder offen.', true ),
			'ab_wahl'      => array( 'Bitte eine Rechnung auswählen.', false ),
			'ab_fehlt'     => array( 'Eingang nicht gefunden.', false ),
			'ab_datei'     => array( 'Die Datei konnte nicht gelesen werden (max. 10 MB, XML oder ZIP).', false ),
			'ab_leer'      => array( 'In der Datei wurden keine Gutschriften gefunden. Ist es eine camt.054- oder camt.053-Datei?', false ),
			'ab_camt'      => array( '%d neue Eingänge aus der Datei übernommen. Bereits bekannte wurden übersprungen.', true ),
			'ab_token'     => array( 'Neuer Schlüssel erzeugt. Bitte das Skript im Gmail mit dem neuen Schlüssel aktualisieren.', true ),
			'ab_suche'     => array( 'Suchfilter gespeichert. Bitte das Skript im Gmail aktualisieren.', true ),
		);
	}

	private static function form( $action, $extra = '' ) {
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . $extra . '><input type="hidden" name="action" value="hkl_ab_' . esc_attr( $action ) . '">' . wp_nonce_field( 'hkl_ab_' . $action, '_wpnonce', true, false );
	}

	/** Das Google-Apps-Script mit eingesetzter Adresse und Schlüssel. */
	public static function skript() {
		$url   = add_query_arg( 'rest_route', '/hkl/v1/eingang', home_url( '/' ) );
		$suche = get_option( self::OPT_SUCHE, self::SUCHE );
		return "// HKL Zahlungsabgleich: liest Zahlungsbenachrichtigungen und meldet sie der Website.\n"
			. "// Einmal «einrichten» ausführen, danach läuft «hklAbgleich» alle 15 Minuten.\n"
			. 'const HKL_URL = ' . wp_json_encode( $url ) . ";\n"
			. 'const HKL_TOKEN = ' . wp_json_encode( (string) get_option( self::OPT_TOKEN ) ) . ";\n"
			. 'const HKL_SUCHE = ' . wp_json_encode( $suche . ' -label:HKL-abgeglichen newer_than:3d' ) . ";\n\n"
			. "function hklAbgleich() {\n"
			. "  const label = GmailApp.getUserLabelByName('HKL-abgeglichen') || GmailApp.createLabel('HKL-abgeglichen');\n"
			. "  const threads = GmailApp.search(HKL_SUCHE, 0, 50);\n"
			. "  const mails = [];\n"
			. "  threads.forEach(t => t.getMessages().forEach(m => mails.push({\n"
			. "    id: m.getId(), von: m.getFrom(), betreff: m.getSubject(),\n"
			. "    datum: m.getDate().toISOString(), text: m.getPlainBody().slice(0, 6000)\n"
			. "  })));\n"
			. "  if (!mails.length) return;\n"
			. "  const r = UrlFetchApp.fetch(HKL_URL, {method: 'post', contentType: 'application/json',\n"
			. "    headers: {'X-HKL-Token': HKL_TOKEN}, payload: JSON.stringify({mails: mails}), muteHttpExceptions: true});\n"
			. "  if (r.getResponseCode() === 200) { threads.forEach(t => t.addLabel(label)); }\n"
			. "  console.log(r.getResponseCode() + ' ' + r.getContentText());\n"
			. "}\n\n"
			. "function einrichten() {\n"
			. "  ScriptApp.getProjectTriggers().forEach(t => ScriptApp.deleteTrigger(t));\n"
			. "  ScriptApp.newTrigger('hklAbgleich').timeBased().everyMinutes(15).create();\n"
			. "  hklAbgleich();\n"
			. "}\n";
	}

	private static function quelle( $q ) {
		$q = array( 'twint' => '📱 TWINT', 'bank' => '🏦 Bank', 'camt' => '📄 camt' )[ $q ] ?? $q;
		return $q;
	}

	/** Auswahl offener Rechnungen für die manuelle Zuordnung. */
	private static function posten_select( $vorschlag, $betrag ) {
		global $wpdb;
		$t    = HKL_Zahlungen::table();
		$rows = $wpdb->get_results( "SELECT * FROM {$t} WHERE bezahlt_am IS NULL AND betrag > 0 ORDER BY email ASC, faellig ASC LIMIT 500" ); // phpcs:ignore WordPress.DB
		usort(
			$rows,
			function ( $a, $b ) use ( $betrag ) {
				return ( abs( $a->betrag - $betrag ) >= 0.005 ) - ( abs( $b->betrag - $betrag ) >= 0.005 );
			}
		);
		$h = '<select name="posten" style="max-width:260px"><option value="">Rechnung wählen …</option>';
		foreach ( HKL_Kasse::ersetzt_mit_betrag( $betrag ) as $id => $x ) {
			$u  = get_user_by( 'email', $x['email'] );
			$h .= '<option value="' . (int) $id . '"' . selected( (int) $vorschlag, (int) $id, false ) . '>' . esc_html( ( $u ? HKL_Verein::name( $u ) : $x['email'] ) . ' · ' . $x['bezeichnung'] . ' (ersetzt) · ' . HKL_Zahlungen::chf( $x['betrag'] ) ) . '</option>';
		}
		foreach ( $rows as $r ) {
			$u  = get_user_by( 'email', $r->email );
			$h .= '<option value="' . (int) $r->id . '"' . selected( (int) $vorschlag, (int) $r->id, false ) . '>' . esc_html( ( $u ? HKL_Verein::name( $u ) : $r->email ) . ' · ' . $r->bezeichnung . ' · ' . HKL_Zahlungen::chf( $r->betrag ) ) . '</option>';
		}
		return $h . '</select>';
	}

	private static function posten_text( $pid ) {
		$p = self::posten( $pid );
		if ( ! $p ) {
			return '';
		}
		$u = get_user_by( 'email', $p->email );
		return ( $u ? HKL_Verein::name( $u ) : $p->email ) . ' · ' . $p->bezeichnung . ' · ' . HKL_Zahlungen::chf( $p->betrag );
	}

	public static function abschnitt() {
		global $wpdb;
		$t     = self::table();
		$offen = $wpdb->get_results( "SELECT * FROM {$t} WHERE status IN ('offen','vorschlag','pruefen') ORDER BY datum DESC, id DESC LIMIT 200" ); // phpcs:ignore WordPress.DB
		$fertig = $wpdb->get_results( "SELECT * FROM {$t} WHERE status IN ('verbucht','ignoriert') ORDER BY datum DESC, id DESC LIMIT 60" ); // phpcs:ignore WordPress.DB
		$letzt = get_option( self::OPT_LETZT );
		$h     = '<div id="hkl-ab"><h3 style="margin:0 0 6px!important">💳 Zahlungseingänge</h3>';
		$h    .= '<p><small>TWINT- und Bank-Benachrichtigungen aus dem Vereins-Gmail kommen automatisch hierher' . ( $letzt ? ' (zuletzt ' . esc_html( wp_date( 'd.m.Y H:i', strtotime( $letzt ) ) ) . ')' : ' (noch nicht eingerichtet, siehe unten)' ) . '. Passen Rechnungsnummer und Betrag genau, wird die Rechnung automatisch als bezahlt markiert. Alles andere bestätigst du hier. Es wird nie Geld bewegt.</small></p>';

		$h .= '<h3>Zu prüfen (' . count( $offen ) . ')</h3>';
		if ( ! $offen ) {
			$h .= '<p class="ok">✓ Nichts zu prüfen.</p>';
		} else {
			$h .= '<div class="tabelle"><table><thead><tr><th>Datum</th><th>Eingang</th><th class="r">Betrag</th><th>Zuordnung</th></tr></thead><tbody>';
			foreach ( $offen as $e ) {
				$farbe = 'vorschlag' === $e->status ? 'ok' : 'offen';
				$h    .= '<tr><td>' . esc_html( $e->datum ? wp_date( 'd.m.Y', strtotime( $e->datum . ' 12:00' ) ) : '–' ) . '<br><small>' . esc_html( self::quelle( $e->quelle ) ) . '</small></td>';
				$h    .= '<td>' . ( $e->name ? '<strong>' . esc_html( $e->name ) . '</strong><br>' : '' ) . '<small>' . esc_html( $e->mitteilung ) . '</small></td>';
				$h    .= '<td class="r"><strong>' . esc_html( HKL_Zahlungen::chf( $e->betrag ) ) . '</strong></td><td>';
				$h    .= '<small class="' . $farbe . '">' . esc_html( $e->hinweis ) . '</small>';
				$h    .= self::form( 'aktion', ' class="zeile"' ) . '<input type="hidden" name="id" value="' . (int) $e->id . '">' . self::posten_select( $e->posten_id, (float) $e->betrag )
					. '<button class="gruen" name="was" value="verbuchen">✓ Verbuchen</button><button class="hell" name="was" value="ignorieren">Ignorieren</button></form>';
				$h    .= '</td></tr>';
			}
			$h .= '</tbody></table></div>';
		}

		$h .= '<details><summary><strong>Zuletzt verbucht oder ignoriert (' . count( $fertig ) . ')</strong></summary>';
		if ( $fertig ) {
			$h .= '<div class="tabelle"><table><tbody>';
			foreach ( $fertig as $e ) {
				$h .= '<tr><td>' . esc_html( $e->datum ? wp_date( 'd.m.Y', strtotime( $e->datum . ' 12:00' ) ) : '–' ) . '<br><small>' . esc_html( self::quelle( $e->quelle ) ) . '</small></td>'
					. '<td>' . ( $e->name ? esc_html( $e->name ) . '<br>' : '' ) . '<small>' . esc_html( $e->mitteilung ) . '</small></td>'
					. '<td class="r">' . esc_html( HKL_Zahlungen::chf( $e->betrag ) ) . '</td>'
					. '<td>' . ( 'verbucht' === $e->status ? '<span class="ok">✅ ' . esc_html( self::posten_text( $e->posten_id ) ) . '</span>' : '<small class="grau">ignoriert</small>' )
					. self::form( 'aktion' ) . '<input type="hidden" name="id" value="' . (int) $e->id . '"><button class="hell" name="was" value="zurueck">Rückgängig</button></form></td></tr>';
			}
			$h .= '</tbody></table></div>';
		}
		$h .= '</details>';

		$h .= '<h3>Kontoauszug-Datei hochladen</h3><p><small>Im LUKB E-Banking die Gutschriften als camt.054 (oder den Kontoauszug als camt.053) herunterladen und hier hochladen. Bereits bekannte Zahlungen werden übersprungen.</small></p>';
		$h .= self::form( 'camt', ' enctype="multipart/form-data" class="zeile"' ) . '<input type="file" name="datei" accept=".xml,.zip" required><button>Hochladen und abgleichen</button></form>';

		$h .= '<details style="margin-top:14px"><summary><strong>⚙️ Automatik im Gmail einrichten</strong></summary><div class="box">';
		$h .= '<ol style="margin:0 0 10px 18px"><li>Im Vereins-Gmail angemeldet <a href="https://script.google.com/home/projects/create" target="_blank" rel="noopener">script.google.com</a> öffnen (neues Projekt).</li>'
			. '<li>Den Inhalt unten komplett hineinkopieren und speichern.</li>'
			. '<li>Oben die Funktion «einrichten» wählen und «Ausführen». Google fragt einmal nach Zugriff auf Gmail und Internet: erlauben.</li>'
			. '<li>Fertig: Alle 15 Minuten werden neue Benachrichtigungen gemeldet und im Gmail mit «HKL-abgeglichen» markiert.</li></ol>';
		$h .= '<textarea readonly rows="14" style="width:100%;font-family:monospace;font-size:12px" onclick="this.select()">' . esc_textarea( self::skript() ) . '</textarea>';
		$h .= '<p><small>Der Schlüssel im Skript erlaubt nur das Melden von Zahlungseingängen. Gib das Skript nicht weiter.</small></p>';
		$h .= self::form( 'suche', ' class="zeile"' ) . '<label>Gmail-Suchfilter<input type="text" name="suche" style="width:360px" value="' . esc_attr( get_option( self::OPT_SUCHE, self::SUCHE ) ) . '"></label><button class="hell">Speichern</button></form>';
		$h .= self::form( 'token', ' onsubmit="return confirm(\'Neuen Schlüssel erzeugen? Das bestehende Skript funktioniert danach erst wieder mit dem neuen Inhalt.\')"' ) . '<button class="hell">Neuen Schlüssel erzeugen</button></form>';
		$h .= '</div></details></div>';
		return $h;
	}
}
