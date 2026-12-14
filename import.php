<?php
/**
 * Termine aus einem iCal-Kalender übernehmen (z.B. SpielerPlus «Kalender abonnieren»).
 * Zwei Schritte: Vorschau mit Titel und Turnhalle pro Terminart, dann Import. Doppelte werden übersprungen.
 */
defined( 'ABSPATH' ) || exit;

class HKL_Import {
	const CAP = 'edit_others_hkl_trainings';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_hkl_termin_import', array( __CLASS__, 'handle' ) );
	}

	public static function menu() {
		add_submenu_page( 'edit.php?post_type=' . HKL_Trainings::CPT, 'Termine importieren', 'Import (iCal)', self::CAP, 'hkl-import', array( __CLASS__, 'seite' ) );
	}

	/** Liest VEVENTs aus einem iCal-Text. @return array[] uid, datum, beginn, ende, titel, ort */
	public static function parse( $ics ) {
		$ics  = preg_replace( "/\r?\n[ \t]/", '', (string) $ics ); // gefaltete Zeilen zusammensetzen
		$out  = array();
		$tz   = wp_timezone();
		$teil = explode( 'BEGIN:VEVENT', $ics );
		array_shift( $teil );
		foreach ( $teil as $b ) {
			$b   = strstr( $b, 'END:VEVENT', true ) ?: $b;
			$get = function ( $k ) use ( $b ) {
				return preg_match( '/^' . $k . '(;[^:\r\n]*)?:(.*)$/m', $b, $m ) ? array( trim( $m[1], ';' ), trim( $m[2] ) ) : array( '', '' );
			};
			list( $p_s, $s ) = $get( 'DTSTART' );
			list( $p_e, $e ) = $get( 'DTEND' );
			if ( ! $s || preg_match( '/^STATUS:CANCELLED/m', $b ) ) {
				continue;
			}
			$dt = function ( $v, $param ) use ( $tz ) {
				if ( preg_match( '/^(\d{8})$/', $v ) ) { // ganztägig
					return DateTimeImmutable::createFromFormat( '!Ymd', $v, $tz );
				}
				$utc  = 'Z' === substr( $v, -1 );
				$zone = $tz;
				if ( preg_match( '/TZID=([^;]+)/', $param, $m ) ) {
					try {
						$zone = new DateTimeZone( $m[1] );
					} catch ( Exception $ex ) {
						$zone = $tz;
					}
				}
				$d = DateTimeImmutable::createFromFormat( 'Ymd\THis', rtrim( $v, 'Z' ), $utc ? new DateTimeZone( 'UTC' ) : $zone );
				if ( ! $d ) {
					return null;
				}
				// Mit Zeitzone (z.B. Europe/Berlin = Schweizer Zeit) die Uhrzeit unverändert übernehmen;
				// UTC-Zeiten in Schweizer Zeit umrechnen, auch wenn WordPress noch auf UTC steht.
				return $utc ? $d->setTimezone( new DateTimeZone( 'Europe/Zurich' ) ) : $d;
			};
			$start = $dt( $s, $p_s );
			$ende  = $e ? $dt( $e, $p_e ) : null;
			if ( ! $start ) {
				continue;
			}
			$ganz  = (bool) preg_match( '/^\d{8}$/', $s );
			$text  = function ( $v ) {
				return trim( str_replace( array( '\\,', '\\;', '\\n', '\\N', '\\\\' ), array( ',', ';', ' ', ' ', '\\' ), $v ) );
			};
			$out[] = array(
				'uid'    => $get( 'UID' )[1],
				'datum'  => $start->format( 'Y-m-d' ),
				'beginn' => $ganz ? '' : $start->format( 'H:i' ),
				'ende'   => ( $ganz || ! $ende ) ? '' : $ende->format( 'H:i' ),
				'titel'  => $text( $get( 'SUMMARY' )[1] ),
				'ort'    => $text( $get( 'LOCATION' )[1] ),
			);
		}
		usort(
			$out,
			function ( $a, $b ) {
				return strcmp( $a['datum'] . $a['beginn'], $b['datum'] . $b['beginn'] );
			}
		);
		return $out;
	}

	/** Turnhalle anhand von Titel/Ort erraten (Name oder Strasse der Halle kommt darin vor). */
	private static function halle_raten( $titel, $ort ) {
		$text = mb_strtolower( $titel . ' ' . $ort );
		foreach ( (array) get_terms( array( 'taxonomy' => HKL_Trainings::TAX, 'hide_empty' => false ) ) as $h ) {
			$adr = (string) get_term_meta( $h->term_id, 'hkl_adresse', true );
			foreach ( array_merge( preg_split( '/\s+/', mb_strtolower( $h->name ) ), array( mb_strtolower( strtok( $adr, ',' ) ) ) ) as $wort ) {
				if ( mb_strlen( $wort ) >= 2 && ! in_array( $wort, array( 'turnhalle', 'sportanlage', 'halle' ), true ) && preg_match( '/\b' . preg_quote( $wort, '/' ) . '\b/u', $text ) ) {
					return (int) $h->term_id;
				}
			}
		}
		return 0;
	}

	private static function existiert( $e ) {
		$q = get_posts(
			array(
				'post_type'   => HKL_Trainings::CPT,
				'post_status' => array( 'publish', 'draft', 'pending', 'private' ),
				'numberposts' => 1,
				'fields'      => 'ids',
				'meta_query'  => array( // phpcs:ignore WordPress.DB.SlowDBQuery
					'relation' => 'OR',
					array( 'key' => '_hkl_uid', 'value' => $e['uid'] ),
					array(
						'relation' => 'AND',
						array( 'key' => '_hkl_datum', 'value' => $e['datum'] ),
						array( 'key' => '_hkl_beginn', 'value' => $e['beginn'] ),
					),
				),
			)
		);
		return (bool) $q;
	}

	private static function key() {
		return 'hkl_import_' . get_current_user_id();
	}

	public static function seite() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'Keine Berechtigung.' );
		}
		$daten = get_transient( self::key() );
		echo '<div class="wrap"><h1>Termine importieren (iCal)</h1>';
		if ( isset( $_GET['ok'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			echo '<div class="notice notice-success"><p>' . (int) $_GET['ok'] . ' Termine importiert, ' . (int) ( isset( $_GET['doppelt'] ) ? $_GET['doppelt'] : 0 ) . ' waren schon vorhanden.</p></div>'; // phpcs:ignore WordPress.Security
		}
		if ( isset( $_GET['fehler'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			echo '<div class="notice notice-error"><p>Der Kalender konnte nicht gelesen werden. Stimmt die Adresse?</p></div>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="hkl_termin_import"><input type="hidden" name="schritt" value="laden">';
		wp_nonce_field( 'hkl_termin_import' );
		echo '<p>Adresse des Kalender-Abos (bei SpielerPlus: Termine › «Kalender abonnieren», Link von «Outlook» kopieren; «webcal://» geht auch).</p>';
		echo '<p><input type="url" name="url" class="large-text code" required placeholder="https://… oder webcal://…" pattern="(https?|webcal)://.+"></p>';
		echo '<p><label>Termine ab <input type="date" name="ab" value="' . esc_attr( wp_date( 'Y-m-d' ) ) . '"></label> ';
		echo '<label style="margin-left:1em"><input type="checkbox" name="treff" value="1" checked> Treffpunkt-Zeit in Trainingsbeginn umrechnen (19:50 → 20:00)</label></p>';
		submit_button( 'Vorschau laden', 'secondary', 'submit', false );
		echo '</form>';

		if ( is_array( $daten ) && $daten['events'] ) {
			$gruppen = array();
			foreach ( $daten['events'] as $e ) {
				$gruppen[ $e['titel'] ][] = $e;
			}
			echo '<hr><h2>Vorschau: ' . count( $daten['events'] ) . ' Termine</h2>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="hkl_termin_import"><input type="hidden" name="schritt" value="import">';
			wp_nonce_field( 'hkl_termin_import' );
			echo '<table class="widefat striped"><thead><tr><th>Übernehmen</th><th>Titel im Kalender</th><th>Turnhalle</th><th>Termine</th></tr></thead><tbody>';
			$i = 0;
			foreach ( $gruppen as $titel => $liste ) {
				$e0     = $liste[0];
				$daten_ = array_map(
					function ( $e ) {
						return HKL_Trainings::datum_de( strtotime( $e['datum'] . ' 12:00' ), '{tg} {d.m.Y}' ) . ( $e['beginn'] ? ' ' . $e['beginn'] . ( $e['ende'] ? '–' . $e['ende'] : '' ) : '' ) . ( $e['doppelt'] ? ' (schon da)' : '' );
					},
					$liste
				);
				echo '<tr><td><input type="hidden" name="g[' . $i . '][orig]" value="' . esc_attr( $titel ) . '"><input type="checkbox" name="g[' . $i . '][an]" value="1" checked></td>';
				echo '<td><input type="text" name="g[' . $i . '][titel]" value="' . esc_attr( $titel ) . '" class="regular-text"><br><small>' . esc_html( $e0['ort'] ) . '</small></td>';
				echo '<td>' . HKL_Trainings::hallen_select( 'g[' . $i . '][halle]', self::halle_raten( $titel, $e0['ort'] ) ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput
				echo '<td><strong>' . count( $liste ) . '</strong> <small>' . esc_html( implode( ', ', $daten_ ) ) . '</small></td></tr>';
				$i++;
			}
			echo '</tbody></table>';
			submit_button( 'Termine importieren' );
			echo '</form>';
		}
		echo '</div>';
	}

	public static function handle() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'Keine Berechtigung.' );
		}
		check_admin_referer( 'hkl_termin_import' );
		$p    = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$zur  = admin_url( 'edit.php?post_type=' . HKL_Trainings::CPT . '&page=hkl-import' );
		if ( 'laden' === $p['schritt'] ) {
			$url = preg_replace( '#^webcal://#i', 'https://', trim( (string) $p['url'] ) );
			$r   = wp_safe_remote_get( esc_url_raw( $url ), array( 'timeout' => 20 ) );
			if ( is_wp_error( $r ) || 200 !== wp_remote_retrieve_response_code( $r ) || false === strpos( wp_remote_retrieve_body( $r ), 'BEGIN:VCALENDAR' ) ) {
				wp_safe_redirect( $zur . '&fehler=1' );
				exit;
			}
			$ab     = preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $p['ab'] ) ? $p['ab'] : wp_date( 'Y-m-d' );
			$events = array();
			foreach ( self::parse( wp_remote_retrieve_body( $r ) ) as $e ) {
				if ( $e['datum'] < $ab ) {
					continue;
				}
				// SpielerPlus liefert die Treffpunkt-Zeit (10 Minuten vor Beginn).
				if ( ! empty( $p['treff'] ) && $e['beginn'] && '50' === substr( $e['beginn'], 3 ) ) {
					$e['beginn'] = gmdate( 'H:i', strtotime( '2000-01-01 ' . $e['beginn'] ) + 600 );
				}
				$e['doppelt'] = self::existiert( $e );
				$events[]     = $e;
			}
			set_transient( self::key(), array( 'events' => $events ), HOUR_IN_SECONDS );
			wp_safe_redirect( $zur );
			exit;
		}
		$daten = get_transient( self::key() );
		$ok    = 0;
		$dopp  = 0;
		if ( is_array( $daten ) ) {
			$wahl = array();
			foreach ( isset( $p['g'] ) ? (array) $p['g'] : array() as $g ) {
				if ( ! empty( $g['an'] ) ) {
					$wahl[ (string) $g['orig'] ] = array( sanitize_text_field( $g['titel'] ), (int) $g['halle'] );
				}
			}
			foreach ( $daten['events'] as $e ) {
				if ( ! isset( $wahl[ $e['titel'] ] ) ) {
					continue;
				}
				if ( self::existiert( $e ) ) {
					$dopp++;
					continue;
				}
				list( $titel, $halle ) = $wahl[ $e['titel'] ];
				$id = wp_insert_post( array( 'post_type' => HKL_Trainings::CPT, 'post_status' => 'publish', 'post_title' => $titel ? $titel : $e['titel'] ) );
				if ( ! $id || is_wp_error( $id ) ) {
					continue;
				}
				HKL_Trainings::save_meta(
					$id,
					array(
						'datum'   => $e['datum'],
						'beginn'  => $e['beginn'],
						'ende'    => $e['ende'],
						'ort'     => $halle ? '' : $e['ort'],
						'hinweis' => '',
						'typ'     => 'training',
						'halle'   => $halle,
					)
				);
				update_post_meta( $id, '_hkl_uid', $e['uid'] );
				$ok++;
			}
			delete_transient( self::key() );
		}
		wp_safe_redirect( $zur . '&ok=' . $ok . '&doppelt=' . $dopp );
		exit;
	}
}
