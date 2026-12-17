<?php
/**
 * Shop-Artikel direkt im Mitgliederbereich verwalten (ohne WordPress-Dashboard):
 * erfassen, bearbeiten, löschen, Preise und Lager in einer Liste anpassen, Hinweistext ändern.
 * Produktbilder können hochgeladen oder per Link (z. B. von der Herstellerseite) eingebunden werden.
 *
 * @package HKL_Trainings
 */

defined( 'ABSPATH' ) || exit;

class HKL_Shop_Verwaltung {

	const META_BILD = '_hkl_bild_url';

	public static function init() {
		add_action( 'admin_post_hkl_sv_speichern', array( __CLASS__, 'handle_speichern' ) );
		add_action( 'admin_post_hkl_sv_preise', array( __CLASS__, 'handle_preise' ) );
	}

	private static function darf() {
		return HKL_Inhalte::darf_shop() && current_user_can( 'edit_hkl_produkts' );
	}

	/** Ausverkauft = An Lager mit gezählter Stückzahl 0. Solche Artikel sehen nur Vorstandsmitglieder (im Archiv). */
	public static function archiviert( $p ) {
		$id = is_object( $p ) ? $p->ID : (int) $p;
		$l  = get_post_meta( $id, '_hkl_lieferbar', true );
		$b  = HKL_Inhalte::bestand( $id );
		return ( ! $l || 'ja' === $l ) && null !== $b && $b <= 0;
	}

	public static function meldungen() {
		return array(
			'sv_neu'    => array( 'Artikel erfasst und im Shop sichtbar.', true ),
			'sv_ok'     => array( 'Artikel gespeichert.', true ),
			'sv_weg'    => array( 'Artikel gelöscht (im Papierkorb, 30 Tage wiederherstellbar).', true ),
			'sv_titel'  => array( 'Bitte einen Namen für den Artikel eingeben.', false ),
			'sv_bild'   => array( 'Gespeichert, aber unter dem Bild-Link wurde kein Bild gefunden. Bitte direkt die Bildadresse einfügen (Rechtsklick aufs Bild › «Bildadresse kopieren»).', false ),
			'sv_upload' => array( 'Gespeichert, aber das Foto konnte nicht hochgeladen werden (JPG, PNG oder WebP, max. 10 MB).', false ),
			'sv_preise' => array( 'Preise, Lager und Verfügbarkeit gespeichert.', true ),
			'sv_hinw'   => array( 'Hinweistext gespeichert.', true ),
		);
	}

	/* ------------------------------------------------------------------ *
	 * Bilder
	 * ------------------------------------------------------------------ */

	/** Bild für die Shop-Karte: verlinktes Bild hat Vorrang, sonst das hochgeladene Produktbild. */
	public static function bild( $p ) {
		$url = (string) get_post_meta( $p->ID, self::META_BILD, true );
		$alt = esc_attr( get_the_title( $p ) );
		if ( $url ) {
			return '<img src="' . esc_url( $url ) . '" alt="' . $alt . '" loading="lazy" decoding="async" referrerpolicy="no-referrer" class="skip-lazy no-lazy" data-no-lazy="1" data-skip-lazy="1">';
		}
		return get_the_post_thumbnail( $p->ID, 'medium_large', array( 'loading' => 'lazy', 'class' => 'skip-lazy no-lazy', 'data-no-lazy' => '1', 'data-skip-lazy' => '1', 'alt' => $alt ) );
	}

	/**
	 * Aus einem Link die Bildadresse machen. Direkte Bildlinks bleiben, bei einer Produktseite
	 * wird das Vorschaubild der Seite (og:image) genommen. Gibt '' zurück, wenn nichts gefunden.
	 */
	public static function bild_aufloesen( $url ) {
		$url = esc_url_raw( trim( $url ) );
		if ( ! $url || ! preg_match( '#^https?://#i', $url ) ) {
			return '';
		}
		if ( preg_match( '#\.(jpe?g|png|webp|gif|avif)(\?.*)?$#i', $url ) ) {
			return $url;
		}
		$r = wp_safe_remote_get( $url, array( 'timeout' => 12, 'redirection' => 4, 'limit_response_size' => 1500000, 'user-agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124 Safari/537.36' ) );
		if ( is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) ) {
			return '';
		}
		$typ = (string) wp_remote_retrieve_header( $r, 'content-type' );
		if ( 0 === stripos( $typ, 'image/' ) ) {
			return $url;
		}
		$html = (string) wp_remote_retrieve_body( $r );
		foreach ( array( 'og:image:secure_url', 'og:image', 'twitter:image' ) as $k ) {
			if ( preg_match( '#<meta[^>]+(?:property|name)=["\']' . preg_quote( $k, '#' ) . '["\'][^>]*content=["\']([^"\']+)#i', $html, $m ) || preg_match( '#<meta[^>]+content=["\']([^"\']+)["\'][^>]*(?:property|name)=["\']' . preg_quote( $k, '#' ) . '["\']#i', $html, $m ) ) {
				$b = html_entity_decode( $m[1] );
				if ( 0 === strpos( $b, '//' ) ) {
					$b = 'https:' . $b;
				} elseif ( 0 === strpos( $b, '/' ) ) {
					$t = wp_parse_url( $url );
					$b = $t['scheme'] . '://' . $t['host'] . $b;
				}
				return esc_url_raw( $b );
			}
		}
		return '';
	}

	/* ------------------------------------------------------------------ *
	 * Darstellung
	 * ------------------------------------------------------------------ */

	public static function css() {
		return '<style>.hkl-sv details>summary{cursor:pointer;list-style:none}.hkl-sv details>summary::-webkit-details-marker{display:none}'
			. '.hkl-sv-leiste{display:flex;flex-wrap:wrap;gap:8px;align-items:center;background:#fff8e6;border:1px solid #f0d58a;border-radius:8px;padding:10px 12px;margin:0 0 16px;color:#1f1f1f}'
			. '.hkl-sv-leiste>strong{margin-right:4px}.hkl-shop .hkl-sv-k{display:inline-block;background:#e8e8e8!important;color:#1f1f1f!important;border-radius:6px;padding:7px 12px;font-size:.88em;font-weight:600;cursor:pointer;border:0!important}.hkl-shop .hkl-sv-k.dunkel{background:#1d2228!important;color:#fff!important}.hkl-sv-k.an{outline:2px solid #1565c0}'
			. '.hkl-sv-panel{background:#fff;border:2px solid #1565c0;border-radius:10px;padding:14px 16px;margin:0 0 18px}.hkl-sv-panel h3{margin:0 0 10px;font-size:1.05em}'
			. '.hkl-sv-f{display:grid;grid-template-columns:1fr 1fr;gap:10px 14px}.hkl-sv-f .ganz{grid-column:1/-1}.hkl-sv-f label{display:block;font-size:.85em;font-weight:600;margin-bottom:3px}.hkl-sv-f input,.hkl-sv-f select,.hkl-sv-f textarea{width:100%!important;box-sizing:border-box}.hkl-sv-f textarea{min-height:70px}.hkl-sv-f small{display:block;font-weight:400;margin-top:2px}'
			. '.hkl-sv-bildvor{display:flex;gap:10px;align-items:center}.hkl-sv-bildvor img{width:84px;height:63px;object-fit:cover;border-radius:6px;border:1px solid #ddd;background:#f2f2f2}'
			. '.hkl-sv-knoepfe{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-top:10px}.hkl-shop .hkl-sv-knoepfe button.rot{background:#fff!important;color:#c62828!important;border:1px solid #c62828!important}'
			. '.hkl-sv-card{border-top:1px dashed #ddd;margin-top:8px;padding-top:6px}.hkl-sv-card>summary{font-size:.85em;color:#1565c0;font-weight:600}.hkl-sv-card[open]>summary{margin-bottom:8px}.hkl-sv-card .hkl-sv-f{grid-template-columns:1fr}'
			. '.hkl-sv-tab{width:100%;border-collapse:collapse}.hkl-sv-tab td,.hkl-sv-tab th{padding:6px 5px;border-bottom:1px solid #eee;font-size:.9em;text-align:left;vertical-align:middle}.hkl-sv-tab input,.hkl-sv-tab select{width:100%;box-sizing:border-box}.hkl-sv-tab .n{width:92px}.hkl-sv-tab .l{width:70px}'
			. '@media(max-width:640px){.hkl-sv-f{grid-template-columns:1fr}.hkl-sv-tab .mob-weg{display:none}}</style>';
	}

	private static function form_kopf( $action, $nonce, $datei = false ) {
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . ( $datei ? ' enctype="multipart/form-data"' : '' ) . '><input type="hidden" name="action" value="' . esc_attr( $action ) . '">' . wp_nonce_field( $nonce, '_wpnonce', true, false );
	}

	/** Formular für neuen oder bestehenden Artikel. */
	public static function formular( $p = null ) {
		$id    = $p ? (int) $p->ID : 0;
		$v     = function ( $k ) use ( $id ) {
			return $id ? (string) get_post_meta( $id, $k, true ) : '';
		};
		$l     = $v( '_hkl_lieferbar' );
		$l     = $l ? $l : 'ja';
		$link  = $v( self::META_BILD );
		$thumb = $id ? get_the_post_thumbnail_url( $id, 'thumbnail' ) : '';
		$pre   = 'hkl-sv-' . $id . '-';
		$h     = self::form_kopf( 'hkl_sv_speichern', 'hkl_sv_' . $id, true ) . '<input type="hidden" name="id" value="' . $id . '"><div class="hkl-sv-f">';
		$h    .= '<div class="ganz"><label for="' . $pre . 't">Name</label><input id="' . $pre . 't" name="titel" required value="' . esc_attr( $p ? $p->post_title : '' ) . '" placeholder="z.B. Fechtmaske 1600N (HF-Armory)"></div>';
		$h    .= '<div><label for="' . $pre . 'p">Preis (CHF)</label><input id="' . $pre . 'p" name="preis" inputmode="decimal" value="' . esc_attr( $v( '_hkl_preis' ) ) . '" placeholder="z.B. 60"></div>';
		$h    .= '<div><label for="' . $pre . 'v">Grössen / Varianten</label><input id="' . $pre . 'v" name="varianten" value="' . esc_attr( $v( '_hkl_varianten' ) ) . '" placeholder="z.B. S, M, L"></div>';
		$h    .= '<div><label for="' . $pre . 'l">Verfügbarkeit</label><select id="' . $pre . 'l" name="lieferbar">';
		foreach ( array( 'ja' => 'An Lager', 'bestellung' => 'Auf Bestellung', 'nein' => 'Zurzeit nicht erhältlich' ) as $k => $t ) {
			$h .= '<option value="' . $k . '"' . selected( $l, $k, false ) . '>' . $t . '</option>';
		}
		$h .= '</select></div>';
		$h .= '<div><label for="' . $pre . 'b">Stück an Lager</label><input id="' . $pre . 'b" name="bestand" type="number" min="0" value="' . esc_attr( $v( '_hkl_bestand' ) ) . '" placeholder="leer = nicht zählen"></div>';
		$h .= '<div class="ganz"><label for="' . $pre . 'd">Beschreibung</label><textarea id="' . $pre . 'd" name="beschreibung" placeholder="Kurze Beschreibung, z.B. Material oder Hersteller">' . esc_textarea( $p ? $p->post_content : '' ) . '</textarea></div>';
		$h .= '<div class="ganz"><label for="' . $pre . 'u">Bild-Link<small>Bildadresse oder Link zur Produktseite des Herstellers. Das Bild bleibt beim Hersteller und wird nur angezeigt.</small></label><input id="' . $pre . 'u" name="bild_url" type="url" value="' . esc_attr( $link ) . '" placeholder="https://…"></div>';
		$h .= '<div class="ganz"><label for="' . $pre . 'f">… oder eigenes Foto hochladen</label><input id="' . $pre . 'f" name="bild_datei" type="file" accept="image/jpeg,image/png,image/webp"></div>';
		if ( $link || $thumb ) {
			$h .= '<div class="ganz hkl-sv-bildvor"><img src="' . esc_url( $link ? $link : $thumb ) . '" alt="" referrerpolicy="no-referrer"><label style="font-weight:400"><input type="checkbox" name="bild_weg" value="1" style="width:auto!important"> Bild entfernen</label></div>';
		}
		$h .= '<div><label for="' . $pre . 'o">Reihenfolge</label><input id="' . $pre . 'o" name="reihenfolge" type="number" value="' . esc_attr( $p ? (string) $p->menu_order : (string) self::naechste_nr() ) . '"><small>Kleine Zahl = weiter vorne.</small></div>';
		$h .= '</div><div class="hkl-sv-knoepfe"><button class="gruen">' . ( $id ? '💾 Speichern' : '➕ Artikel erfassen' ) . '</button>';
		if ( $id ) {
			$h .= '<button class="rot" name="loeschen" value="1" formnovalidate onclick="return confirm(\'Artikel «' . esc_js( $p->post_title ) . '» löschen? Er landet im Papierkorb.\')">🗑 Löschen</button>';
		}
		return $h . '</div></form>';
	}

	private static function naechste_nr() {
		global $wpdb;
		return 1 + (int) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(menu_order) FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'publish'", HKL_Inhalte::PRODUKT ) ); // phpcs:ignore WordPress.DB
	}

	/** Leiste oben im Shop mit «Artikel erfassen», «Preise & Lager» und «Hinweistext». */
	public static function leiste( $produkte ) {
		if ( ! self::darf() ) {
			return '';
		}
		$h  = '<div class="hkl-sv">' . self::css();
		$h .= '<div class="hkl-sv-leiste"><strong>Vorstand:</strong>'
			. '<button type="button" class="hkl-sv-k dunkel" data-sv="neu">➕ Artikel erfassen</button>'
			. '<button type="button" class="hkl-sv-k" data-sv="preise">💲 Preise &amp; Lager</button>'
			. '<button type="button" class="hkl-sv-k" data-sv="hinweis">📝 Hinweistext &amp; Mail</button></div>';

		$h .= '<div class="hkl-sv-panel" id="hkl-sv-neu" hidden><h3>➕ Neuer Artikel</h3>' . self::formular() . '</div>';

		$h .= '<div class="hkl-sv-panel" id="hkl-sv-preise" hidden><h3>💲 Preise, Lager und Verfügbarkeit</h3>' . self::form_kopf( 'hkl_sv_preise', 'hkl_sv_preise' );
		$h .= '<table class="hkl-sv-tab"><thead><tr><th>Artikel</th><th class="n">Preis CHF</th><th class="l">Lager</th><th class="mob-weg">Verfügbarkeit</th></tr></thead><tbody>';
		foreach ( $produkte as $p ) {
			$l  = get_post_meta( $p->ID, '_hkl_lieferbar', true );
			$l  = $l ? $l : 'ja';
			$h .= '<tr><td>' . esc_html( get_the_title( $p ) ) . ( self::archiviert( $p ) ? ' <small>(📦 archiviert)</small>' : '' ) . '</td><td class="n"><input name="preis[' . (int) $p->ID . ']" inputmode="decimal" value="' . esc_attr( get_post_meta( $p->ID, '_hkl_preis', true ) ) . '"></td>'
				. '<td class="l"><input name="bestand[' . (int) $p->ID . ']" type="number" min="0" value="' . esc_attr( get_post_meta( $p->ID, '_hkl_bestand', true ) ) . '" placeholder="–"></td><td class="mob-weg"><select name="lieferbar[' . (int) $p->ID . ']">';
			foreach ( array( 'ja' => 'An Lager', 'bestellung' => 'Auf Bestellung', 'nein' => 'Nicht erhältlich' ) as $k => $t ) {
				$h .= '<option value="' . $k . '"' . selected( $l, $k, false ) . '>' . $t . '</option>';
			}
			$h .= '</select></td></tr>';
		}
		$h .= '</tbody></table><div class="hkl-sv-knoepfe"><button class="gruen">💾 Alle speichern</button><small>Lager leer lassen = Stückzahl nicht zählen.</small></div></form></div>';

		$h .= '<div class="hkl-sv-panel" id="hkl-sv-hinweis" hidden><h3>📝 Hinweistext &amp; Mail</h3>' . self::form_kopf( 'hkl_shop_hinweis', 'hkl_shop_hinweis' ) . '<input type="hidden" name="frontend" value="1"><div class="hkl-sv-f">'
			. '<div class="ganz"><label for="hkl-sv-h">Hinweistext über den Artikeln</label><textarea id="hkl-sv-h" name="hinweis">' . esc_textarea( get_option( HKL_Inhalte::OPT_SHOP, '' ) ) . '</textarea></div>'
			. '<div class="ganz"><label for="hkl-sv-m">Reservationsanfragen per E-Mail an</label><input id="hkl-sv-m" type="email" name="mail" value="' . esc_attr( get_option( HKL_Inhalte::OPT_MAIL, HKL_Inhalte::MAIL_STD ) ) . '"></div>'
			. '</div><div class="hkl-sv-knoepfe"><button class="gruen">💾 Speichern</button></div></form></div>';

		$h .= '<script>(function(){var r=document.currentScript.parentNode;r.querySelectorAll("[data-sv]").forEach(function(b){b.addEventListener("click",function(){var p=document.getElementById("hkl-sv-"+b.dataset.sv),zu=!p.hidden;r.querySelectorAll(".hkl-sv-panel").forEach(function(x){x.hidden=true;});r.querySelectorAll("[data-sv]").forEach(function(x){x.classList.remove("an");});if(!zu){p.hidden=false;b.classList.add("an");var f=p.querySelector("input:not([type=hidden])");if(f)f.focus();}});});})();</script>';
		return $h . '</div>';
	}

	/** Bearbeiten-Bereich unten auf jeder Shop-Karte. */
	public static function karte( $p ) {
		if ( ! self::darf() || ! current_user_can( 'edit_post', $p->ID ) ) {
			return '';
		}
		return '<details class="hkl-sv hkl-sv-card" id="hkl-sv-p' . (int) $p->ID . '"><summary>✏️ Artikel bearbeiten</summary>' . self::formular( $p ) . '</details>';
	}

	/* ------------------------------------------------------------------ *
	 * Speichern
	 * ------------------------------------------------------------------ */

	private static function zurueck( $msg, $anker = 'hkl-shop' ) {
		$url = wp_get_referer() ? wp_get_referer() : ( HKL_Bereich::seite_url( 'shop' ) ? HKL_Bereich::seite_url( 'shop' ) : home_url( '/' ) );
		wp_safe_redirect( add_query_arg( 'hkl_msg', $msg, remove_query_arg( 'hkl_msg', strtok( $url, '#' ) ) ) . '#' . $anker );
		exit;
	}

	private static function preis_normal( $p ) {
		$p = trim( sanitize_text_field( $p ) );
		$n = str_replace( array( "'", ',', 'CHF', ' ', '.–', '.-' ), array( '', '.', '', '', '', '' ), $p );
		return ( '' !== $n && is_numeric( $n ) ) ? number_format( (float) $n, 2, '.', '' ) : $p;
	}

	public static function handle_speichern() {
		$id = isset( $_POST['id'] ) ? (int) $_POST['id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! self::darf() || ( $id && ( HKL_Inhalte::PRODUKT !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) ) ) ) {
			wp_die( 'Keine Berechtigung.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'hkl_sv_' . $id );
		$p = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput

		if ( $id && ! empty( $p['loeschen'] ) ) {
			wp_trash_post( $id );
			self::zurueck( 'sv_weg' );
		}
		$titel = isset( $p['titel'] ) ? sanitize_text_field( $p['titel'] ) : '';
		if ( '' === $titel ) {
			self::zurueck( 'sv_titel' );
		}
		$daten = array(
			'post_type'    => HKL_Inhalte::PRODUKT,
			'post_title'   => $titel,
			'post_content' => isset( $p['beschreibung'] ) ? sanitize_textarea_field( $p['beschreibung'] ) : '',
			'menu_order'   => isset( $p['reihenfolge'] ) ? (int) $p['reihenfolge'] : 0,
			'post_status'  => 'publish',
		);
		if ( $id ) {
			$daten['ID'] = $id;
			wp_update_post( $daten );
		} else {
			$id = wp_insert_post( $daten );
			if ( ! $id || is_wp_error( $id ) ) {
				wp_die( 'Der Artikel konnte nicht gespeichert werden.' );
			}
		}
		update_post_meta( $id, '_hkl_preis', self::preis_normal( isset( $p['preis'] ) ? $p['preis'] : '' ) );
		update_post_meta( $id, '_hkl_varianten', isset( $p['varianten'] ) ? sanitize_text_field( $p['varianten'] ) : '' );
		$l = isset( $p['lieferbar'] ) && in_array( $p['lieferbar'], array( 'ja', 'bestellung', 'nein' ), true ) ? $p['lieferbar'] : 'ja';
		update_post_meta( $id, '_hkl_lieferbar', $l );
		$b = isset( $p['bestand'] ) ? trim( (string) $p['bestand'] ) : '';
		update_post_meta( $id, '_hkl_bestand', '' === $b ? '' : (string) max( 0, (int) $b ) );

		$msg = empty( $p['id'] ) ? 'sv_neu' : 'sv_ok';
		// Bild: Upload > Link > entfernen.
		if ( ! empty( $p['bild_weg'] ) ) {
			delete_post_meta( $id, self::META_BILD );
			delete_post_thumbnail( $id );
		}
		if ( ! empty( $_FILES['bild_datei']['name'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
			$typ = wp_check_filetype( sanitize_file_name( wp_unslash( $_FILES['bild_datei']['name'] ) ) ); // phpcs:ignore WordPress.Security
			$att = in_array( $typ['ext'], array( 'jpg', 'jpeg', 'png', 'webp' ), true ) ? media_handle_upload( 'bild_datei', $id ) : new WP_Error( 'typ' );
			if ( is_wp_error( $att ) ) {
				$msg = 'sv_upload';
			} else {
				set_post_thumbnail( $id, $att );
				delete_post_meta( $id, self::META_BILD );
			}
		} elseif ( isset( $p['bild_url'] ) && empty( $p['bild_weg'] ) ) {
			$neu = trim( (string) $p['bild_url'] );
			$alt = (string) get_post_meta( $id, self::META_BILD, true );
			if ( '' === $neu ) {
				delete_post_meta( $id, self::META_BILD );
			} elseif ( $neu !== $alt ) {
				$bild = self::bild_aufloesen( $neu );
				if ( $bild ) {
					update_post_meta( $id, self::META_BILD, $bild );
				} else {
					$msg = 'sv_bild';
				}
			}
		}
		self::zurueck( $msg, 'hkl-p' . $id );
	}

	public static function handle_preise() {
		if ( ! self::darf() ) {
			wp_die( 'Keine Berechtigung.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'hkl_sv_preise' );
		$p = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		foreach ( (array) ( isset( $p['preis'] ) ? $p['preis'] : array() ) as $id => $preis ) {
			$id = (int) $id;
			if ( HKL_Inhalte::PRODUKT !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) ) {
				continue;
			}
			update_post_meta( $id, '_hkl_preis', self::preis_normal( $preis ) );
			$b = isset( $p['bestand'][ $id ] ) ? trim( (string) $p['bestand'][ $id ] ) : '';
			update_post_meta( $id, '_hkl_bestand', '' === $b ? '' : (string) max( 0, (int) $b ) );
			if ( isset( $p['lieferbar'][ $id ] ) && in_array( $p['lieferbar'][ $id ], array( 'ja', 'bestellung', 'nein' ), true ) ) {
				update_post_meta( $id, '_hkl_lieferbar', $p['lieferbar'][ $id ] );
			}
		}
		self::zurueck( 'sv_preise' );
	}
}
