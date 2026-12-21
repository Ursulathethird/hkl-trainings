<?php
/**
 * Trainingsforum: Vorschläge und Fragen zum Training, persönlicher Wissensstand pro Thema
 * und eine Übersicht für das Trainerteam (wer steht wo, welche Themen sind gefragt bzw. nötig).
 *
 * @package HKL_Trainings
 */

defined( 'ABSPATH' ) || exit;

class HKL_Forum {

	const OPT        = 'hkl_forum';
	const OPT_THEMEN = 'hkl_forum_themen';
	const META       = 'hkl_wissen';
	const META_ZIEL  = 'hkl_wissen_ziel';
	const META_NOTIZ = 'hkl_wissen_notiz';
	const META_DATUM = 'hkl_wissen_datum';

	public static function init() {
		add_shortcode( 'hkl_forum', array( __CLASS__, 'shortcode' ) );
		foreach ( array( 'beitrag', 'antwort', 'stimme', 'status', 'loeschen', 'wissen', 'thema' ) as $a ) {
			add_action( 'admin_post_hkl_forum_' . $a, array( __CLASS__, 'handle_' . $a ) );
		}
	}

	/** Trainerteam: Trainingsverwaltung (Vorstand) oder Administrator. */
	public static function trainer() {
		return current_user_can( HKL_Trainings::CAP_VERW ) || current_user_can( 'manage_options' );
	}

	/** Vorstand (Trainerteam, Kassier, Shop): darf Themen und Kapitel verwalten. */
	public static function vorstand() {
		return self::trainer() || ( class_exists( 'HKL_Compendium' ) && HKL_Compendium::darf() );
	}

	/** Waffen mit eigenem Wissensstand: Kürzel => [Name, Icon, Reiter]. */
	public static function waffen() {
		return array(
			'ls' => array( 'Langschwert', '⚔️', 'wissen' ),
			'lm' => array( 'Langes Messer', '🗡️', 'wissen_lm' ),
		);
	}

	private static function waffe( $w ) {
		return isset( self::waffen()[ $w ] ) ? $w : 'ls';
	}

	/** Kapitelbezeichnung inkl. Waffe, z. B. «Langes Messer · Häue». */
	private static function kap_label( $t ) {
		return self::waffen()[ $t['w'] ][0] . ' · ' . $t['g'];
	}

	/** Notiz-Feld pro Waffe. */
	private static function meta_notiz( $w ) {
		return 'ls' === $w ? self::META_NOTIZ : self::META_NOTIZ . '_' . $w;
	}

	/** Stufen der Selbsteinschätzung. */
	public static function stufen() {
		return array(
			0 => array( 'Noch nie gemacht', '#eceff1', '#455a64' ),
			1 => array( 'Kenne ich', '#ffe9a8', '#5d4300' ),
			2 => array( 'Klappt im Drill', '#b7e1b9', '#1b4d1e' ),
			3 => array( 'Klappt im Freifechten', '#2e7d32', '#ffffff' ),
		);
	}

	public static function stati() {
		return array(
			'offen'    => array( 'Offen', '#eceff1', '#37474f' ),
			'geplant'  => array( '📅 Geplant', '#e3f2fd', '#0d47a1' ),
			'erledigt' => array( '✅ Erledigt', '#e8f5e9', '#1b5e20' ),
		);
	}

	/* ------------------------------------------------------------------ *
	 * Themen
	 * ------------------------------------------------------------------ */

	/** Grundbestand an Themen, gegliedert in Gruppen. */
	public static function standard_themen() {
		$l = array(
			'Meisterhäue' => array( 'Zornhau', 'Krumphau', 'Zwerchhau', 'Schielhau', 'Scheitelhau' ),
			'Stücke und Handarbeit' => self::stuecke(),
		);
		$out = array();
		foreach ( $l as $g => $themen ) {
			foreach ( $themen as $t ) {
				$out[] = array( 'id' => sanitize_title( $t ), 't' => $t, 'g' => $g, 'w' => 'ls' );
			}
		}
		return $out;
	}

	/** Techniken ab Version 2.25. */
	private static function stuecke() {
		return array( 'Versetzen', 'Absetzen', 'Ansetzen', 'Duplieren', 'Mutieren', 'Hende drücken', 'Fühlen' );
	}

	public static function themen() {
		// Version 2.24: Themenliste einmalig auf die fünf Meisterhäue zurücksetzen.
		if ( ! get_option( 'hkl_forum_themen_v2' ) ) {
			delete_option( self::OPT_THEMEN );
			update_option( 'hkl_forum_themen_v2', '1', false );
		}
		$t = get_option( self::OPT_THEMEN, null );
		// Neue Techniken einmalig in eine bereits gespeicherte Liste aufnehmen (fehlende am Schluss des Kapitels).
		$nachtraege = array(
			'hkl_forum_themen_v3' => array( 'Versetzen', 'Absetzen', 'Ansetzen', 'Duplieren', 'Mutieren' ),
			'hkl_forum_themen_v4' => array( 'Hende drücken', 'Fühlen' ),
		);
		foreach ( $nachtraege as $flag => $neu ) {
			if ( get_option( $flag ) ) {
				continue;
			}
			if ( is_array( $t ) && $t ) {
				$ids = wp_list_pluck( $t, 'id' );
				foreach ( $neu as $x ) {
					if ( ! in_array( sanitize_title( $x ), $ids, true ) ) {
						$t = self::einfuegen( $t, array( 'id' => sanitize_title( $x ), 't' => $x, 'g' => 'Stücke und Handarbeit', 'w' => 'ls' ) );
					}
				}
				update_option( self::OPT_THEMEN, $t, false );
			}
			update_option( $flag, '1', false );
		}
		$t = is_array( $t ) && $t ? $t : self::standard_themen();
		foreach ( $t as &$x ) {
			$x['w'] = self::waffe( isset( $x['w'] ) ? $x['w'] : 'ls' );
		}
		unset( $x );
		return $t;
	}

	/** Themen einer Waffe. */
	public static function themen_waffe( $w ) {
		return array_values( array_filter( self::themen(), function ( $t ) use ( $w ) { return $t['w'] === $w; } ) );
	}


	/* ------------------------------------------------------------------ *
	 * Daten
	 * ------------------------------------------------------------------ */

	public static function beitraege() {
		$b = get_option( self::OPT, array() );
		return is_array( $b ) ? $b : array();
	}

	private static function speichern( $liste ) {
		update_option( self::OPT, array_values( $liste ), false );
	}

	/** Darf die aktuelle Person den Beitrag sehen? Private Fragen sehen nur Verfasser und Trainerteam. */
	private static function sichtbar( $b ) {
		return empty( $b['privat'] ) || (int) $b['u'] === get_current_user_id() || self::trainer();
	}

	private static function name( $uid ) {
		$u = get_userdata( (int) $uid );
		return $u ? $u->display_name : 'Ehemaliges Mitglied';
	}

	/** Anzeigename des Verfassers; anonyme Beiträge zeigen keinen Namen, auch nicht dem Trainerteam. */
	private static function autor( $e ) {
		if ( empty( $e['anon'] ) ) {
			return self::name( $e['u'] );
		}
		return (int) $e['u'] === get_current_user_id() ? 'Anonym (du)' : 'Anonym';
	}

	/** Mitglieder, die ihren Wissensstand erfasst haben. */
	private static function erfasste() {
		return get_users(
			array(
				'meta_key' => self::META_DATUM, // phpcs:ignore WordPress.DB.SlowDBQuery
				'orderby'  => 'display_name',
				'order'    => 'ASC',
				'fields'   => array( 'ID', 'display_name' ),
			)
		);
	}

	/* ------------------------------------------------------------------ *
	 * Formular-Verarbeitung
	 * ------------------------------------------------------------------ */

	private static function pruefen( $nonce ) {
		if ( ! HKL_Bereich::ist_mitglied() ) {
			wp_die( 'Keine Berechtigung.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( $nonce );
		return wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	}

	private static function zurueck( $msg, $tab = 'forum', $anker = '' ) {
		$url = wp_get_referer() ? wp_get_referer() : home_url( '/' );
		$url = remove_query_arg( array( 'hkl_msg', 'hkl_tab' ), strtok( $url, '#' ) );
		wp_safe_redirect( add_query_arg( array( 'hkl_msg' => $msg, 'hkl_tab' => $tab ), $url ) . '#' . ( $anker ? $anker : 'hkl-forum' ) );
		exit;
	}

	public static function handle_beitrag() {
		$p     = self::pruefen( 'hkl_forum' );
		$titel = isset( $p['titel'] ) ? sanitize_text_field( $p['titel'] ) : '';
		$text  = isset( $p['text'] ) ? sanitize_textarea_field( $p['text'] ) : '';
		if ( '' === $titel ) {
			self::zurueck( 'fo_fehlt' );
		}
		$typ    = isset( $p['typ'] ) && 'frage' === $p['typ'] ? 'frage' : 'vorschlag';
		$thema  = isset( $p['thema'] ) ? sanitize_title( $p['thema'] ) : '';
		$id     = 'f' . substr( md5( $titel . microtime() . wp_rand() ), 0, 10 );
		$liste  = self::beitraege();
		$liste[] = array(
			'id'       => $id,
			'typ'      => $typ,
			't'        => mb_substr( $titel, 0, 150 ),
			'x'        => mb_substr( $text, 0, 5000 ),
			'thema'    => in_array( $thema, wp_list_pluck( self::themen(), 'id' ), true ) ? $thema : '',
			'privat'   => 'frage' === $typ && ! empty( $p['privat'] ) ? 1 : 0,
			'anon'     => ! empty( $p['anon'] ) ? 1 : 0,
			'u'        => get_current_user_id(),
			'd'        => time(),
			'stimmen'  => 'vorschlag' === $typ ? array( get_current_user_id() ) : array(),
			'status'   => 'offen',
			'antworten' => array(),
		);
		self::speichern( $liste );
		self::zurueck( 'fo_neu', 'forum', 'hkl-f-' . $id );
	}

	public static function handle_antwort() {
		$p    = self::pruefen( 'hkl_forum' );
		$id   = isset( $p['id'] ) ? sanitize_key( $p['id'] ) : '';
		$text = isset( $p['text'] ) ? sanitize_textarea_field( $p['text'] ) : '';
		if ( '' === trim( $text ) ) {
			self::zurueck( 'fo_fehlt', 'forum', 'hkl-f-' . $id );
		}
		$liste = self::beitraege();
		foreach ( $liste as &$b ) {
			if ( $b['id'] === $id && self::sichtbar( $b ) ) {
				$b['antworten'][] = array(
					'id' => 'a' . substr( md5( $text . microtime() ), 0, 8 ),
					'x'  => mb_substr( $text, 0, 5000 ),
					'u'  => get_current_user_id(),
					'anon' => ! empty( $p['anon'] ) ? 1 : 0,
					'd'  => time(),
				);
			}
		}
		unset( $b );
		self::speichern( $liste );
		self::zurueck( 'fo_antwort', 'forum', 'hkl-f-' . $id );
	}

	public static function handle_stimme() {
		$p     = self::pruefen( 'hkl_forum' );
		$id    = isset( $p['id'] ) ? sanitize_key( $p['id'] ) : '';
		$uid   = get_current_user_id();
		$liste = self::beitraege();
		foreach ( $liste as &$b ) {
			if ( $b['id'] === $id && self::sichtbar( $b ) ) {
				$st           = array_map( 'intval', (array) $b['stimmen'] );
				$b['stimmen'] = in_array( $uid, $st, true ) ? array_values( array_diff( $st, array( $uid ) ) ) : array_merge( $st, array( $uid ) );
			}
		}
		unset( $b );
		self::speichern( $liste );
		self::zurueck( '', 'forum', 'hkl-f-' . $id );
	}

	public static function handle_status() {
		$p = self::pruefen( 'hkl_forum' );
		if ( ! self::trainer() ) {
			wp_die( 'Keine Berechtigung.', '', array( 'response' => 403 ) );
		}
		$id     = isset( $p['id'] ) ? sanitize_key( $p['id'] ) : '';
		$status = isset( $p['status'] ) ? sanitize_key( $p['status'] ) : '';
		if ( isset( self::stati()[ $status ] ) ) {
			$liste = self::beitraege();
			foreach ( $liste as &$b ) {
				if ( $b['id'] === $id ) {
					$b['status'] = $status;
				}
			}
			unset( $b );
			self::speichern( $liste );
		}
		self::zurueck( 'fo_status', 'forum', 'hkl-f-' . $id );
	}

	/** Löscht einen Beitrag oder (mit aid) eine Antwort. Erlaubt für Verfasser und Trainerteam. */
	public static function handle_loeschen() {
		$p     = self::pruefen( 'hkl_forum' );
		$id    = isset( $p['id'] ) ? sanitize_key( $p['id'] ) : '';
		$aid   = isset( $p['aid'] ) ? sanitize_key( $p['aid'] ) : '';
		$uid   = get_current_user_id();
		$liste = self::beitraege();
		$trainer = self::trainer();
		foreach ( $liste as $i => $b ) {
			if ( $b['id'] !== $id ) {
				continue;
			}
			if ( $aid ) {
				$liste[ $i ]['antworten'] = array_values(
					array_filter(
						(array) $b['antworten'],
						function ( $a ) use ( $aid, $uid, $trainer ) {
							return ! ( $a['id'] === $aid && ( (int) $a['u'] === $uid || $trainer ) );
						}
					)
				);
			} elseif ( (int) $b['u'] === $uid || $trainer ) {
				unset( $liste[ $i ] );
			}
		}
		self::speichern( $liste );
		self::zurueck( 'fo_weg', 'forum', $aid ? 'hkl-f-' . $id : '' );
	}

	public static function handle_wissen() {
		$p     = self::pruefen( 'hkl_forum_wissen' );
		$uid   = get_current_user_id();
		$w     = self::waffe( isset( $p['w'] ) ? sanitize_key( $p['w'] ) : 'ls' );
		$stand = (array) get_user_meta( $uid, self::META, true );
		$ziel  = (array) get_user_meta( $uid, self::META_ZIEL, true );
		foreach ( self::themen_waffe( $w ) as $t ) {
			unset( $stand[ $t['id'] ] );
			$ziel = array_diff( $ziel, array( $t['id'] ) );
			if ( isset( $p['stand'][ $t['id'] ] ) && '' !== $p['stand'][ $t['id'] ] ) {
				$v = (int) $p['stand'][ $t['id'] ];
				if ( isset( self::stufen()[ $v ] ) ) {
					$stand[ $t['id'] ] = $v;
				}
			}
			if ( ! empty( $p['ziel'][ $t['id'] ] ) ) {
				$ziel[] = $t['id'];
			}
		}
		update_user_meta( $uid, self::META, $stand );
		update_user_meta( $uid, self::META_ZIEL, array_values( $ziel ) );
		update_user_meta( $uid, self::meta_notiz( $w ), isset( $p['notiz'] ) ? mb_substr( sanitize_textarea_field( $p['notiz'] ), 0, 3000 ) : '' );
		update_user_meta( $uid, self::META_DATUM, time() );
		self::zurueck( 'fo_wissen', self::waffen()[ $w ][2] );
	}

	/** Einzelnes Thema oder Kapitel hinzufügen, umbenennen, verschieben oder löschen (Vorstand). */
	public static function handle_thema() {
		$p = self::pruefen( 'hkl_forum_themen' );
		if ( ! self::vorstand() ) {
			wp_die( 'Keine Berechtigung.', '', array( 'response' => 403 ) );
		}
		$liste = self::themen();
		$modus = ! empty( $p['loeschen'] ) ? 'loeschen' : ( isset( $p['modus'] ) ? sanitize_key( $p['modus'] ) : '' );
		$id    = isset( $p['id'] ) ? sanitize_key( $p['id'] ) : '';
		$t     = isset( $p['t'] ) ? sanitize_text_field( $p['t'] ) : '';
		$g     = isset( $p['g'] ) ? sanitize_text_field( $p['g'] ) : '';
		$w     = self::waffe( isset( $p['w'] ) ? sanitize_key( $p['w'] ) : 'ls' );
		$tab   = self::waffen()[ $w ][2];
		$anker = 'hkl-fo-tab-' . $tab;
		$msg   = 'fo_themen';

		if ( 'loeschen' === $modus ) {
			$liste = array_values( array_filter( $liste, function ( $x ) use ( $id ) { return $x['id'] !== $id; } ) );
			if ( ! $liste ) {
				self::zurueck( 'fo_letztes', $tab, $anker );
			}
			$msg = 'fo_thema_weg';
		} elseif ( 'kapitel' === $modus ) {
			$alt = isset( $p['alt'] ) ? sanitize_text_field( $p['alt'] ) : '';
			if ( '' === $g ) {
				self::zurueck( 'fo_fehlt', $tab, $anker );
			}
			foreach ( $liste as &$x ) {
				if ( $x['g'] === $alt && $x['w'] === $w ) {
					$x['g'] = $g;
				}
			}
			unset( $x );
		} elseif ( 'speichern' === $modus ) {
			if ( '' === $t || '' === $g ) {
				self::zurueck( 'fo_fehlt', $tab, $anker );
			}
			foreach ( $liste as $i => $x ) {
				if ( $x['id'] === $id ) {
					$wechsel = $x['g'] !== $g;
					$liste[ $i ]['t'] = $t;
					$liste[ $i ]['g'] = $g;
					if ( $wechsel ) {
						// Ans Ende des neuen Kapitels verschieben.
						$neu = $liste[ $i ];
						unset( $liste[ $i ] );
						$liste = self::einfuegen( array_values( $liste ), $neu );
					}
					break;
				}
			}
			$anker = 'hkl-fo-l-' . $id;
		} elseif ( 'neu' === $modus ) {
			if ( '' === $t || '' === $g ) {
				self::zurueck( 'fo_fehlt', $tab, $anker );
			}
			$ids  = wp_list_pluck( $liste, 'id' );
			$base = sanitize_title( $t );
			$base = '' !== $base ? $base : 'thema';
			$nid  = $base;
			for ( $n = 2; in_array( $nid, $ids, true ); $n++ ) {
				$nid = $base . '-' . $n;
			}
			$liste = self::einfuegen( $liste, array( 'id' => $nid, 't' => $t, 'g' => $g, 'w' => $w ) );
			$anker = 'hkl-fo-l-' . $nid;
			$msg   = 'fo_thema_neu';
		}
		update_option( self::OPT_THEMEN, array_values( $liste ), false );
		self::zurueck( $msg, $tab, $anker );
	}

	/** Fügt ein Thema am Ende seines Kapitels ein (neues Kapitel: ganz am Schluss). */
	private static function einfuegen( $liste, $neu ) {
		$pos = null;
		foreach ( $liste as $i => $x ) {
			if ( $x['g'] === $neu['g'] && ( isset( $x['w'] ) ? $x['w'] : 'ls' ) === ( isset( $neu['w'] ) ? $neu['w'] : 'ls' ) ) {
				$pos = $i + 1;
			}
		}
		if ( null === $pos ) {
			$liste[] = $neu;
			return $liste;
		}
		array_splice( $liste, $pos, 0, array( $neu ) );
		return $liste;
	}

	/* ------------------------------------------------------------------ *
	 * Darstellung
	 * ------------------------------------------------------------------ */

	private static function form_start( $action, $nonce = 'hkl_forum', $klasse = '' ) {
		return '<form method="post" class="' . esc_attr( $klasse ) . '" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="hkl_forum_' . esc_attr( $action ) . '">' . wp_nonce_field( $nonce, '_wpnonce', true, false );
	}

	/** Leeres Formular für die Themenverwaltung; die Felder stehen per form-Attribut im Wissensstand-Formular. */
	private static function thema_form( $fid, $modus, $w ) {
		return '<form id="' . esc_attr( $fid ) . '" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" hidden><input type="hidden" name="action" value="hkl_forum_thema"><input type="hidden" name="modus" value="' . esc_attr( $modus ) . '"><input type="hidden" name="w" value="' . esc_attr( $w ) . '">' . wp_nonce_field( 'hkl_forum_themen', '_wpnonce', false, false );
	}

	private static function datum( $ts ) {
		return esc_html( wp_date( 'j.n.Y', (int) $ts ) );
	}

	private static function text( $x ) {
		return nl2br( esc_html( $x ) );
	}

	private static function badge( $text, $bg, $fg ) {
		return '<span class="bdg" style="background:' . esc_attr( $bg ) . ';color:' . esc_attr( $fg ) . '">' . esc_html( $text ) . '</span>';
	}

	/** Passender Compendium-Eintrag (gleicher Name, Klammerzusätze ignoriert) inkl. Link, oder null. */
	private static function compendium_eintrag( $titel ) {
		static $index = null;
		if ( null === $index ) {
			$index = array();
			$url   = class_exists( 'HKL_Compendium' ) ? ( method_exists( 'HKL_Compendium', 'url' ) ? HKL_Compendium::url() : HKL_Bereich::seite_url( 'compendium' ) ) : '';
			if ( $url ) {
				foreach ( HKL_Compendium::eintraege() as $e ) {
					$e['url'] = $url . '#hkl-c-' . $e['id'];
					foreach ( self::schluessel( $e['b'] ) as $k ) {
						if ( ! isset( $index[ $k ] ) ) {
							$index[ $k ] = $e;
						}
					}
				}
			}
		}
		$suche = self::schluessel( $titel );
		foreach ( $suche as $k ) {
			if ( isset( $index[ $k ] ) ) {
				return $index[ $k ];
			}
		}
		// Ähnliche Begriffe: Teilwörter (z. B. «Zornhau-Varianten» → Zornhau) oder kleine Schreibunterschiede
		// (z. B. «Hände drücken» → Hende drücken). Der beste Treffer gewinnt.
		$best  = null;
		$punkte = 0;
		foreach ( $index as $k => $e ) {
			foreach ( $suche as $q ) {
				$p = self::aehnlichkeit( $q, $k );
				if ( $p > $punkte ) {
					$punkte = $p;
					$best   = $e;
				}
			}
		}
		return $punkte >= 70 ? $best : null;
	}

	/** Ähnlichkeit zweier Begriffe von 0 bis 100. */
	private static function aehnlichkeit( $a, $b ) {
		$a = self::normal( $a );
		$b = self::normal( $b );
		if ( '' === $a || '' === $b ) {
			return 0;
		}
		// Ganzer Begriff steckt im anderen (mind. 4 Zeichen).
		if ( min( strlen( $a ), strlen( $b ) ) >= 4 && ( false !== strpos( $a, $b ) || false !== strpos( $b, $a ) ) ) {
			return 90 - abs( strlen( $a ) - strlen( $b ) ) / 2;
		}
		// Einzelne Wörter (mind. 5 Zeichen), die gleich oder fast gleich sind.
		// Allgemeine Wörter wie «Schwert» zählen nicht, sonst passt «Winden am Schwert» zu «Ringen am Schwert».
		$allg = array( 'schwert', 'schwerts', 'schwertes', 'messer', 'messers', 'langes', 'lange', 'langen', 'kurze', 'kurzen', 'oben', 'unten', 'gegen', 'aller', 'alles' );
		$nimm = function ( $t ) use ( $allg ) {
			return array_filter( explode( ' ', $t ), function ( $x ) use ( $allg ) { return strlen( $x ) >= 5 && ! in_array( $x, $allg, true ); } );
		};
		$wort = 0;
		foreach ( $nimm( $a ) as $x ) {
			foreach ( $nimm( $b ) as $y ) {
				similar_text( $x, $y, $pz );
				if ( $x === $y || $pz >= 85 ) {
					$wort += $x === $y ? 75 : 70;
				}
			}
		}
		$wort = $wort ? min( 89, $wort ) : 0;
		$ra = implode( ' ', array_diff( explode( ' ', $a ), $allg, array( 'am', 'an', 'im', 'in', 'mit', 'und', 'der', 'die', 'das', 'vom', 'zum' ) ) );
		$rb = implode( ' ', array_diff( explode( ' ', $b ), $allg, array( 'am', 'an', 'im', 'in', 'mit', 'und', 'der', 'die', 'das', 'vom', 'zum' ) ) );
		similar_text( $ra, $rb, $ganz );
		return max( $wort, $ganz >= 82 ? (int) $ganz : 0 );
	}

	/** Klein, ohne Umlaute/Akzente, nur Buchstaben und Leerzeichen. */
	private static function normal( $x ) {
		$x = strtr( mb_strtolower( $x ), array( 'ä' => 'a', 'ö' => 'o', 'ü' => 'u', 'ß' => 'ss' ) );
		$x = remove_accents( $x );
		return trim( preg_replace( '/\s+/', ' ', preg_replace( '/[^a-z ]+/', ' ', $x ) ) );
	}

	/** Vergleichsschlüssel: ganzer Name ohne Klammern sowie der Inhalt der Klammern, klein geschrieben. */
	private static function schluessel( $text ) {
		$k = array( trim( mb_strtolower( preg_replace( '/\s*\(.*?\)\s*/u', ' ', $text ) ) ) );
		if ( preg_match_all( '/\((.*?)\)/u', $text, $m ) ) {
			foreach ( $m[1] as $x ) {
				$k[] = trim( mb_strtolower( $x ) );
			}
		}
		return array_filter( $k );
	}

	/** 📖-Knopf: öffnet die Erklärung aus dem Compendium in einem kleinen Fenster auf derselben Seite. */
	private static function comp_knopf( $titel ) {
		$e = self::compendium_eintrag( $titel );
		if ( ! $e ) {
			return '';
		}
		return ' <button type="button" class="comp" data-b="' . esc_attr( $e['b'] ) . '" data-k="' . esc_attr( $e['k'] ) . '" data-e="' . esc_attr( $e['e'] ) . '" data-url="' . esc_url( $e['url'] ) . '"'
			. ( ! empty( $e['bild'] ) ? ' data-bild="' . esc_url( $e['bild'] ) . '"' : '' ) . ( ! empty( $e['link'] ) ? ' data-link="' . esc_url( $e['link'] ) . '"' : '' )
			. ' title="Im Compendium nachschlagen" aria-label="' . esc_attr( $titel ) . ' im Compendium nachschlagen">📖</button>';
	}

	private static function thema_name( $id ) {
		foreach ( self::themen() as $t ) {
			if ( $t['id'] === $id ) {
				return $t['t'];
			}
		}
		return '';
	}

	/** Auswahlliste der Themen, gruppiert. */
	private static function themen_select( $name, $id ) {
		$h      = '<select name="' . esc_attr( $name ) . '" id="' . esc_attr( $id ) . '"><option value="">– kein bestimmtes Thema –</option>';
		$gruppe = null;
		foreach ( self::themen() as $t ) {
			if ( self::kap_label( $t ) !== $gruppe ) {
				$h     .= ( null !== $gruppe ? '</optgroup>' : '' ) . '<optgroup label="' . esc_attr( self::kap_label( $t ) ) . '">';
				$gruppe = self::kap_label( $t );
			}
			$h .= '<option value="' . esc_attr( $t['id'] ) . '">' . esc_html( $t['t'] ) . '</option>';
		}
		return $h . ( null !== $gruppe ? '</optgroup>' : '' ) . '</select>';
	}

	private static function karte( $b ) {
		$uid     = get_current_user_id();
		$trainer = self::trainer();
		$stati   = self::stati();
		$status  = isset( $stati[ $b['status'] ] ) ? $b['status'] : 'offen';
		$st      = array_map( 'intval', (array) $b['stimmen'] );
		$hat     = in_array( $uid, $st, true );
		$eigen   = (int) $b['u'] === $uid;

		$h  = '<article class="karte' . ( 'erledigt' === $status ? ' erl' : '' ) . '" id="hkl-f-' . esc_attr( $b['id'] ) . '" data-typ="' . esc_attr( $b['typ'] ) . '" data-status="' . esc_attr( $status ) . '">';
		$h .= '<div class="k-kopf">';
		$h .= self::badge( 'frage' === $b['typ'] ? '❓ Frage' : '💡 Vorschlag', 'frage' === $b['typ'] ? '#f3e5f5' : '#fff8e1', 'frage' === $b['typ'] ? '#6a1b9a' : '#6d4c00' );
		if ( 'offen' !== $status ) {
			$h .= self::badge( $stati[ $status ][0], $stati[ $status ][1], $stati[ $status ][2] );
		}
		if ( ! empty( $b['privat'] ) ) {
			$h .= self::badge( '🔒 nur Trainerteam', '#fce4ec', '#880e4f' );
		}
		if ( ! empty( $b['thema'] ) && self::thema_name( $b['thema'] ) ) {
			$h .= self::badge( '🎯 ' . self::thema_name( $b['thema'] ), '#e8eaf6', '#283593' ) . self::comp_knopf( self::thema_name( $b['thema'] ) );
		}
		$h .= '</div>';
		$h .= '<h4>' . esc_html( $b['t'] ) . '</h4>';
		$h .= '<div class="meta">' . esc_html( self::autor( $b ) ) . ' · ' . self::datum( $b['d'] ) . '</div>';
		if ( '' !== $b['x'] ) {
			$h .= '<div class="txt">' . self::text( $b['x'] ) . '</div>';
		}

		$h .= '<div class="aktionen">';
		$h .= self::form_start( 'stimme', 'hkl_forum', 'inl' ) . '<input type="hidden" name="id" value="' . esc_attr( $b['id'] ) . '"><button class="stimme' . ( $hat ? ' an' : '' ) . '" title="' . ( $hat ? 'Stimme zurücknehmen' : ( 'frage' === $b['typ'] ? 'Diese Frage habe ich auch' : 'Das möchte ich auch' ) ) . '">👍 ' . ( 'frage' === $b['typ'] ? 'Frage ich mich auch' : 'Will ich auch' ) . ' <b>' . count( $st ) . '</b></button></form>';
		if ( $trainer ) {
			$h .= self::form_start( 'status', 'hkl_forum', 'inl' ) . '<input type="hidden" name="id" value="' . esc_attr( $b['id'] ) . '"><select name="status" aria-label="Status" onchange="this.form.submit()">';
			foreach ( $stati as $k => $s ) {
				$h .= '<option value="' . esc_attr( $k ) . '"' . selected( $k, $status, false ) . '>' . esc_html( wp_strip_all_tags( $s[0] ) ) . '</option>';
			}
			$h .= '</select><noscript><button>OK</button></noscript></form>';
		}
		if ( $eigen || $trainer ) {
			$h .= self::form_start( 'loeschen', 'hkl_forum', 'inl' ) . '<input type="hidden" name="id" value="' . esc_attr( $b['id'] ) . '"><button class="weg" onclick="return confirm(\'Beitrag «' . esc_js( $b['t'] ) . '» löschen?\')">🗑</button></form>';
		}
		$h .= '</div>';

		$antw = (array) $b['antworten'];
		$h   .= '<div class="antw">';
		foreach ( $antw as $a ) {
			$vom_trainer = empty( $a['anon'] ) && user_can( (int) $a['u'], HKL_Trainings::CAP_VERW );
			$h          .= '<div class="a' . ( $vom_trainer ? ' tr' : '' ) . '"><div class="meta">' . esc_html( self::autor( $a ) ) . ( $vom_trainer ? ' <span class="trn">Trainerteam</span>' : '' ) . ' · ' . self::datum( $a['d'] );
			if ( (int) $a['u'] === $uid || $trainer ) {
				$h .= self::form_start( 'loeschen', 'hkl_forum', 'inl' ) . '<input type="hidden" name="id" value="' . esc_attr( $b['id'] ) . '"><input type="hidden" name="aid" value="' . esc_attr( $a['id'] ) . '"><button class="weg klein" title="Antwort löschen" onclick="return confirm(\'Antwort löschen?\')">🗑</button></form>';
			}
			$h .= '</div>' . self::text( $a['x'] ) . '</div>';
		}
		$h .= '<details class="antworten"><summary>💬 ' . ( $antw ? 'Antworten (' . count( $antw ) . ')' : 'Antworten' ) . '</summary>' . self::form_start( 'antwort' ) . '<input type="hidden" name="id" value="' . esc_attr( $b['id'] ) . '"><textarea name="text" required aria-label="Antwort" placeholder="Deine Antwort …"></textarea><div class="knopf"><button class="gruen">Antwort senden</button><label class="chk"><input type="checkbox" name="anon" value="1"> 🕶️ Anonym antworten</label></div></form></details>';
		$h .= '</div></article>';
		return $h;
	}

	private static function tab_forum() {
		$alle = array_values( array_filter( self::beitraege(), array( __CLASS__, 'sichtbar' ) ) );
		usort(
			$alle,
			function ( $a, $b ) {
				$ea = 'erledigt' === $a['status'] ? 1 : 0;
				$eb = 'erledigt' === $b['status'] ? 1 : 0;
				if ( $ea !== $eb ) {
					return $ea - $eb;
				}
				$sa = count( (array) $a['stimmen'] );
				$sb = count( (array) $b['stimmen'] );
				return $sa !== $sb ? $sb - $sa : $b['d'] - $a['d'];
			}
		);
		$h  = '<details class="neu"' . ( $alle ? '' : ' open' ) . '><summary>➕ Neuer Vorschlag oder neue Frage</summary>' . self::form_start( 'beitrag', 'hkl_forum', 'ff' );
		$h .= '<div class="typwahl" role="radiogroup" aria-label="Art"><label><input type="radio" name="typ" value="vorschlag" checked> 💡 Vorschlag fürs Training</label><label><input type="radio" name="typ" value="frage"> ❓ Frage</label></div>';
		$h .= '<label for="hkl-fo-t">Titel</label><input id="hkl-fo-t" name="titel" required maxlength="150" placeholder="z. B. Mehr Zwerchhau-Drills oder Wann nutze ich Abnehmen?">';
		$h .= '<label for="hkl-fo-x">Beschreibung <small>optional</small></label><textarea id="hkl-fo-x" name="text" placeholder="Worum geht es genau? Was möchtest du üben oder verstehen?"></textarea>';
		$h .= '<label for="hkl-fo-th">Thema <small>optional, hilft dem Trainerteam bei der Planung</small></label>' . self::themen_select( 'thema', 'hkl-fo-th' );
		$h .= '<label class="chk nur-frage"><input type="checkbox" name="privat" value="1"> 🔒 Nur das Trainerteam darf diese Frage sehen</label>';
		$h .= '<label class="chk"><input type="checkbox" name="anon" value="1"> 🕶️ Anonym veröffentlichen <small>(dein Name wird niemandem angezeigt, auch nicht dem Trainerteam)</small></label>';
		$h .= '<div class="knopf"><button class="gruen">Veröffentlichen</button></div></form></details>';

		$nv = count( array_filter( $alle, function ( $b ) { return 'vorschlag' === $b['typ']; } ) );
		$h .= '<div class="chips" role="group" aria-label="Filter"><button type="button" class="an" data-f="">Alle (' . count( $alle ) . ')</button><button type="button" data-f="vorschlag">💡 Vorschläge (' . $nv . ')</button><button type="button" data-f="frage">❓ Fragen (' . ( count( $alle ) - $nv ) . ')</button><button type="button" data-f="offen">Noch offen</button></div>';
		if ( ! $alle ) {
			return $h . '<p class="leer">Noch keine Beiträge. Schreib den ersten Vorschlag!</p>';
		}
		$h .= '<div class="liste">';
		foreach ( $alle as $b ) {
			$h .= self::karte( $b );
		}
		return $h . '</div><p class="leer" id="hkl-fo-leer" hidden>Keine Beiträge in dieser Auswahl.</p>';
	}

	private static function tab_wissen( $w ) {
		$wn    = self::waffen()[ $w ][0];
		$uid   = get_current_user_id();
		$stand = (array) get_user_meta( $uid, self::META, true );
		$ziel  = (array) get_user_meta( $uid, self::META_ZIEL, true );
		$datum = (int) get_user_meta( $uid, self::META_DATUM, true );
		$stufen = self::stufen();

		$h  = '<div class="einl">Schätze ein, wie sicher du dich in den einzelnen Themen zum <strong>' . esc_html( $wn ) . '</strong> fühlst, und markiere mit ⭐, was du als Nächstes lernen möchtest. So kann das Trainerteam die Trainings besser auf euch abstimmen. <strong>Nur du und das Trainerteam sehen deine Angaben.</strong>';
		$h .= $datum ? '<br><small>Zuletzt gespeichert am ' . self::datum( $datum ) . '. Passe es an, wann immer du Fortschritte machst.</small>' : '';
		$h .= '</div><div class="legende">';
		foreach ( $stufen as $s ) {
			$h .= '<span><i style="background:' . esc_attr( $s[1] ) . '"></i>' . esc_html( $s[0] ) . '</span>';
		}
		$h .= '<span>⭐ möchte ich lernen</span></div>';
		$vs     = self::vorstand();
		$extra  = '';
		$kapitel = array_values( array_unique( wp_list_pluck( self::themen_waffe( $w ), 'g' ) ) );
		if ( $vs ) {
			$h .= '<p class="hilfe">✏️ Als Vorstand kannst du hier Themen und Kapitel hinzufügen, umbenennen und löschen. Umbenennen behält die bisherigen Einschätzungen der Mitglieder.</p>';
			$extra .= '<datalist id="hkl-fo-kap-' . $w . '">';
			foreach ( $kapitel as $k ) {
				$extra .= '<option value="' . esc_attr( $k ) . '">';
			}
			$extra .= '</datalist>';
		}
		$h .= self::form_start( 'wissen', 'hkl_forum_wissen', 'wf' ) . '<input type="hidden" name="w" value="' . esc_attr( $w ) . '">';
		$gruppe = null;
		$themen = self::themen_waffe( $w );
		if ( ! $themen ) {
			$h .= '<p class="leer">Für ' . esc_html( $wn ) . ' sind noch keine Themen erfasst.' . ( $vs ? ' Lege unten mit «➕ Neues Kapitel» das erste an.' : '' ) . '</p>';
		}
		foreach ( $themen as $i => $t ) {
			if ( $t['g'] !== $gruppe ) {
				$h     .= ( null !== $gruppe ? '</div>' : '' ) . '<h3>' . esc_html( $t['g'] );
				if ( $vs ) {
					$fid    = 'hkl-fo-k-' . $w . md5( $t['g'] );
					$extra .= self::thema_form( $fid, 'kapitel', $w ) . '<input type="hidden" name="alt" value="' . esc_attr( $t['g'] ) . '"></form>';
					$h     .= ' <details class="vs-ed"><summary title="Kapitel umbenennen">✏️</summary><div class="vs-box"><label>Kapitel umbenennen<input name="g" form="' . $fid . '" value="' . esc_attr( $t['g'] ) . '" required></label><div class="knopf"><button class="gruen" form="' . $fid . '">💾 Speichern</button></div></div></details>';
				}
				$h     .= '</h3><div class="gr">';
				$gruppe = $t['g'];
			}
			$v  = isset( $stand[ $t['id'] ] ) ? (int) $stand[ $t['id'] ] : null;
			$h .= '<div class="zeile" role="group" aria-labelledby="hkl-fo-l-' . esc_attr( $t['id'] ) . '"><div class="th" id="hkl-fo-l-' . esc_attr( $t['id'] ) . '">' . esc_html( $t['t'] ) . self::comp_knopf( $t['t'] ) . '</div><div class="stufen">';
			foreach ( $stufen as $n => $s ) {
				$h .= '<label style="--bg:' . esc_attr( $s[1] ) . ';--fg:' . esc_attr( $s[2] ) . '"><input type="radio" name="stand[' . esc_attr( $t['id'] ) . ']" value="' . (int) $n . '"' . checked( $v, $n, false ) . '><span>' . esc_html( $s[0] ) . '</span></label>';
			}
			$h .= '</div><label class="stern" title="Möchte ich lernen"><input type="checkbox" name="ziel[' . esc_attr( $t['id'] ) . ']" value="1"' . checked( in_array( $t['id'], $ziel, true ), true, false ) . '><span>⭐</span></label>';
			if ( $vs ) {
				$fid    = 'hkl-fo-t-' . $t['id'];
				$extra .= self::thema_form( $fid, 'speichern', $w ) . '<input type="hidden" name="id" value="' . esc_attr( $t['id'] ) . '"></form>';
				$h     .= '<details class="vs-ed"><summary title="Thema bearbeiten">✏️</summary><div class="vs-box"><label>Thema<input name="t" form="' . $fid . '" value="' . esc_attr( $t['t'] ) . '" required></label><label>Kapitel<input name="g" form="' . $fid . '" list="hkl-fo-kap-' . $w . '" value="' . esc_attr( $t['g'] ) . '" required></label><div class="knopf"><button class="gruen" form="' . $fid . '">💾 Speichern</button><button class="rot" form="' . $fid . '" name="loeschen" value="1" formnovalidate onclick="return confirm(\'Thema «' . esc_js( $t['t'] ) . '» löschen? Die Einschätzungen dazu werden nicht mehr angezeigt.\')">🗑 Löschen</button></div></div></details>';
			}
			$h .= '</div>';
			$letztes = ! isset( $themen[ $i + 1 ] ) || $themen[ $i + 1 ]['g'] !== $t['g'];
			if ( $vs && $letztes ) {
				$fid    = 'hkl-fo-n-' . $w . md5( $t['g'] );
				$extra .= self::thema_form( $fid, 'neu', $w ) . '<input type="hidden" name="g" value="' . esc_attr( $t['g'] ) . '"></form>';
				$h     .= '<details class="vs-neu"><summary>➕ Thema zu «' . esc_html( $t['g'] ) . '» hinzufügen</summary><div class="vs-box"><label>Neues Thema<input name="t" form="' . $fid . '" required placeholder="z. B. Absetzen"></label><div class="knopf"><button class="gruen" form="' . $fid . '">➕ Hinzufügen</button></div></div></details>';
			}
		}
		$h .= ( null !== $gruppe ? '</div>' : '' );
		if ( $vs ) {
			$extra .= self::thema_form( 'hkl-fo-kap-neu-' . $w, 'neu', $w ) . '</form>';
			$h     .= '<details class="vs-neu kap"><summary>➕ Neues Kapitel</summary><div class="vs-box"><label>Name des Kapitels<input name="g" form="hkl-fo-kap-neu-' . $w . '" required placeholder="z. B. Häue"></label><label>Erstes Thema darin<input name="t" form="hkl-fo-kap-neu-' . $w . '" required placeholder="z. B. Zornhau"></label><div class="knopf"><button class="gruen" form="hkl-fo-kap-neu-' . $w . '">➕ Kapitel anlegen</button></div></div></details>';
		}
		$h .= '<label class="notiz" for="hkl-fo-notiz-' . $w . '">Notizen, Ziele und Fragen an das Trainerteam <small>optional, nur für dich und das Trainerteam</small></label><textarea id="hkl-fo-notiz-' . $w . '" name="notiz" placeholder="' . ( 'ls' === $w ? 'z. B. Ich möchte im Frühling an mein erstes Turnier. Beim Winden verstehe ich nicht, wann ich welche Seite nehme.' : 'z. B. Was ich mit dem Messer als Nächstes üben möchte …' ) . '">' . esc_textarea( (string) get_user_meta( $uid, self::meta_notiz( $w ), true ) ) . '</textarea>';
		$h .= '<div class="knopf sticky"><button class="gruen">💾 Wissensstand speichern</button></div></form>';
		return $h . $extra;
	}

	private static function tab_uebersicht() {
		$themen = self::themen();
		$leute  = self::erfasste();
		$alle   = self::beitraege();
		$stufen = self::stufen();

		// Kennzahlen pro Thema.
		$zahlen = array();
		foreach ( $themen as $t ) {
			$zahlen[ $t['id'] ] = array( 'summe' => 0, 'n' => 0, 'tief' => 0, 'ziel' => 0, 'stimmen' => 0 );
		}
		$daten = array();
		foreach ( $leute as $p ) {
			$s = (array) get_user_meta( $p->ID, self::META, true );
			$z = (array) get_user_meta( $p->ID, self::META_ZIEL, true );
			$daten[ $p->ID ] = array( $s, $z );
			foreach ( $themen as $t ) {
				if ( isset( $s[ $t['id'] ] ) ) {
					$zahlen[ $t['id'] ]['summe'] += (int) $s[ $t['id'] ];
					$zahlen[ $t['id'] ]['n']++;
					if ( (int) $s[ $t['id'] ] <= 1 ) {
						$zahlen[ $t['id'] ]['tief']++;
					}
				}
				if ( in_array( $t['id'], $z, true ) ) {
					$zahlen[ $t['id'] ]['ziel']++;
				}
			}
		}
		foreach ( $alle as $b ) {
			if ( ! empty( $b['thema'] ) && isset( $zahlen[ $b['thema'] ] ) && 'erledigt' !== $b['status'] ) {
				$zahlen[ $b['thema'] ]['stimmen'] += max( 1, count( (array) $b['stimmen'] ) );
			}
		}
		$offen_v = count( array_filter( $alle, function ( $b ) { return 'vorschlag' === $b['typ'] && 'offen' === $b['status']; } ) );
		$offen_f = array_filter( $alle, function ( $b ) { return 'frage' === $b['typ'] && 'offen' === $b['status']; } );

		$h  = '<div class="kpi"><div><b>' . count( $leute ) . '</b>Mitglieder mit Wissensstand</div><div><b>' . $offen_v . '</b>offene Vorschläge</div><div><b>' . count( $offen_f ) . '</b>offene Fragen</div></div>';

		// Themenliste.
		$h .= '<h3>Themen: gefragt und nötig</h3><p class="hilfe"><b>Nachholbedarf</b> = Mitglieder, die das Thema höchstens «kennen». <b>Gefragt</b> = ⭐ «möchte ich lernen» plus Stimmen für offene Vorschläge zu diesem Thema. Spaltentitel anklicken zum Sortieren.</p>';
		$h .= '<div class="scroll"><table class="tab-th sortierbar"><thead><tr><th data-s="t">Thema</th><th data-s="n" class="z">Ø Stand</th><th data-s="n" class="z">Nachholbedarf</th><th data-s="n" class="z">Gefragt</th><th data-s="n" class="z">Angaben</th></tr></thead><tbody>';
		foreach ( $themen as $t ) {
			$z   = $zahlen[ $t['id'] ];
			$avg = $z['n'] ? $z['summe'] / $z['n'] : null;
			$h  .= '<tr><td data-v="' . esc_attr( $t['g'] . ' ' . $t['t'] ) . '"><small>' . esc_html( self::kap_label( $t ) ) . '</small><br>' . esc_html( $t['t'] ) . '</td>';
			$h  .= '<td class="z" data-v="' . ( null === $avg ? -1 : round( $avg, 2 ) ) . '">' . ( null === $avg ? '–' : '<span class="balken" title="' . esc_attr( number_format( $avg, 1, '.', '' ) . ' von 3' ) . '"><i style="width:' . round( $avg / 3 * 100 ) . '%"></i></span> ' . esc_html( number_format( $avg, 1, '.', '' ) ) ) . '</td>';
			$h  .= '<td class="z" data-v="' . (int) $z['tief'] . '">' . ( $z['n'] ? (int) $z['tief'] . ' <small>(' . round( $z['tief'] / $z['n'] * 100 ) . '%)</small>' : '–' ) . '</td>';
			$h  .= '<td class="z" data-v="' . ( $z['ziel'] + $z['stimmen'] ) . '">' . ( $z['ziel'] + $z['stimmen'] ? ( $z['ziel'] ? '⭐ ' . (int) $z['ziel'] : '' ) . ( $z['ziel'] && $z['stimmen'] ? ' · ' : '' ) . ( $z['stimmen'] ? '👍 ' . (int) $z['stimmen'] : '' ) : '–' ) . '</td>';
			$h  .= '<td class="z" data-v="' . (int) $z['n'] . '">' . (int) $z['n'] . '</td></tr>';
		}
		$h .= '</tbody></table></div>';

		// Offene Fragen.
		if ( $offen_f ) {
			$h .= '<h3>Offene Fragen</h3><ul class="fragen">';
			foreach ( $offen_f as $b ) {
				$h .= '<li><a href="#hkl-f-' . esc_attr( $b['id'] ) . '" data-zu-forum>' . esc_html( $b['t'] ) . '</a> <small>' . esc_html( self::autor( $b ) ) . ', ' . self::datum( $b['d'] ) . ( ! empty( $b['privat'] ) ? ', 🔒 privat' : '' ) . ( $b['antworten'] ? ', ' . count( $b['antworten'] ) . ' Antwort(en)' : '' ) . '</small></li>';
			}
			$h .= '</ul>';
		}

		// Matrix.
		$h .= '<h3>Wissensstand pro Mitglied</h3>';
		if ( ! $leute ) {
			$h .= '<p class="leer">Noch niemand hat den Wissensstand ausgefüllt. Weise die Mitglieder im Training oder in der WhatsApp-Gruppe auf die Reiter «Wissensstand» hin.</p>';
		} else {
			$h .= '<div class="legende">';
			foreach ( $stufen as $n => $s ) {
				$h .= '<span><i style="background:' . esc_attr( $s[1] ) . '"></i>' . (int) $n . ' = ' . esc_html( $s[0] ) . '</span>';
			}
			$h .= '<span>⭐ möchte lernen</span></div><div class="scroll"><table class="matrix"><thead><tr><th class="name">Mitglied</th>';
			foreach ( $themen as $t ) {
				$h .= '<th class="v" title="' . esc_attr( self::kap_label( $t ) . ': ' . $t['t'] ) . '"><span>' . esc_html( $t['t'] ) . '</span></th>';
			}
			$h .= '<th class="v"><span>Ø</span></th></tr></thead><tbody>';
			foreach ( $leute as $p ) {
				list( $s, $z ) = $daten[ $p->ID ];
				$notiz         = '';
				foreach ( self::waffen() as $wk => $wv ) {
					$nz = (string) get_user_meta( $p->ID, self::meta_notiz( $wk ), true );
					$notiz .= '' !== $nz ? ( '' !== $notiz ? "\n\n" : '' ) . $wv[0] . ":\n" . $nz : '';
				}
				$werte         = array_intersect_key( $s, $zahlen );
				$h            .= '<tr><td class="name">' . esc_html( $p->display_name ) . '<br><small>' . self::datum( get_user_meta( $p->ID, self::META_DATUM, true ) ) . '</small>';
				if ( '' !== $notiz ) {
					$h .= ' <details class="nz"><summary title="Notiz anzeigen">📝</summary><div>' . self::text( $notiz ) . '</div></details>';
				}
				$h .= '</td>';
				foreach ( $themen as $t ) {
					$st = in_array( $t['id'], $z, true ) ? '⭐' : '';
					if ( isset( $s[ $t['id'] ] ) && isset( $stufen[ (int) $s[ $t['id'] ] ] ) ) {
						$sv = $stufen[ (int) $s[ $t['id'] ] ];
						$h .= '<td class="c" style="background:' . esc_attr( $sv[1] ) . ';color:' . esc_attr( $sv[2] ) . '" title="' . esc_attr( $t['t'] . ': ' . $sv[0] ) . '">' . (int) $s[ $t['id'] ] . $st . '</td>';
					} else {
						$h .= '<td class="c l" title="' . esc_attr( $t['t'] . ': keine Angabe' ) . '">' . ( $st ? $st : '·' ) . '</td>';
					}
				}
				$h .= '<td class="c avg">' . ( $werte ? esc_html( number_format( array_sum( $werte ) / count( $werte ), 1, '.', '' ) ) : '–' ) . '</td></tr>';
			}
			$h .= '</tbody></table></div>';
		}

		return $h;
	}

	public static function shortcode() {
		if ( ! HKL_Bereich::ist_mitglied() ) {
			return HKL_Bereich::login_hinweis();
		}
		$trainer = self::trainer();
		$msg     = isset( $_GET['hkl_msg'] ) ? sanitize_key( $_GET['hkl_msg'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$tab     = isset( $_GET['hkl_tab'] ) ? sanitize_key( $_GET['hkl_tab'] ) : 'forum'; // phpcs:ignore WordPress.Security.NonceVerification
		$tabs    = array( 'forum' => '💬 Vorschläge & Fragen' );
		foreach ( self::waffen() as $wv ) {
			$tabs[ $wv[2] ] = $wv[1] . ' Wissensstand ' . $wv[0];
		}
		if ( $trainer ) {
			$tabs['uebersicht'] = '📊 Trainerübersicht';
		}
		$tab  = isset( $tabs[ $tab ] ) ? $tab : 'forum';
		$meld = array(
			'fo_neu'     => array( 'Beitrag veröffentlicht.', true ),
			'fo_antwort' => array( 'Antwort gespeichert.', true ),
			'fo_status'  => array( 'Status geändert.', true ),
			'fo_weg'     => array( 'Gelöscht.', true ),
			'fo_wissen'  => array( 'Dein Wissensstand ist gespeichert. Danke!', true ),
			'fo_themen'  => array( 'Themenliste gespeichert.', true ),
			'fo_thema_neu' => array( 'Thema hinzugefügt.', true ),
			'fo_thema_weg' => array( 'Thema gelöscht.', true ),
			'fo_letztes' => array( 'Das letzte Thema kann nicht gelöscht werden.', false ),
			'fo_fehlt'   => array( 'Bitte die Pflichtfelder ausfüllen.', false ),
		);

		$h = '<div class="hkl-forum" id="hkl-forum"><style>
.hkl-forum{color:#1f1f1f}.hkl-forum *{box-sizing:border-box}
.hkl-forum .tabs{display:flex;flex-wrap:wrap;gap:4px;border-bottom:2px solid #d4a017;margin:0 0 16px}
.hkl-forum .tabs button{background:#f3f3f3!important;color:#1f1f1f!important;border:1px solid #ddd!important;border-bottom:0!important;border-radius:8px 8px 0 0;padding:8px 14px;cursor:pointer;font-size:.95em}
.hkl-forum .tabs button.an{background:#1d2228!important;color:#fff!important;border-color:#1d2228!important}
.hkl-forum .tab{display:none}.hkl-forum .tab.an{display:block}
.hkl-forum .einl{background:#f6f8fa;border-radius:8px;padding:12px 14px;margin:0 0 14px;font-size:.95em;line-height:1.5}
.hkl-forum .msg{background:#eef6ee;border:1px solid #b9dcb9;border-radius:6px;padding:8px 12px;margin-bottom:12px}.hkl-forum .msg.f{background:#fdecea;border-color:#f5c2c0}
.hkl-forum .leer{color:#666;font-style:italic}.hkl-forum .hilfe{color:#555;font-size:.88em}
.hkl-forum details.neu{background:#fff8e6;border:1px solid #f0d58a;border-radius:8px;padding:10px 12px;margin:0 0 16px}.hkl-forum details.neu>summary{cursor:pointer;font-weight:700}
.hkl-forum .ff label{display:block;font-size:.85em;font-weight:600;margin:10px 0 3px}.hkl-forum .ff label.chk{font-weight:400}
.hkl-forum input[type=text],.hkl-forum input:not([type]),.hkl-forum textarea,.hkl-forum select{width:100%;padding:7px 9px;border:1px solid #bbb;border-radius:6px;font:inherit;background:#fff;color:#1f1f1f}
.hkl-forum textarea{min-height:80px}.hkl-forum form.inl select{width:auto;padding:3px 6px;font-size:.85em}
.hkl-forum .typwahl{display:flex;gap:16px;flex-wrap:wrap;margin-top:8px}.hkl-forum .typwahl label{font-size:1em!important;font-weight:400!important;margin:0!important}
.hkl-forum .ff:not(.ist-frage) .nur-frage{display:none}
.hkl-forum button{font:inherit}.hkl-forum .gruen,.hkl-forum .rot{border-radius:6px;padding:7px 14px;cursor:pointer;font-size:.92em;border:0}
.hkl-forum .gruen{background:#2e7d32!important;color:#fff!important}.hkl-forum .rot{background:#fff!important;color:#c62828!important;border:1px solid #c62828!important}
.hkl-forum .knopf{margin-top:12px;display:flex;gap:8px 14px;flex-wrap:wrap;align-items:center}.hkl-forum .knopf label.chk{font-size:.86em;font-weight:400;margin:0}.hkl-forum .knopf.sticky{position:sticky;bottom:0;background:#fff;padding:10px 0;border-top:1px solid #eee}
.hkl-forum .chips{display:flex;flex-wrap:wrap;gap:6px;margin:0 0 14px}
.hkl-forum .chips button{background:#fff!important;color:#1f1f1f!important;border:1px solid #bbb!important;border-radius:16px;padding:4px 12px;font-size:.86em;cursor:pointer}
.hkl-forum .chips button.an{background:#1d2228!important;color:#fff!important;border-color:#1d2228!important}
.hkl-forum .karte{background:#fff;border:1px solid #e3e3e3;border-radius:10px;padding:12px 14px;margin:0 0 10px}.hkl-forum .karte:target{outline:3px solid #1565c0}
.hkl-forum .karte.erl{opacity:.7}.hkl-forum .karte h4{margin:6px 0 2px;font-size:1.08em}
.hkl-forum .k-kopf{display:flex;flex-wrap:wrap;gap:5px}.hkl-forum .bdg{font-size:.74em;padding:2px 8px;border-radius:10px;font-weight:600}
.hkl-forum .meta{font-size:.8em;color:#666;display:flex;align-items:center;gap:6px;flex-wrap:wrap}.hkl-forum .txt{margin:8px 0 0;line-height:1.5}
.hkl-forum .aktionen{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-top:10px}.hkl-forum form.inl{display:inline;margin:0}
.hkl-forum .stimme{background:#fff!important;color:#1f1f1f!important;border:1px solid #bbb!important;border-radius:16px;padding:3px 12px;cursor:pointer;font-size:.86em}
.hkl-forum .stimme.an{background:#e3f2fd!important;border-color:#1565c0!important;color:#0d47a1!important}
.hkl-forum .weg{background:none!important;border:0!important;cursor:pointer;color:#c62828!important;padding:2px 6px}.hkl-forum .weg.klein{font-size:.8em}
.hkl-forum .antw{margin-top:8px}.hkl-forum .antw .a{border-left:3px solid #ddd;padding:4px 10px;margin:6px 0;font-size:.95em;line-height:1.5}.hkl-forum .antw .a.tr{border-color:#d4a017;background:#fffdf5}
.hkl-forum .trn{background:#d4a017;color:#1d2228;font-size:.85em;padding:0 6px;border-radius:8px;font-weight:600}
.hkl-forum details.antworten>summary{cursor:pointer;font-size:.86em;color:#1565c0;margin-top:4px}.hkl-forum details.antworten textarea{margin:6px 0;min-height:60px}
.hkl-forum .legende{display:flex;flex-wrap:wrap;gap:12px;font-size:.84em;margin:0 0 12px}.hkl-forum .legende i{display:inline-block;width:14px;height:14px;border-radius:3px;margin-right:4px;vertical-align:-2px;border:1px solid #ccc}
.hkl-forum h3{margin:1.3em 0 .5em;font-size:1.08em;border-bottom:2px solid #d4a017;padding-bottom:4px}
.hkl-forum .zeile{border-bottom:1px solid #eee;padding:8px 0;display:flex;flex-wrap:wrap;gap:6px 10px;align-items:center}
.hkl-forum .zeile .th{flex:1 1 200px;font-size:.95em}.hkl-forum .zeile .stern{margin-left:auto}
@media(max-width:600px){.hkl-forum .tabs{flex-wrap:nowrap;overflow-x:auto}.hkl-forum .tabs button{padding:7px 10px;font-size:.85em;white-space:nowrap}.hkl-forum .zeile .th{flex-basis:100%;font-weight:600}}
.hkl-forum .stufen{display:flex;flex-wrap:wrap;gap:4px}.hkl-forum .stufen label{cursor:pointer}
.hkl-forum .stufen input,.hkl-forum .stern input{position:absolute;opacity:0;width:1px;height:1px}
.hkl-forum .stufen span{display:inline-block;padding:4px 9px;border:1px solid #ccc;border-radius:14px;font-size:.8em;background:#fff;color:#555;white-space:nowrap}
.hkl-forum .stufen input:checked+span{background:var(--bg);color:var(--fg);border-color:var(--fg);font-weight:700}
.hkl-forum .stufen input:focus-visible+span,.hkl-forum .stern input:focus-visible+span{outline:2px solid #1565c0}
.hkl-forum .stern span{font-size:1.3em;filter:grayscale(1);opacity:.35;cursor:pointer}.hkl-forum .stern input:checked+span{filter:none;opacity:1}
.hkl-forum label.notiz{display:block;font-weight:600;margin:18px 0 4px}
.hkl-forum .kpi{display:flex;gap:10px;flex-wrap:wrap;margin:0 0 8px}.hkl-forum .kpi div{flex:1;min-width:140px;background:#f6f8fa;border-radius:8px;padding:10px 12px;font-size:.85em;color:#555}.hkl-forum .kpi b{display:block;font-size:1.6em;color:#1d2228}
.hkl-forum .scroll{overflow-x:auto}.hkl-forum table{border-collapse:collapse;width:100%;font-size:.88em}
.hkl-forum .tab-th th,.hkl-forum .tab-th td{border-bottom:1px solid #eee;padding:6px 8px;text-align:left;vertical-align:middle}.hkl-forum .tab-th th{cursor:pointer;white-space:nowrap;background:#f6f8fa}.hkl-forum .tab-th th:after{content:" ⇅";color:#aaa}.hkl-forum .tab-th .z{white-space:nowrap}
.hkl-forum .tab-th small{color:#777}
.hkl-forum .balken{display:inline-block;width:60px;height:8px;background:#eceff1;border-radius:4px;overflow:hidden;vertical-align:middle}.hkl-forum .balken i{display:block;height:100%;background:#2e7d32}
.hkl-forum .matrix th.v{height:150px;vertical-align:bottom;padding:0 2px;font-weight:600}.hkl-forum .matrix th.v span{writing-mode:vertical-rl;transform:rotate(180deg);white-space:nowrap;font-size:.85em}
.hkl-forum .matrix td.c{text-align:center;min-width:30px;border:1px solid #fff;font-weight:700;font-size:.85em;padding:4px 2px}.hkl-forum .matrix td.l{color:#bbb;background:#fafafa}.hkl-forum .matrix td.avg{background:#f6f8fa}
.hkl-forum .matrix .name{text-align:left;white-space:nowrap;padding:4px 8px 4px 0;position:sticky;left:0;background:#fff;z-index:1}.hkl-forum .matrix td.name small{color:#888;font-weight:400}
.hkl-forum details.nz{display:inline}.hkl-forum details.nz>summary{display:inline;cursor:pointer;list-style:none}.hkl-forum details.nz>summary::-webkit-details-marker{display:none}
.hkl-forum details.nz[open]>div{position:absolute;z-index:5;max-width:320px;white-space:normal;background:#fff;border:1px solid #ccc;border-radius:8px;padding:8px 10px;box-shadow:0 4px 16px rgba(0,0,0,.15);font-weight:400}
.hkl-forum details.vs-ed{display:inline-block;position:relative;font-size:.9rem;font-weight:400}.hkl-forum details.vs-ed>summary{list-style:none;cursor:pointer;opacity:.55;padding:0 4px}.hkl-forum details.vs-ed>summary::-webkit-details-marker{display:none}.hkl-forum details.vs-ed[open]>summary{opacity:1}
.hkl-forum .vs-box{background:#fff8e6;border:1px solid #f0d58a;border-radius:8px;padding:8px 10px;margin-top:4px}.hkl-forum details.vs-ed .vs-box{position:absolute;right:0;z-index:5;width:300px;box-shadow:0 4px 16px rgba(0,0,0,.15)}.hkl-forum h3 details.vs-ed .vs-box{left:0;right:auto}
.hkl-forum .vs-box label{display:block;font-size:.85em;font-weight:600;margin:4px 0}.hkl-forum .vs-box input{margin-top:2px}
.hkl-forum details.vs-neu{margin:6px 0 4px}.hkl-forum details.vs-neu>summary{cursor:pointer;font-size:.86em;color:#1565c0}.hkl-forum details.vs-neu .vs-box{max-width:420px}.hkl-forum details.vs-neu.kap{margin-top:16px}.hkl-forum details.vs-neu.kap>summary{font-weight:700}
.hkl-forum button.comp{display:inline-flex;padding:0;cursor:pointer;color:inherit;align-items:center;justify-content:center;width:26px;height:22px;margin-left:4px;border:1px solid #ccc;border-radius:11px;background:#f6f6f6;font-size:.78em;text-decoration:none!important;vertical-align:1px}.hkl-forum button.comp:hover{background:#e8f0fb;border-color:#1565c0}
.hkl-forum dialog.cdlg{border:0;border-radius:12px;padding:0;width:min(92vw,440px);box-shadow:0 10px 40px rgba(0,0,0,.35);color:#1f1f1f;background:#fff}.hkl-forum dialog.cdlg::backdrop{background:rgba(0,0,0,.45)}
.hkl-forum .cdlg .kopf{display:flex;justify-content:space-between;align-items:flex-start;gap:10px;padding:14px 16px 6px}.hkl-forum .cdlg h4{margin:0;font-size:1.1em}.hkl-forum .cdlg small{color:#777}
.hkl-forum .cdlg .zu{background:#f3f3f3!important;color:#1f1f1f!important;border:0;border-radius:14px;padding:3px 10px;cursor:pointer}
.hkl-forum .cdlg .inh{padding:0 16px 14px;line-height:1.55}.hkl-forum .cdlg img{display:block;max-width:100%;max-height:45vh;margin:8px auto 0;border-radius:6px}
.hkl-forum .cdlg .fuss{display:flex;gap:12px;flex-wrap:wrap;padding:10px 16px;border-top:1px solid #eee;font-size:.88em}
.hkl-forum ul.fragen{padding-left:18px}.hkl-forum ul.fragen li{margin:4px 0}
</style>';
		if ( isset( $meld[ $msg ] ) ) {
			$h .= '<div class="msg' . ( $meld[ $msg ][1] ? '' : ' f' ) . '">' . esc_html( $meld[ $msg ][0] ) . '</div>';
		}
		$h .= '<div class="tabs" role="tablist">';
		foreach ( $tabs as $k => $label ) {
			$h .= '<button type="button" role="tab" data-tab="' . esc_attr( $k ) . '"' . ( $k === $tab ? ' class="an" aria-selected="true"' : ' aria-selected="false"' ) . '>' . esc_html( $label ) . '</button>';
		}
		$h .= '</div>';
		$h .= '<section class="tab' . ( 'forum' === $tab ? ' an' : '' ) . '" id="hkl-fo-tab-forum" role="tabpanel">' . self::tab_forum() . '</section>';
		foreach ( self::waffen() as $wk => $wv ) {
			$h .= '<section class="tab' . ( $wv[2] === $tab ? ' an' : '' ) . '" id="hkl-fo-tab-' . esc_attr( $wv[2] ) . '" role="tabpanel">' . self::tab_wissen( $wk ) . '</section>';
		}
		if ( $trainer ) {
			$h .= '<section class="tab' . ( 'uebersicht' === $tab ? ' an' : '' ) . '" id="hkl-fo-tab-uebersicht" role="tabpanel">' . self::tab_uebersicht() . '</section>';
		}
		$h .= '<dialog class="cdlg" id="hkl-fo-cdlg" aria-labelledby="hkl-fo-cdlg-t"><div class="kopf"><div><h4 id="hkl-fo-cdlg-t"></h4><small></small></div><button type="button" class="zu" autofocus>✕</button></div><div class="inh"><p></p><img alt="" referrerpolicy="no-referrer" loading="lazy" hidden></div><div class="fuss"><a class="vid" target="_blank" rel="noopener" hidden>▶️ Video / Link</a><a class="ganz">📖 Im Compendium öffnen</a></div></dialog>';
		$h .= '<script>(function(){var r=document.getElementById("hkl-forum");'
			// Compendium-Fenster.
			. 'var cd=document.getElementById("hkl-fo-cdlg");if(cd){cd.querySelector(".zu").addEventListener("click",function(){cd.close();});cd.addEventListener("click",function(e){if(e.target===cd)cd.close();});'
			. 'r.querySelectorAll("button.comp").forEach(function(b){b.addEventListener("click",function(e){e.preventDefault();var d=b.dataset;cd.querySelector("h4").textContent=d.b;cd.querySelector("small").textContent=d.k;cd.querySelector(".inh p").textContent=d.e;var im=cd.querySelector("img");im.hidden=!d.bild;if(d.bild){im.src=d.bild;im.alt=d.b;}else{im.removeAttribute("src");}var v=cd.querySelector(".vid");v.hidden=!d.link;if(d.link)v.href=d.link;cd.querySelector(".ganz").href=d.url;cd.showModal();});});}'
			. 'function zeige(t){r.querySelectorAll(".tabs button").forEach(function(b){var an=b.dataset.tab===t;b.classList.toggle("an",an);b.setAttribute("aria-selected",an);});r.querySelectorAll(".tab").forEach(function(x){x.classList.toggle("an",x.id==="hkl-fo-tab-"+t);});try{var u=new URL(location.href);u.searchParams.set("hkl_tab",t);u.searchParams.delete("hkl_msg");history.replaceState(null,"",u.pathname+u.search);}catch(e){}}'
			. 'r.querySelectorAll(".tabs button").forEach(function(b){b.addEventListener("click",function(){zeige(b.dataset.tab);});});'
			. 'r.querySelectorAll("[data-zu-forum]").forEach(function(a){a.addEventListener("click",function(){zeige("forum");});});'
			// Formular: Häkchen «privat» nur bei Fragen.
			. 'r.querySelectorAll("form.ff").forEach(function(f){f.querySelectorAll("input[name=typ]").forEach(function(i){i.addEventListener("change",function(){f.classList.toggle("ist-frage",f.querySelector("input[name=typ]:checked").value==="frage");});});});'
			// Filter im Forum.
			. 'var fl="";function filt(){var n=0;r.querySelectorAll(".liste .karte").forEach(function(k){var ok=!fl||k.dataset.typ===fl||(fl==="offen"&&k.dataset.status!=="erledigt");k.hidden=!ok;if(ok)n++;});var l=document.getElementById("hkl-fo-leer");if(l)l.hidden=n>0;}'
			. 'r.querySelectorAll(".chips button").forEach(function(b){b.addEventListener("click",function(){fl=b.dataset.f;r.querySelectorAll(".chips button").forEach(function(x){x.classList.toggle("an",x===b);});filt();});});'
			// Stufe nochmals anklicken = Auswahl aufheben.
			. 'r.querySelectorAll(".stufen input").forEach(function(i){i.parentNode.addEventListener("mousedown",function(){i.dataset.war=i.checked?"1":"";});i.addEventListener("click",function(){if(i.dataset.war){i.checked=false;i.dataset.war="";}});});'
			// Sortierbare Tabelle.
			. 'r.querySelectorAll("table.sortierbar").forEach(function(t){t.querySelectorAll("th").forEach(function(th,ix){var auf=th.dataset.s==="n";th.addEventListener("click",function(){auf=!auf;var tb=t.tBodies[0],z=Array.prototype.slice.call(tb.rows);z.sort(function(a,b){var x=a.cells[ix].dataset.v,y=b.cells[ix].dataset.v;var c=th.dataset.s==="n"?(parseFloat(x)-parseFloat(y)):x.localeCompare(y,"de");return auf?c:-c;});z.forEach(function(row){tb.appendChild(row);});});});});'
			. '})();</script>';
		return $h . '</div>';
	}
}
