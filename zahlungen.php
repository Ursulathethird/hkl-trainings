<?php
/**
 * Ausstehende Zahlungen: Der Kassier importiert die Posten aus der Tabelle «Finanzen» (CSV / Copy-Paste),
 * jedes Mitglied sieht unter [hkl_zahlungen] nur seine eigenen Beträge. Zuordnung über die E-Mail-Adresse.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class HKL_Zahlungen {

	const CAP      = 'hkl_kasse';
	const OPT_INFO = 'hkl_zahlungsinfo';

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'hkl_zahlungen';
	}

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ) );
		add_action( 'admin_post_hkl_zahlungen_import', array( __CLASS__, 'handle_import' ) );
		add_action( 'admin_post_hkl_zahlung_aktion', array( __CLASS__, 'handle_aktion' ) );
		add_action( 'admin_post_hkl_zahlungsinfo', array( __CLASS__, 'handle_info' ) );
		add_shortcode( 'hkl_zahlungen', array( __CLASS__, 'shortcode' ) );
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$t = self::table();
		dbDelta(
			"CREATE TABLE {$t} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				email varchar(190) NOT NULL,
				bezeichnung varchar(190) NOT NULL,
				betrag decimal(10,2) NOT NULL DEFAULT 0,
				faellig date NULL,
				bezahlt_am date NULL,
				referenz varchar(60) NOT NULL DEFAULT '',
				notiz varchar(190) NOT NULL DEFAULT '',
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY email_bez (email,bezeichnung),
				KEY email (email)
			) {$wpdb->get_charset_collate()};"
		);
		$admin = get_role( 'administrator' );
		if ( $admin ) {
			$admin->add_cap( self::CAP );
		}
		if ( false === get_option( self::OPT_INFO ) ) {
			update_option( self::OPT_INFO, "Bitte überweise offene Beträge mit der QR-Rechnung aus der Beitragsmail oder per TWINT.\nFragen? Melde dich beim Kassier." );
		}
	}

	public static function chf( $betrag ) {
		return 'CHF ' . number_format( (float) $betrag, 2, '.', "'" );
	}

	private static function datum( $s ) {
		$s = trim( (string) $s );
		if ( '' === $s ) {
			return null;
		}
		foreach ( array( '!d.m.Y', '!j.n.Y', '!Y-m-d', '!d.m.y' ) as $f ) {
			$d = DateTimeImmutable::createFromFormat( $f, $s );
			if ( $d ) {
				return $d->format( 'Y-m-d' );
			}
		}
		return null;
	}

	private static function betrag( $s ) {
		$s = str_replace( array( 'CHF', 'Fr.', "'", '’', ' ' ), '', (string) $s );
		$s = str_replace( ',', '.', $s );
		return is_numeric( $s ) ? round( (float) $s, 2 ) : null;
	}

	/** Liest: E-Mail; Bezeichnung; Betrag; Fällig; Bezahlt am; Referenz (Kopfzeile optional, Reihenfolge frei mit Kopfzeile). */
	public static function parse( $text ) {
		$text   = preg_replace( '/^\xEF\xBB\xBF/', '', (string) $text );
		$zeilen = preg_split( '/\r\n|\r|\n/', trim( $text ) );
		if ( ! $zeilen || '' === trim( $zeilen[0] ) ) {
			return array();
		}
		$trenn = ';';
		foreach ( array( ';', "\t", ',' ) as $t ) {
			if ( false !== strpos( $zeilen[0], $t ) ) {
				$trenn = $t;
				break;
			}
		}
		$idx  = array( 'email' => 0, 'bezeichnung' => 1, 'betrag' => 2, 'faellig' => 3, 'bezahlt' => 4, 'referenz' => 5 );
		$alias = array(
			'email'       => array( 'email', 'mail', 'emailadresse' ),
			'bezeichnung' => array( 'bezeichnung', 'posten', 'beschreibung', 'text', 'zweck' ),
			'betrag'      => array( 'betrag', 'chf', 'betragchf', 'summe', 'resjahresbeitrag', 'jahresbeitrag' ),
			'faellig'     => array( 'fällig', 'faellig', 'fälligam', 'fälligkeit', 'zahlbarbis' ),
			'bezahlt'     => array( 'bezahlt', 'bezahltam', 'zahlungseingang', 'eingang' ),
			'referenz'    => array( 'referenz', 'ref', 'qrreferenz', 'referenznummer' ),
		);
		$kopf     = str_getcsv( $zeilen[0], $trenn );
		$hat_kopf = false;
		foreach ( $kopf as $i => $k ) {
			$k = mb_strtolower( str_replace( array( '-', ' ', '_', '.' ), '', trim( $k ) ) );
			foreach ( $alias as $feld => $namen ) {
				if ( in_array( $k, $namen, true ) ) {
					$idx[ $feld ] = $i;
					$hat_kopf     = true;
				}
			}
		}
		if ( $hat_kopf ) {
			array_shift( $zeilen );
			// Spalten, die in der Kopfzeile fehlen, nicht erraten.
			foreach ( $idx as $feld => $i ) {
				$gefunden = false;
				foreach ( $kopf as $k ) {
					if ( in_array( mb_strtolower( str_replace( array( '-', ' ', '_', '.' ), '', trim( $k ) ) ), $alias[ $feld ], true ) ) {
						$gefunden = true;
					}
				}
				if ( ! $gefunden ) {
					$idx[ $feld ] = -1;
				}
			}
		}
		$out = array();
		foreach ( $zeilen as $z ) {
			if ( '' === trim( $z ) ) {
				continue;
			}
			$f     = array_map( 'trim', str_getcsv( $z, $trenn ) );
			$g     = function ( $feld ) use ( $f, $idx ) {
				return ( $idx[ $feld ] >= 0 && isset( $f[ $idx[ $feld ] ] ) ) ? $f[ $idx[ $feld ] ] : '';
			};
			$bez    = $g( 'bezahlt' );
			$betrag = self::betrag( $g( 'betrag' ) );
			$bez_am = self::datum( $bez );
			if ( ! $bez_am && in_array( mb_strtolower( $bez ), array( 'ja', 'x', 'bezahlt', 'yes', '✓' ), true ) ) {
				$bez_am = current_time( 'Y-m-d' );
			} elseif ( ! $bez_am && null !== $betrag && null !== self::betrag( $bez ) && '' !== trim( $bez ) ) {
				// «Bezahlt» als Betrag (wie in «Finanzen»): voll bezahlt oder Restbetrag offen.
				$gezahlt = self::betrag( $bez );
				if ( $gezahlt >= $betrag - 0.01 ) {
					$bez_am = current_time( 'Y-m-d' );
				} elseif ( $gezahlt > 0 ) {
					$betrag = round( $betrag - $gezahlt, 2 );
				}
			}
			$out[] = array(
				'email'       => strtolower( sanitize_email( $g( 'email' ) ) ),
				'bezeichnung' => sanitize_text_field( $g( 'bezeichnung' ) ),
				'betrag'      => $betrag,
				'faellig'     => self::datum( $g( 'faellig' ) ),
				// «ja», «x», «bezahlt» ohne Datum zählt als bezahlt (heute).
				'bezahlt_am'  => $bez_am,
				'referenz'    => sanitize_text_field( $g( 'referenz' ) ),
			);
		}
		return $out;
	}

	/* ------------------------------------------------------------------ *
	 * Admin
	 * ------------------------------------------------------------------ */

	public static function admin_menu() {
		add_menu_page( 'Zahlungen', 'Zahlungen', self::CAP, 'hkl-zahlungen', array( __CLASS__, 'page' ), 'dashicons-money-alt', 27 );
	}

	public static function page() {
		global $wpdb;
		$t      = self::table();
		$filter = isset( $_GET['filter'] ) ? sanitize_key( $_GET['filter'] ) : 'offen'; // phpcs:ignore WordPress.Security.NonceVerification
		$where  = 'offen' === $filter ? 'WHERE bezahlt_am IS NULL' : ( 'bezahlt' === $filter ? 'WHERE bezahlt_am IS NOT NULL' : '' );
		$rows   = $wpdb->get_results( "SELECT * FROM {$t} {$where} ORDER BY bezahlt_am IS NULL DESC, faellig ASC, email ASC LIMIT 1000" ); // phpcs:ignore WordPress.DB
		$summe  = (float) $wpdb->get_var( "SELECT SUM(betrag) FROM {$t} WHERE bezahlt_am IS NULL" ); // phpcs:ignore WordPress.DB
		$basis  = admin_url( 'admin.php?page=hkl-zahlungen' );
		?>
		<div class="wrap">
			<h1>Zahlungen</h1>
			<?php if ( isset( $_GET['importiert'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
				<div class="notice notice-success"><p><?php echo (int) $_GET['importiert']; // phpcs:ignore WordPress.Security.NonceVerification ?> Posten importiert bzw. aktualisiert<?php echo ! empty( $_GET['fehler'] ) ? ', ' . (int) $_GET['fehler'] . ' Zeilen übersprungen (E-Mail, Bezeichnung oder Betrag fehlt)' : ''; // phpcs:ignore WordPress.Security.NonceVerification ?>.</p></div>
			<?php endif; ?>
			<p><strong>Offen total: <?php echo esc_html( self::chf( $summe ) ); ?></strong> ·
				<a href="<?php echo esc_url( add_query_arg( 'filter', 'offen', $basis ) ); ?>">Offene</a> |
				<a href="<?php echo esc_url( add_query_arg( 'filter', 'bezahlt', $basis ) ); ?>">Bezahlte</a> |
				<a href="<?php echo esc_url( add_query_arg( 'filter', 'alle', $basis ) ); ?>">Alle</a></p>
			<table class="widefat striped">
				<thead><tr><th>Mitglied</th><th>Bezeichnung</th><th>Betrag</th><th>Fällig</th><th>Status</th><th></th></tr></thead>
				<tbody>
				<?php if ( ! $rows ) : ?>
					<tr><td colspan="6">Keine Posten.</td></tr>
				<?php endif; ?>
				<?php foreach ( $rows as $r ) : $u = get_user_by( 'email', $r->email ); ?>
					<tr>
						<td><?php echo esc_html( $u ? $u->display_name : '' ); ?><br><small><?php echo esc_html( $r->email ); ?><?php echo $u ? '' : ' (kein Konto)'; ?></small></td>
						<td><?php echo esc_html( $r->bezeichnung ); ?><?php echo $r->referenz ? '<br><small>Ref. ' . esc_html( $r->referenz ) . '</small>' : ''; ?></td>
						<td><?php echo esc_html( self::chf( $r->betrag ) ); ?></td>
						<td><?php echo $r->faellig ? esc_html( wp_date( 'd.m.Y', strtotime( $r->faellig . ' 12:00' ) ) ) : '–'; ?></td>
						<td><?php echo $r->bezahlt_am ? '✅ bezahlt ' . esc_html( wp_date( 'd.m.Y', strtotime( $r->bezahlt_am . ' 12:00' ) ) ) : '⏳ offen'; ?></td>
						<td>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
								<input type="hidden" name="action" value="hkl_zahlung_aktion"><input type="hidden" name="id" value="<?php echo (int) $r->id; ?>">
								<?php wp_nonce_field( 'hkl_zahlung_' . $r->id ); ?>
								<?php if ( $r->bezahlt_am ) : ?>
									<button class="button" name="was" value="offen">Auf offen</button>
								<?php else : ?>
									<button class="button button-primary" name="was" value="bezahlt">Bezahlt</button>
								<?php endif; ?>
								<button class="button-link-delete" name="was" value="loeschen" onclick="return confirm('Posten löschen?')">Löschen</button>
							</form>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>

			<h2>Posten importieren</h2>
			<p><strong>Jahresbeiträge direkt aus «Finanzen»:</strong> Im Jahresblatt die Kopfzeile (Name, Nachname … E-mail) und alle Mitgliederzeilen markieren, kopieren und hier einfügen. Erkannt werden «E-mail», «Res Jahresbeitrag» und «Bezahlt» (Betrag: voll bezahlt = bezahlt, Teilzahlung = Restbetrag offen). Unten die Bezeichnung, z.B. «Jahresbeitrag 2027», und das Fälligkeitsdatum angeben. Andere Spalten werden ignoriert, Zeilen ohne E-Mail übersprungen.</p>
			<p><strong>Weitere Posten</strong> (z.B. Sammelbestellungen) mit den Spalten <em>E-Mail; Bezeichnung; Betrag; Fällig; Bezahlt; Referenz</em>. Ein Posten ist durch <em>E-Mail + Bezeichnung</em> eindeutig: Ein erneuter Import aktualisiert Betrag und Status, statt doppelte Einträge anzulegen.</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="hkl_zahlungen_import">
				<?php wp_nonce_field( 'hkl_zahlungen_import' ); ?>
				<textarea name="csv" rows="8" class="large-text code" placeholder="E-Mail;Bezeichnung;Betrag;Fällig;Bezahlt am;Referenz&#10;anna@example.ch;Jahresbeitrag 2027;120.00;31.01.2027;;000000000000000000000012345"></textarea>
				<p><label>Bezeichnung (für Zeilen ohne eigene Bezeichnung) <input type="text" name="std_bezeichnung" class="regular-text" value="<?php echo esc_attr( 'Jahresbeitrag ' . ( (int) current_time( 'Y' ) + ( (int) current_time( 'n' ) >= 11 ? 1 : 0 ) ) ); ?>"></label>
					&nbsp; <label>Fällig am <input type="date" name="std_faellig"></label></p>
				<?php submit_button( 'Importieren' ); ?>
			</form>

			<div id="qr"></div>
			<?php if ( isset( $_GET['qr'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
				<div class="notice <?php echo 'iban' === $_GET['qr'] ? 'notice-error' : 'notice-success'; // phpcs:ignore WordPress.Security.NonceVerification ?>"><p><?php echo 'iban' === $_GET['qr'] ? 'Gespeichert, aber die IBAN ist ungültig (Prüfziffer). Bitte kontrollieren.' : 'QR-Einstellungen gespeichert.'; // phpcs:ignore WordPress.Security.NonceVerification ?></p></div>
			<?php endif; ?>
			<?php echo HKL_QR::einstellungen_html(); // phpcs:ignore WordPress.Security.EscapeOutput ?>

			<h2>Zahlungshinweis für Mitglieder</h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="hkl_zahlungsinfo">
				<?php wp_nonce_field( 'hkl_zahlungsinfo' ); ?>
				<textarea name="info" rows="4" class="large-text"><?php echo esc_textarea( get_option( self::OPT_INFO, '' ) ); ?></textarea>
				<p class="description">Wird unter den offenen Beträgen angezeigt, z.B. IBAN, TWINT-Hinweis.</p>
				<?php submit_button( 'Speichern', 'secondary' ); ?>
			</form>
		</div>
		<?php
	}

	public static function handle_import() {
		global $wpdb;
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'Keine Berechtigung.' );
		}
		check_admin_referer( 'hkl_zahlungen_import' );
		$daten = self::parse( wp_unslash( isset( $_POST['csv'] ) ? $_POST['csv'] : '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$std_bez    = sanitize_text_field( wp_unslash( isset( $_POST['std_bezeichnung'] ) ? $_POST['std_bezeichnung'] : '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$std_faell  = self::datum( sanitize_text_field( wp_unslash( isset( $_POST['std_faellig'] ) ? $_POST['std_faellig'] : '' ) ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		foreach ( $daten as $i => $d ) {
			if ( '' === $d['bezeichnung'] && '' !== $std_bez ) {
				$daten[ $i ]['bezeichnung'] = $std_bez;
			}
			if ( ! $d['faellig'] && $std_faell ) {
				$daten[ $i ]['faellig'] = $std_faell;
			}
		}
		$t     = self::table();
		$ok    = 0;
		$fehl  = 0;
		foreach ( $daten as $d ) {
			if ( ! is_email( $d['email'] ) || '' === $d['bezeichnung'] || null === $d['betrag'] ) {
				$fehl++;
				continue;
			}
			$id   = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t} WHERE email = %s AND bezeichnung = %s", $d['email'], $d['bezeichnung'] ) ); // phpcs:ignore WordPress.DB
			$werte = array(
				'email'       => $d['email'],
				'bezeichnung' => $d['bezeichnung'],
				'betrag'      => $d['betrag'],
				'faellig'     => $d['faellig'],
				'bezahlt_am'  => $d['bezahlt_am'],
				'referenz'    => $d['referenz'],
				'updated_at'  => current_time( 'mysql' ),
			);
			if ( $id ) {
				$wpdb->update( $t, $werte, array( 'id' => (int) $id ) );
			} else {
				$wpdb->insert( $t, $werte );
			}
			$ok++;
		}
		wp_safe_redirect( admin_url( 'admin.php?page=hkl-zahlungen&importiert=' . $ok . '&fehler=' . $fehl ) );
		exit;
	}

	public static function handle_aktion() {
		global $wpdb;
		$id = isset( $_POST['id'] ) ? (int) $_POST['id'] : 0;
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'Keine Berechtigung.' );
		}
		check_admin_referer( 'hkl_zahlung_' . $id );
		$was = isset( $_POST['was'] ) ? sanitize_key( $_POST['was'] ) : '';
		$t   = self::table();
		if ( 'bezahlt' === $was ) {
			$wpdb->update( $t, array( 'bezahlt_am' => current_time( 'Y-m-d' ), 'updated_at' => current_time( 'mysql' ) ), array( 'id' => $id ) );
		} elseif ( 'offen' === $was ) {
			$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET bezahlt_am = NULL WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB
		} elseif ( 'loeschen' === $was ) {
			$wpdb->delete( $t, array( 'id' => $id ) );
		}
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=hkl-zahlungen' ) );
		exit;
	}

	public static function handle_info() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'Keine Berechtigung.' );
		}
		check_admin_referer( 'hkl_zahlungsinfo' );
		update_option( self::OPT_INFO, sanitize_textarea_field( wp_unslash( isset( $_POST['info'] ) ? $_POST['info'] : '' ) ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		wp_safe_redirect( admin_url( 'admin.php?page=hkl-zahlungen' ) );
		exit;
	}

	/* ------------------------------------------------------------------ *
	 * Ansicht für Mitglieder
	 * ------------------------------------------------------------------ */

	public static function offen_summe( $email ) {
		global $wpdb;
		$t = self::table();
		return (float) $wpdb->get_var( $wpdb->prepare( "SELECT SUM(betrag) FROM {$t} WHERE email = %s AND bezahlt_am IS NULL AND betrag > 0", strtolower( $email ) ) ); // phpcs:ignore WordPress.DB
	}

	public static function shortcode() {
		if ( ! HKL_Bereich::ist_mitglied() ) {
			return HKL_Bereich::login_hinweis();
		}
		global $wpdb;
		$t     = self::table();
		$email = strtolower( wp_get_current_user()->user_email );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE email = %s ORDER BY bezahlt_am IS NULL DESC, faellig DESC, id DESC", $email ) ); // phpcs:ignore WordPress.DB
		$offen = array_filter( $rows, function ( $r ) { return ! $r->bezahlt_am && (float) $r->betrag >= 0; } );
		$gut   = array_filter( $rows, function ( $r ) { return ! $r->bezahlt_am && (float) $r->betrag < 0; } );
		$bez   = array_filter( $rows, function ( $r ) { return (bool) $r->bezahlt_am; } );
		$summe = array_sum( wp_list_pluck( $offen, 'betrag' ) );

		$html  = '<style>.hkl-zahl{max-width:720px;color:#1f1f1f!important;background:#fff;border:1px solid #ddd;border-radius:10px;padding:18px 20px}.hkl-zahl *{position:static!important;float:none!important;color:inherit}.hkl-zahl table{width:100%;border-collapse:collapse;margin:8px 0 14px}.hkl-zahl th,.hkl-zahl td{text-align:left;padding:8px 6px;border-bottom:1px solid #eee;font-size:.95em}.hkl-zahl td.r,.hkl-zahl th.r{text-align:right;white-space:nowrap}.hkl-zahl .hkl-total{font-size:1.15em;font-weight:700;margin:4px 0 12px}.hkl-zahl .ok{background:#eef6ee;border:1px solid #b9dcb9;border-radius:6px;padding:10px 12px}.hkl-zahl .info{white-space:pre-line;background:#f6f8fa;border-radius:6px;padding:10px 12px;font-size:.92em}.hkl-zahl summary{cursor:pointer;font-weight:600;margin-top:14px}.hkl-zahl tr.qr td{border-bottom:1px solid #eee;padding-top:0}.hkl-zahl tr.qr summary{margin-top:0;font-weight:500;color:#1565c0!important;font-size:.9em}.hkl-zahl .hkl-qr-print{background:#1f1f1f!important;color:#fff!important;border:0;border-radius:6px;padding:6px 12px;cursor:pointer;font-size:.85em}.hkl-zahl small{color:#666!important}.hkl-zahl tr.tw td{border-bottom:1px solid #eee;padding-top:0}.hkl-zahl a.hkl-twint{display:inline-block;background:#000!important;color:#fff!important;font-weight:700;border-radius:6px;padding:6px 14px;text-decoration:none!important;margin:2px 8px 4px 0;font-size:.9em}.hkl-zahl td small{overflow-wrap:anywhere;word-break:break-all}@media(max-width:520px){.hkl-zahl{padding:12px 10px}.hkl-zahl th,.hkl-zahl td{padding:8px 3px;font-size:.86em}}</style>';
		$html .= '<div class="hkl-zahl">';
		$html .= HKL_Kasse::rhythmus_formular();
		if ( ! $offen ) {
			$html .= '<div class="ok">✅ Du hast keine offenen Beträge. Danke!</div>';
		} else {
			$html .= '<div class="hkl-total">Offen: ' . esc_html( self::chf( $summe ) ) . '</div>';
			$html .= '<table><thead><tr><th>Bezeichnung</th><th>Fällig</th><th class="r">Betrag</th></tr></thead><tbody>';
			foreach ( $offen as $r ) {
				$ueber = $r->faellig && $r->faellig < current_time( 'Y-m-d' );
				$html .= '<tr><td>' . esc_html( $r->bezeichnung ) . ( $r->notiz ? '<br><small>' . esc_html( $r->notiz ) . '</small>' : '' ) . ( $r->referenz ? '<br><small>Referenz ' . esc_html( $r->referenz ) . '</small>' : '' ) . '</td>';
				$html .= '<td>' . ( $r->faellig ? esc_html( wp_date( 'd.m.Y', strtotime( $r->faellig . ' 12:00' ) ) ) . ( $ueber ? ' <strong style="color:#c62828!important">überfällig</strong>' : '' ) : '–' ) . '</td>';
				$html .= '<td class="r">' . esc_html( self::chf( $r->betrag ) ) . '</td></tr>';
				if ( HKL_QR::twint() ) {
					$html .= '<tr class="tw"><td colspan="3"><a class="hkl-twint" data-hkl-start="' . (int) $r->id . '" href="' . esc_url( HKL_QR::twint_link( $r ) ) . '" target="_blank" rel="noopener">Mit TWINT bezahlen</a> <small>Betrag und Zahlungszweck sind schon ausgefüllt.</small></td></tr>';
				}
				$teil  = HKL_QR::zahlteil( $r, wp_get_current_user() );
				if ( $teil ) {
					$html .= '<tr class="qr"><td colspan="3"><details data-hkl-start="' . (int) $r->id . '"><summary>📱 QR-Rechnung anzeigen</summary>' . $teil . '<button type="button" class="hkl-qr-print">🖨 Drucken</button></details></td></tr>';
				}
			}
			$html .= '</tbody></table>';
			// Zahlung begonnen? (TWINT angetippt oder QR-Rechnung geöffnet) – dann passt ein Rhythmuswechsel die Rechnung nicht mehr an.
			$html .= '<script>(function(){var u=' . wp_json_encode( admin_url( 'admin-ajax.php' ) ) . ',n=' . wp_json_encode( wp_create_nonce( 'hkl_zahlung_start' ) ) . ';function m(id){try{var f=new FormData();f.append("action","hkl_zahlung_start");f.append("n",n);f.append("id",id);navigator.sendBeacon(u,f);}catch(e){}}document.querySelectorAll("a[data-hkl-start]").forEach(function(a){a.addEventListener("click",function(){m(a.dataset.hklStart);});});document.querySelectorAll("details[data-hkl-start]").forEach(function(d){d.addEventListener("toggle",function(){if(d.open)m(d.dataset.hklStart);});});})();</script>';
			if ( HKL_QR::bereit() ) {
				$html .= HKL_QR::assets() . '<p><small>Scanne den QR-Code in deiner Banking-App (Funktion «QR-Rechnung scannen»). Bei mehreren offenen Posten bitte jeden einzeln bezahlen, damit die Zahlung richtig zugeordnet wird.</small></p>';
			}
			$info  = (string) get_option( self::OPT_INFO, '' );
			if ( $info ) {
				$html .= '<div class="info">' . esc_html( $info ) . '</div>';
			}
		}
		if ( $gut ) {
			$html .= '<h4 style="margin:16px 0 4px">💚 Deine Gutschriften</h4><table><tbody>';
			foreach ( $gut as $r ) {
				$html .= '<tr><td>' . esc_html( $r->bezeichnung ) . ( $r->notiz ? '<br><small>' . esc_html( $r->notiz ) . '</small>' : '' ) . '</td><td class="r" style="color:#2e7d32!important;font-weight:700">' . esc_html( self::chf( abs( (float) $r->betrag ) ) ) . '</td></tr>';
			}
			$html .= '</tbody></table><p><small>Der Verein zahlt dir diesen Betrag aus oder verrechnet ihn mit einer nächsten Rechnung. Der Kassier meldet sich bei dir.</small></p>';
		}
		if ( $bez ) {
			$html .= '<details><summary>Bezahlt (' . count( $bez ) . ')</summary><table><tbody>';
			foreach ( $bez as $r ) {
				$html .= '<tr><td>' . esc_html( $r->bezeichnung ) . ( $r->notiz ? '<br><small>' . esc_html( $r->notiz ) . '</small>' : '' ) . '</td><td>✅ ' . esc_html( wp_date( 'd.m.Y', strtotime( $r->bezahlt_am . ' 12:00' ) ) ) . '</td><td class="r">' . ( (float) $r->betrag < 0 ? 'Gutschrift ' . esc_html( self::chf( abs( (float) $r->betrag ) ) ) : esc_html( self::chf( $r->betrag ) ) ) . '</td></tr>';
			}
			$html .= '</tbody></table></details>';
		}
		$html .= '<p><small>Stand gemäss Kasse. Zahlungen erscheinen als bezahlt, sobald der Vorstand den Eingang verbucht hat.</small></p>';
		return $html . '</div>';
	}
}
