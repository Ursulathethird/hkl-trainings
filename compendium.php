<?php
/**
 * Compendium: Glossar der Fechtbegriffe nach Johannes Liechtenauer, nur für Mitglieder.
 * Der Vorstand kann Begriffe direkt auf der Seite ergänzen, ändern und löschen.
 *
 * @package HKL_Trainings
 */

defined( 'ABSPATH' ) || exit;

class HKL_Compendium {

	const OPT = 'hkl_compendium';

	public static function init() {
		add_shortcode( 'hkl_compendium', array( __CLASS__, 'shortcode' ) );
		add_action( 'template_redirect', array( __CLASS__, 'alte_seite_umleiten' ) );
		add_action( 'admin_post_hkl_comp_speichern', array( __CLASS__, 'handle_speichern' ) );
	}

	/** Das Compendium ist ein Reiter der Bibliothek. Adresse dieses Reiters (Fallback: eigene Seite). */
	public static function url() {
		$b = HKL_Bereich::seite_url( 'bibliothek' );
		return $b ? add_query_arg( 'ansicht', 'compendium', $b ) : HKL_Bereich::seite_url( 'compendium' );
	}

	/** Alte Compendium-Seite auf den Reiter in der Bibliothek umleiten (Anker wie #hkl-c-… bleiben erhalten). */
	public static function alte_seite_umleiten() {
		$id = (int) get_option( 'hkl_seite_compendium' );
		if ( ! $id || ! is_page( $id ) || ! HKL_Bereich::seite_url( 'bibliothek' ) ) {
			return;
		}
		wp_safe_redirect( self::url(), 302 );
		exit;
	}

	public static function darf() {
		// Vorstand: Trainingsverwaltung, Kassier oder Shop-Verantwortliche.
		return current_user_can( HKL_Trainings::CAP_VERW ) || current_user_can( HKL_Zahlungen::CAP ) || current_user_can( 'edit_others_hkl_produkts' ) || current_user_can( 'manage_options' );
	}

	public static function kategorien() {
		return array( 'Grundbegriffe', 'Die fünf Wörter', 'Huten', 'Meisterhäue', 'Häue und Schnitte', 'Stücke und Handarbeit', 'Fechtarten', 'Moderne Begriffe' );
	}

	/** Grundbestand. Eigene Formulierungen, kurz und fürs Training gedacht. */
	public static function standard() {
		$l = array(
			// Grundbegriffe.
			array( 'Zettel', 'Grundbegriffe', 'Die gereimten Merkverse Liechtenauers. Sie fassen seine Lehre knapp und bewusst verschlüsselt zusammen und waren für Eingeweihte gedacht.' ),
			array( 'Glosse', 'Grundbegriffe', 'Erklärung zu den Merkversen, verfasst von späteren Meistern, z. B. in der Handschrift Döbringer (Hs. 3227a), bei Sigmund Ringeck, im Codex Danzig oder bei Peter von Danzig und Jud Lew.' ),
			array( 'Die fünf Wörter', 'Die fünf Wörter', 'Vor, Nach, Schwech, Sterck und Indes. Darauf baut die ganze Kunst auf. Hier als drei Artikel erklärt: Vor und Nach, Schwech und Sterck, Indes.' ),
			array( 'Vor und Nach', 'Die fünf Wörter', 'Vor ist die Initiative: Wer zuerst angreift und den Gegner zum Reagieren zwingt, hat das Vor. Ziel ist, es zu nehmen und nicht mehr abzugeben. Nach ist das Gegenteil: Man muss auf die Aktion des Gegners reagieren. Aus dem Nach versucht man mit dem Indes wieder ins Vor zu kommen.' ),
			array( 'Indes', 'Die fünf Wörter', '«Unterdessen»: Der Augenblick, in dem man während der Aktion des Gegners handelt, z. B. in der Bindung fühlt und sofort reagiert. Damit gewinnt man das Vor zurück.' ),
			array( 'Schwech und Sterck (Schwäche und Stärke)', 'Die fünf Wörter', 'Die Teile der Klinge: Die Stärke reicht vom Gehilz bis zur Mitte, die Schwäche von der Mitte bis zum Ort. In der Bindung beherrscht man mit der eigenen Stärke die Schwäche des Gegners, darum winden und arbeiten die Stücke immer darauf hin. Wie stark der Gegner drückt, beschreiben Hart und Weich.' ),
			array( 'Hart und Weich', 'Die fünf Wörter', 'Wie stark der Gegner in der Bindung gegen die Klinge drückt, das man durch Fühlen erkennt. Gegen Härte arbeitet man weich, also man gibt nach und nimmt ab oder windet um die Klinge herum. Gegen Weichheit arbeitet man hart, also man drückt durch und setzt den Ort an.' ),
			array( 'Fühlen', 'Grundbegriffe', 'Im Moment der Bindung am Druck spüren, ob der Gegner weich oder hart ist, und daraus die richtige Fortsetzung wählen.' ),
			array( 'Ort', 'Grundbegriffe', 'Die Spitze des Schwerts. «Den Ort ansetzen» heisst, ihn auf eine Blösse des Gegners zu richten oder dort zu stossen.' ),
			array( 'Lange und kurze Schneide', 'Grundbegriffe', 'Die lange Schneide zeigt bei normalem Griff zum Gegner (Seite der Fingerknöchel), die kurze Schneide ist die Rückseite der Klinge.' ),
			array( 'Gehilz, Kreuz und Knopf', 'Grundbegriffe', 'Der Griff, die Parierstange und der Knauf. Kreuz und Knopf werden auch aktiv eingesetzt, etwa beim Halbschwert oder beim Mordschlag.' ),
			array( 'Blössen', 'Grundbegriffe', 'Die vier Trefferzonen des Gegners: oben rechts, oben links, unten rechts, unten links, geteilt durch Gürtellinie und Körpermitte.' ),
			array( 'Zufechten', 'Grundbegriffe', 'Die erste Phase des Gefechts: die Annäherung bis zum ersten Angriff und zur Bindung.' ),
			array( 'Bindung (Anbinden)', 'Grundbegriffe', 'Die Klingen treffen sich und bleiben in Kontakt. Hier beginnt die Arbeit am Schwert.' ),
			array( 'Krieg', 'Grundbegriffe', 'Die Arbeit am Schwert nach der Bindung: Winden, Duplieren, Mutieren und weitere Handarbeit.' ),
			array( 'Abzug', 'Grundbegriffe', 'Das geordnete Lösen aus dem Gefecht, ohne dabei getroffen zu werden, meist mit einem Hau oder Schnitt beim Zurückgehen.' ),
			array( 'Die drei Wunder', 'Grundbegriffe', 'Hauen, Stechen und Schneiden: die drei Arten, mit dem Schwert zu treffen.' ),
			array( 'Sprechfenster', 'Grundbegriffe', 'Die Bindung mit gestreckten Armen und dem Ort auf den Gegner. Von hier aus «liest» man durch Fühlen, was er vorhat.' ),
			// Huten.
			array( 'Hut', 'Huten', 'Hut (Mehrzahl Huten) heisst Stellung oder Wache. Liechtenauer lehrt vier Huten, alle weiteren gelten als Abwandlungen.' ),
			array( 'Vom Tag (Vom Dach)', 'Huten', 'Schwert über dem Kopf oder an der rechten Schulter, Ort nach oben bzw. leicht nach hinten. Ausgangslage für kräftige Oberhäue.' ),
			array( 'Ochs', 'Huten', 'Schwert seitlich auf Kopfhöhe, Gehilz neben der Stirn, Ort auf das Gesicht des Gegners gerichtet. Aus ihm sticht man von oben.' ),
			array( 'Pflug', 'Huten', 'Gehilz an der Hüfte, Ort schräg nach oben auf das Gesicht oder die Brust des Gegners. Aus ihm sticht man von unten.' ),
			array( 'Alber', 'Huten', '«Der Narr»: Schwert gesenkt vor dem Körper, Ort zum Boden. Wirkt offen und lädt zum Angriff ein, aus ihm kommt man schnell zu Versetzen und Unterhäuen.' ),
			array( 'Langort', 'Huten', 'Arme und Klinge weit nach vorn gestreckt, Ort auf den Gegner. In den Glossen beschrieben, hält den Gegner auf Distanz.' ),
			array( 'Nebenhut', 'Huten', 'Schwert seitlich hinten, Ort zum Boden. Ausgangslage für Unterhäue und überraschende Angriffe von unten. In den Glossen beschrieben.' ),
			array( 'Schrankhut', 'Huten', 'Schwert mit gekreuzten Armen schräg vor dem Körper, Ort zum Boden auf der Gegenseite. In den Glossen beschrieben.' ),
			array( 'Versetzen', 'Huten', 'Liechtenauer kennt vier Versetzen, mit denen man die vier Huten bricht: Krumphau gegen Ochs, Zwerchhau gegen Vom Tag, Schielhau gegen Pflug und Scheitelhau gegen Alber.' ),
			// Meisterhäue.
			array( 'Meisterhäue', 'Meisterhäue', 'Die fünf «verborgenen» Häue: Zornhau, Krumphau, Zwerchhau, Schielhau und Scheitelhau. Sie greifen an und decken zugleich.' ),
			array( 'Zornhau', 'Meisterhäue', 'Kräftiger diagonaler Oberhau von rechts mit der langen Schneide. Der natürliche Hau «im Zorn», aus dem viele Stücke folgen, z. B. der Zornort.' ),
			array( 'Krumphau', 'Meisterhäue', 'Hau mit gekreuzten Händen auf die Hände oder die Klinge des Gegners, mit einem Schritt weit zur Seite. Bricht den Ochs.' ),
			array( 'Zwerchhau', 'Meisterhäue', 'Waagrechter Hau auf Kopfhöhe, Hände und Gehilz über dem Kopf, sodass das Kreuz schützt. Bricht Vom Tag und alles, was von oben kommt.' ),
			array( 'Schielhau', 'Meisterhäue', 'Hau mit der kurzen Schneide von oben, «schielend» an der gegnerischen Klinge vorbei auf Schulter oder Kopf. Bricht den Pflug und den Büffel, der nur mit Kraft haut.' ),
			array( 'Scheitelhau', 'Meisterhäue', 'Senkrechter Hau von oben auf den Scheitel, mit langen Armen. Bricht den Alber, weil man von oben ausser Reichweite bleibt.' ),
			// Häue und Schnitte.
			array( 'Oberhau', 'Häue und Schnitte', 'Hau von oben nach unten, gerade oder schräg.' ),
			array( 'Unterhau', 'Häue und Schnitte', 'Hau von unten nach oben, meist aus Alber oder Nebenhut.' ),
			array( 'Mittelhau', 'Häue und Schnitte', 'Waagrechter Hau von der Seite auf Höhe der Körpermitte.' ),
			array( 'Abschneiden', 'Häue und Schnitte', 'Schnitt mit der Schneide auf die Arme des Gegners, von oben (Oberschnitt) oder von unten (Unterschnitt).' ),
			array( 'Hende drücken', 'Häue und Schnitte', 'Die Schneide auf die Hände oder Unterarme des Gegners legen und sie wegdrücken. Gut als Abzug oder gegen das Einlaufen.' ),
			array( 'Mordschlag', 'Häue und Schnitte', 'Das Schwert an der Klinge fassen und mit Kreuz oder Knopf schlagen. Vor allem im Harnischfechten.' ),
			// Stücke und Handarbeit.
			array( 'Zornort', 'Stücke und Handarbeit', 'Nach einem Zornhau in der Bindung den Ort gerade weiter zum Gesicht des Gegners schieben, wenn er weich bindet.' ),
			array( 'Abnehmen', 'Stücke und Handarbeit', 'Wenn der Gegner in der Bindung hart drückt, die Klinge lösen und auf der anderen Seite hauen.' ),
			array( 'Winden', 'Stücke und Handarbeit', 'In der Bindung das Schwert um die eigene Achse drehen, sodass man mit Stärke gegen Schwäche kommt und den Ort zur Blösse bringt. Liechtenauer kennt acht Winden.' ),
			array( 'Duplieren', 'Stücke und Handarbeit', 'Wenn der Gegner in der Bindung hart ist: den Knopf hochstossen und mit der kurzen Schneide zwischen seine Klinge und seinen Kopf hauen.' ),
			array( 'Mutieren', 'Stücke und Handarbeit', 'Wenn der Gegner in der Bindung hart ist: die Klinge über seine drehen und den Ort zu seiner unteren Blösse stossen.' ),
			array( 'Durchwechseln', 'Stücke und Handarbeit', 'Den Ort unter der gegnerischen Klinge hindurch auf die andere Seite führen und dort stossen, bevor oder während er bindet.' ),
			array( 'Zucken', 'Stücke und Handarbeit', 'Aus einer harten Bindung die Klinge kurz zurückziehen und auf der anderen Seite stossen oder hauen.' ),
			array( 'Durchlaufen', 'Stücke und Handarbeit', 'Unter dem erhobenen Schwert des Gegners hindurch zu ihm laufen und ins Ringen übergehen.' ),
			array( 'Nachreisen', 'Stücke und Handarbeit', 'Dem Gegner nachsetzen, wenn er ausholt, zu kurz haut oder sich zurückzieht, und so ins Vor kommen.' ),
			array( 'Überlaufen', 'Stücke und Handarbeit', 'Wer nach unten angreift, wird von oben überlaufen: mit einem Oberhau die längere Reichweite nutzen.' ),
			array( 'Absetzen', 'Stücke und Handarbeit', 'Einen Hau oder Stich mit dem eigenen Stich abfangen und ablenken, sodass der Ort gleichzeitig trifft.' ),
			array( 'Hängen', 'Stücke und Handarbeit', 'Stellungen in der Bindung, bei denen der Ort nach unten (untere Hänge) oder vom erhobenen Gehilz herab (obere Hänge) zum Gegner hängt.' ),
			array( 'Ansetzen', 'Stücke und Handarbeit', 'Den Ort an eine der vier Blössen setzen, etwa aus Ochs oder Pflug.' ),
			// Fechtarten.
			array( 'Blossfechten', 'Fechtarten', 'Fechten ohne Rüstung mit dem langen Schwert. Der Schwerpunkt unseres Trainings.' ),
			array( 'Halbschwert', 'Fechtarten', 'Mit der linken Hand die Klinge in der Mitte fassen, um genauer zu stechen und den Gegner zu kontrollieren. Vor allem in Harnisch.' ),
			array( 'Kampffechten (Harnischfechten)', 'Fechtarten', 'Fechten in voller Rüstung, meist mit Halbschwert, Mordschlag und Ringen.' ),
			array( 'Rossfechten', 'Fechtarten', 'Fechten zu Pferd mit Lanze, Schwert und Ringen.' ),
			array( 'Ringen am Schwert', 'Fechtarten', 'Würfe, Hebel und Entwaffnungen aus der Nähe, wenn man durchläuft oder der Gegner einläuft.' ),
			array( 'Messerfechten', 'Fechtarten', 'Fechten mit dem langen Messer. Ist eine eigene Tradition (z. B. Johannes Lecküchner), nutzt aber viele Begriffe Liechtenauers.' ),
		);
		$out = array();
		foreach ( $l as $i => $e ) {
			$out[] = array( 'id' => 'c' . ( $i + 1 ), 'b' => $e[0], 'k' => $e[1], 'e' => $e[2] );
		}
		return $out;
	}

	/** Moderne HEMA-Trainingssprache (Version 2.22). */
	public static function moderne() {
		$k = 'Moderne Begriffe';
		$l = array(
			array( 'Inside (Innenseite)', 'Die Seite der gegnerischen Klinge, die zu seiner Körpermitte zeigt. Wer innen bindet, ist mit der Klinge zwischen dem Schwert und dem Körper des Gegners.' ),
			array( 'Outside (Aussenseite)', 'Die Seite der gegnerischen Klinge, die von seinem Körper weg zeigt. Wer aussen bindet, hat das Schwert des Gegners zwischen sich und dessen Körper.' ),
			array( 'Shallow Target', 'Nahes Ziel, das man schon aus grösserer Distanz erreicht: Hände, Unterarme, vorderes Knie. Wenig Risiko, weil man kaum in die Distanz des Gegners eindringen muss.' ),
			array( 'Deep Target', 'Entferntes Ziel wie Kopf oder Rumpf. Man muss tiefer in die Distanz gehen und ist dabei selbst leichter zu treffen.' ),
			array( 'Line (Linie)', 'Bereich, über den ein Angriff kommt oder in den man deckt: oben und unten, innen und aussen. Ähnlich wie die vier Blössen.' ),
			array( 'Centerline (Mittellinie)', 'Gedachte Linie zwischen den Körpermitten der beiden Fechter. Wer sie mit Klinge oder Ort kontrolliert, ist gedeckt und bedroht zugleich.' ),
			array( 'Measure (Mensur)', 'Die Distanz zwischen den Fechtern: ausserhalb der Mensur (nicht erreichbar), weite Mensur (nur mit Schritt erreichbar), enge Mensur (ohne Schritt erreichbar).' ),
			array( 'Tempo', 'Die Zeit, die eine Aktion braucht, z. B. ein Hau oder ein Schritt. Wer im Tempo des Gegners handelt, trifft ihn, während er noch mit seiner Aktion beschäftigt ist.' ),
			array( 'Single Time / Double Time', 'Single Time: Abwehr und Treffer in einer einzigen Bewegung (z. B. Zornhau gegen einen Oberhau). Double Time: zuerst abwehren, dann treffen.' ),
			array( 'Cover (Deckung)', 'Die eigene Klinge oder Stellung so halten, dass der Gegner keine direkte Linie zum Treffer hat, besonders beim Angreifen und Zurückgehen.' ),
			array( 'Feint (Finte)', 'Ein angedeuteter Angriff, der den Gegner zu einer Reaktion verleiten soll, um dann eine andere Blösse zu treffen.' ),
			array( 'Recovery', 'Nach einem Angriff wieder in eine sichere Stellung und Distanz zurückkehren, ohne getroffen zu werden. Entspricht dem Abzug.' ),
			array( 'Afterblow (Nachschlag)', 'Ein Treffer des Gegners unmittelbar nach dem eigenen Treffer. In vielen Turnieren zählt er und mindert oder annulliert den eigenen Punkt.' ),
			array( 'Double (Doppeltreffer)', 'Beide Fechter treffen gleichzeitig. Gilt im Training als Fehler auf beiden Seiten und wird in Turnieren oft bestraft.' ),
			array( 'Clean Hit', 'Ein Treffer ohne Gegentreffer und ohne Afterblow.' ),
			array( 'Exchange (Gang)', 'Eine einzelne Begegnung im Freifechten vom Zufechten bis zum Treffer oder zum Abzug.' ),
			array( 'Sparring (Freifechten)', 'Freies Fechten mit Schutzausrüstung, bei dem beide frei angreifen und verteidigen.' ),
			array( 'Drill', 'Eine festgelegte Übung, bei der eine Technik mit Partner wiederholt wird, oft mit steigendem Tempo oder Widerstand.' ),
			array( 'Fechtschritt', 'Schritt ohne Kreuzen der Füsse: zuerst bewegt sich der vordere Fuss, der hintere zieht nach (rückwärts umgekehrt). Die Stellung bleibt gleich, man bleibt stabil und gedeckt.' ),
			array( 'Kreuzschritt', 'Schritt, bei dem ein Fuss am anderen vorbei kreuzt, um schnell Raum zu gewinnen oder seitlich auszuweichen. Kurz weniger stabil, darum gut getimt einsetzen.' ),
			array( 'Passing Step (Passierschritt)', 'Der hintere Fuss tritt am vorderen vorbei nach vorn, sodass die Seite wechselt. Der typische Schritt zu vielen Häuen bei Liechtenauer.' ),
			array( 'Gathering Step (Nachstellschritt)', 'Der hintere Fuss wird an den vorderen herangezogen, ohne die Seite zu wechseln, oft als Vorbereitung für einen weiten Schritt.' ),
		);
		$out = array();
		foreach ( $l as $i => $e ) {
			$out[] = array( 'id' => 'm' . ( $i + 1 ), 'b' => $e[0], 'k' => $k, 'e' => $e[1] );
		}
		return $out;
	}

	public static function eintraege() {
		$e = get_option( self::OPT, null );
		if ( ! is_array( $e ) ) {
			return array_merge( self::standard(), self::moderne() );
		}
		// Gespeicherte Liste einmalig um die modernen Begriffe ergänzen (ohne Bestehendes zu ändern).
		if ( ! get_option( 'hkl_compendium_modern' ) ) {
			$ids = wp_list_pluck( $e, 'id' );
			foreach ( self::moderne() as $m ) {
				if ( ! in_array( $m['id'], $ids, true ) ) {
					$e[] = $m;
				}
			}
			update_option( self::OPT, $e, false );
			update_option( 'hkl_compendium_modern', '1', false );
		}
		return $e;
	}

	/* ------------------------------------------------------------------ *
	 * Speichern
	 * ------------------------------------------------------------------ */

	public static function handle_speichern() {
		if ( ! self::darf() ) {
			wp_die( 'Keine Berechtigung.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'hkl_comp' );
		$p     = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$id    = isset( $p['id'] ) ? sanitize_key( $p['id'] ) : '';
		$liste = self::eintraege();
		$msg   = 'comp_ok';
		if ( ! empty( $p['loeschen'] ) ) {
			$liste = array_values( array_filter( $liste, function ( $e ) use ( $id ) { return $e['id'] !== $id; } ) );
			$msg   = 'comp_weg';
		} else {
			$b = isset( $p['begriff'] ) ? sanitize_text_field( $p['begriff'] ) : '';
			$k = isset( $p['kategorie'] ) ? sanitize_text_field( $p['kategorie'] ) : '';
			$k = '' !== $k ? $k : 'Grundbegriffe';
			$t = isset( $p['erklaerung'] ) ? sanitize_textarea_field( $p['erklaerung'] ) : '';
			if ( '' === $b || '' === $t ) {
				self::zurueck( 'comp_fehlt', '' );
			}
			$bild = isset( $p['bild'] ) ? esc_url_raw( trim( $p['bild'] ) ) : '';
			$link = isset( $p['link'] ) ? esc_url_raw( trim( $p['link'] ) ) : '';
			if ( ! empty( $_FILES['bild_datei']['name'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
				require_once ABSPATH . 'wp-admin/includes/file.php';
				require_once ABSPATH . 'wp-admin/includes/media.php';
				require_once ABSPATH . 'wp-admin/includes/image.php';
				$typ = wp_check_filetype( sanitize_file_name( wp_unslash( $_FILES['bild_datei']['name'] ) ) ); // phpcs:ignore WordPress.Security
				$att = in_array( $typ['ext'], array( 'jpg', 'jpeg', 'png', 'webp', 'gif' ), true ) ? media_handle_upload( 'bild_datei', 0 ) : new WP_Error( 'typ' );
				if ( is_wp_error( $att ) ) {
					$msg = 'comp_upload';
				} else {
					$gross = wp_get_attachment_image_src( $att, 'large' );
					$bild  = $gross ? $gross[0] : wp_get_attachment_url( $att );
				}
			}
			$gefunden = false;
			foreach ( $liste as &$e ) {
				if ( $id && $e['id'] === $id ) {
					$e        = array( 'id' => $id, 'b' => $b, 'k' => $k, 'e' => $t, 'bild' => $bild, 'link' => $link );
					$gefunden = true;
				}
			}
			unset( $e );
			if ( ! $gefunden ) {
				$id      = 'c' . substr( md5( $b . microtime() ), 0, 8 );
				$liste[] = array( 'id' => $id, 'b' => $b, 'k' => $k, 'e' => $t, 'bild' => $bild, 'link' => $link );
				$msg     = 'comp_upload' === $msg ? $msg : 'comp_neu';
			}
		}
		update_option( self::OPT, $liste, false );
		self::zurueck( $msg, $id );
	}

	private static function zurueck( $msg, $id ) {
		$url = wp_get_referer() ? wp_get_referer() : home_url( '/' );
		wp_safe_redirect( add_query_arg( 'hkl_msg', $msg, remove_query_arg( 'hkl_msg', strtok( $url, '#' ) ) ) . '#' . ( $id && 'comp_weg' !== $msg ? 'hkl-c-' . $id : 'hkl-comp' ) );
		exit;
	}

	/* ------------------------------------------------------------------ *
	 * Darstellung
	 * ------------------------------------------------------------------ */

	private static function formular( $e = null ) {
		$id  = $e ? $e['id'] : '';
		$pre = 'hkl-cf-' . ( $id ? $id : 'neu' ) . '-';
		$h   = '<form class="cf" method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="hkl_comp_speichern"><input type="hidden" name="id" value="' . esc_attr( $id ) . '">' . wp_nonce_field( 'hkl_comp', '_wpnonce', true, false );
		$h  .= '<div class="cf-z"><div><label for="' . $pre . 'b">Begriff</label><input id="' . $pre . 'b" name="begriff" required value="' . esc_attr( $e ? $e['b'] : '' ) . '"></div>';
		$h  .= '<div><label for="' . $pre . 'k">Kategorie</label><input id="' . $pre . 'k" name="kategorie" list="hkl-comp-kat" value="' . esc_attr( $e ? $e['k'] : '' ) . '" placeholder="z.B. Huten"></div></div>';
		$h  .= '<label for="' . $pre . 'e">Erklärung</label><textarea id="' . $pre . 'e" name="erklaerung" required>' . esc_textarea( $e ? $e['e'] : '' ) . '</textarea>';
		$h  .= '<div class="cf-z"><div><label for="' . $pre . 'i">Bild (Link) <small>optional, öffnet sich erst auf Klick</small></label><input id="' . $pre . 'i" name="bild" type="url" value="' . esc_attr( $e && ! empty( $e['bild'] ) ? $e['bild'] : '' ) . '" placeholder="https://…"></div>';
		$h  .= '<div><label for="' . $pre . 'f">… oder Bild hochladen</label><input id="' . $pre . 'f" name="bild_datei" type="file" accept="image/jpeg,image/png,image/webp,image/gif"></div></div>';
		$h  .= '<label for="' . $pre . 'l">Link, z. B. Video <small>optional</small></label><input id="' . $pre . 'l" name="link" type="url" value="' . esc_attr( $e && ! empty( $e['link'] ) ? $e['link'] : '' ) . '" placeholder="https://www.youtube.com/…">';
		$h  .= '<div class="cf-k"><button class="gruen">' . ( $id ? '💾 Speichern' : '➕ Begriff hinzufügen' ) . '</button>';
		if ( $id ) {
			$h .= '<button class="rot" name="loeschen" value="1" formnovalidate onclick="return confirm(\'Begriff «' . esc_js( $e['b'] ) . '» löschen?\')">🗑 Löschen</button>';
		}
		return $h . '</div></form>';
	}

	/** Kleine Knöpfe für Bild und Link neben dem Begriff. Bilder öffnen sich erst auf Klick. */
	private static function extras( $e ) {
		$h = '';
		if ( ! empty( $e['bild'] ) ) {
			$h .= ' <button type="button" class="x bild" data-bild="' . esc_url( $e['bild'] ) . '" data-titel="' . esc_attr( $e['b'] ) . '" title="Bild anzeigen" aria-label="Bild zu ' . esc_attr( $e['b'] ) . ' anzeigen">🖼️</button>';
		}
		if ( ! empty( $e['link'] ) ) {
			$video = preg_match( '#(youtube\.com|youtu\.be|vimeo\.com|instagram\.com|tiktok\.com|facebook\.com/.*/videos)#i', $e['link'] );
			$h    .= ' <a class="x" href="' . esc_url( $e['link'] ) . '" target="_blank" rel="noopener" title="' . ( $video ? 'Video öffnen' : 'Link öffnen' ) . '">' . ( $video ? '▶️' : '🔗' ) . '</a>';
		}
		return $h;
	}

	public static function shortcode() {
		if ( ! HKL_Bereich::ist_mitglied() ) {
			return HKL_Bereich::login_hinweis();
		}
		$liste = self::eintraege();
		$kats  = self::kategorien();
		foreach ( $liste as $e ) {
			if ( ! in_array( $e['k'], $kats, true ) ) {
				$kats[] = $e['k'];
			}
		}
		$darf = self::darf();
		$msg  = isset( $_GET['hkl_msg'] ) ? sanitize_key( $_GET['hkl_msg'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$meld = array(
			'comp_ok'    => array( 'Begriff gespeichert.', true ),
			'comp_neu'   => array( 'Begriff hinzugefügt.', true ),
			'comp_weg'   => array( 'Begriff gelöscht.', true ),
			'comp_fehlt' => array( 'Bitte Begriff und Erklärung ausfüllen.', false ),
			'comp_upload' => array( 'Gespeichert, aber das Bild konnte nicht hochgeladen werden (JPG, PNG, WebP oder GIF).', false ),
		);

		$h  = '<div class="hkl-comp" id="hkl-comp"><style>
.hkl-comp{color:#1f1f1f}.hkl-comp *{box-sizing:border-box}
.hkl-comp .einl{background:#f6f8fa;border-radius:8px;padding:12px 14px;margin:0 0 14px;font-size:.95em}
.hkl-comp .werk{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin:0 0 14px}
.hkl-comp .werk input[type=search]{flex:1;min-width:200px;padding:8px 10px;border:1px solid #bbb;border-radius:20px;font-size:1em;background:#fff;color:#1f1f1f}
.hkl-comp .chips{display:flex;flex-wrap:wrap;gap:6px;margin:0 0 16px}
.hkl-comp .chips button{background:#fff!important;color:#1f1f1f!important;border:1px solid #bbb!important;border-radius:16px;padding:4px 12px;font-size:.86em;cursor:pointer}
.hkl-comp .chips button.an{background:#1d2228!important;color:#fff!important;border-color:#1d2228!important}
.hkl-comp h3{margin:1.4em 0 .5em;font-size:1.1em;border-bottom:2px solid #d4a017;padding-bottom:4px}
.hkl-comp .eintrag{background:#fff;border:1px solid #e3e3e3;border-radius:8px;padding:10px 14px;margin:0 0 8px}
.hkl-comp .eintrag dt{font-weight:700;font-size:1.02em}.hkl-comp .eintrag dd{margin:3px 0 0;line-height:1.5}
.hkl-comp .eintrag:target{outline:3px solid #1565c0}
.hkl-comp details.bearb>summary{cursor:pointer;font-size:.82em;color:#1565c0;margin-top:6px;list-style:none}.hkl-comp details.bearb>summary::-webkit-details-marker{display:none}
.hkl-comp .cf label{display:block;font-size:.82em;font-weight:600;margin:8px 0 3px}.hkl-comp .cf input,.hkl-comp .cf textarea{width:100%;padding:6px 8px;border:1px solid #bbb;border-radius:6px;font:inherit;background:#fff;color:#1f1f1f}.hkl-comp .cf textarea{min-height:80px}
.hkl-comp .cf-z{display:grid;grid-template-columns:2fr 1fr;gap:10px}@media(max-width:600px){.hkl-comp .cf-z{grid-template-columns:1fr}}
.hkl-comp .cf-k{display:flex;gap:8px;margin-top:10px}.hkl-comp .cf-k button{border-radius:6px;padding:6px 12px;cursor:pointer;font-size:.88em;border:0}.hkl-comp .cf-k .gruen{background:#2e7d32!important;color:#fff!important}.hkl-comp .cf-k .rot{background:#fff!important;color:#c62828!important;border:1px solid #c62828!important}
.hkl-comp .vs{background:#fff8e6;border:1px solid #f0d58a;border-radius:8px;padding:10px 12px;margin:0 0 16px}.hkl-comp .vs>summary{cursor:pointer;font-weight:700}
.hkl-comp .msg{background:#eef6ee;border:1px solid #b9dcb9;border-radius:6px;padding:8px 12px;margin-bottom:12px}.hkl-comp .msg.f{background:#fdecea;border-color:#f5c2c0}
.hkl-comp .leer{color:#666;font-style:italic}
.hkl-comp .x{display:inline-flex;align-items:center;justify-content:center;width:28px;height:24px;margin-left:4px;vertical-align:1px;border:1px solid #ccc!important;border-radius:12px;background:#f6f6f6!important;font-size:.8em;text-decoration:none!important;cursor:pointer;padding:0;line-height:1}
.hkl-comp .x:hover{background:#e8f0fb!important;border-color:#1565c0!important}
.hkl-comp dialog{border:0;border-radius:10px;padding:0;max-width:min(92vw,900px);background:#111;box-shadow:0 10px 40px rgba(0,0,0,.5)}.hkl-comp dialog::backdrop{background:rgba(0,0,0,.75)}
.hkl-comp dialog img{display:block;max-width:100%;max-height:80vh;margin:0 auto}.hkl-comp dialog .kopf{display:flex;justify-content:space-between;align-items:center;gap:10px;color:#fff;padding:8px 12px;font-weight:600}.hkl-comp dialog .kopf button{background:#fff!important;color:#111!important;border:0;border-radius:14px;padding:3px 10px;cursor:pointer}
</style>';
		if ( isset( $meld[ $msg ] ) ) {
			$h .= '<div class="msg' . ( $meld[ $msg ][1] ? '' : ' f' ) . '">' . esc_html( $meld[ $msg ][0] ) . '</div>';
		}
		$h .= '<div class="einl">Die wichtigsten Begriffe aus der Fechtlehre von <strong>Johannes Liechtenauer</strong> (14. Jahrhundert), wie sie in den Merkversen und ihren Glossen überliefert sind, dazu gängige moderne Begriffe aus dem HEMA-Training. Kurz erklärt, als Nachschlagewerk fürs Training.</div>';
		if ( $darf ) {
			$h .= '<details class="vs"><summary>➕ Neuen Begriff erfassen (Vorstand)</summary>' . self::formular() . '</details>';
			$h .= '<datalist id="hkl-comp-kat">';
			foreach ( $kats as $k ) {
				$h .= '<option value="' . esc_attr( $k ) . '">';
			}
			$h .= '</datalist>';
		}
		$h .= '<div class="werk"><input type="search" id="hkl-comp-such" placeholder="🔍 Begriff oder Erklärung suchen …" aria-label="Suchen"></div>';
		$h .= '<div class="chips" role="group" aria-label="Kategorie"><button type="button" class="an" data-k="">Alle (' . count( $liste ) . ')</button>';
		foreach ( $kats as $k ) {
			$n = count( array_filter( $liste, function ( $e ) use ( $k ) { return $e['k'] === $k; } ) );
			if ( $n ) {
				$h .= '<button type="button" data-k="' . esc_attr( $k ) . '">' . esc_html( $k ) . ' (' . $n . ')</button>';
			}
		}
		$h .= '</div>';
		foreach ( $kats as $k ) {
			$in = array_values( array_filter( $liste, function ( $e ) use ( $k ) { return $e['k'] === $k; } ) );
			if ( ! $in ) {
				continue;
			}
			usort( $in, function ( $a, $b ) { return strcasecmp( remove_accents( $a['b'] ), remove_accents( $b['b'] ) ); } );
			$h .= '<section class="kat" data-k="' . esc_attr( $k ) . '"><h3>' . esc_html( $k ) . '</h3><dl>';
			foreach ( $in as $e ) {
				$h .= '<div class="eintrag" id="hkl-c-' . esc_attr( $e['id'] ) . '" data-such="' . esc_attr( mb_strtolower( $e['b'] . ' ' . $e['e'] ) ) . '"><dt>' . esc_html( $e['b'] ) . self::extras( $e ) . '</dt><dd>' . esc_html( $e['e'] ) . '</dd>';
				if ( $darf ) {
					$h .= '<details class="bearb"><summary>✏️ bearbeiten</summary>' . self::formular( $e ) . '</details>';
				}
				$h .= '</div>';
			}
			$h .= '</dl></section>';
		}
		$h .= '<p class="leer" id="hkl-comp-leer" hidden>Kein Begriff gefunden.</p>';
		$h .= '<dialog id="hkl-comp-dlg"><div class="kopf"><span></span><button type="button" autofocus>✕ Schliessen</button></div><img alt="" referrerpolicy="no-referrer"></dialog>';
		$h .= '<script>(function(){var r=document.getElementById("hkl-comp"),s=document.getElementById("hkl-comp-such"),kat="";'
			. 'function f(){var q=s.value.toLowerCase().trim(),tr=0;r.querySelectorAll("section.kat").forEach(function(sec){var z=0;sec.querySelectorAll(".eintrag").forEach(function(e){var ok=(!q||e.dataset.such.indexOf(q)>=0)&&(!kat||sec.dataset.k===kat);e.hidden=!ok;if(ok)z++;});sec.hidden=!z;tr+=z;});document.getElementById("hkl-comp-leer").hidden=tr>0;}'
			. 'var d=document.getElementById("hkl-comp-dlg");d.querySelector("button").addEventListener("click",function(){d.close();});d.addEventListener("click",function(e){if(e.target===d)d.close();});'
			. 'r.querySelectorAll("button.bild").forEach(function(b){b.addEventListener("click",function(){d.querySelector("img").src=b.dataset.bild;d.querySelector("img").alt=b.dataset.titel;d.querySelector(".kopf span").textContent=b.dataset.titel;d.showModal();});});'
			. 's.addEventListener("input",f);r.querySelectorAll(".chips button").forEach(function(b){b.addEventListener("click",function(){kat=b.dataset.k;r.querySelectorAll(".chips button").forEach(function(x){x.classList.toggle("an",x===b);});f();});});})();</script>';
		return $h . '</div>';
	}
}
