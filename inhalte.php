<?php
/**
 * Bibliothek (Dokumente, Links) und Shop (Produktliste ohne Warenkorb), beide vom Vorstand gepflegt
 * und nur für Mitglieder sichtbar: [hkl_bibliothek], [hkl_shop].
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class HKL_Inhalte {

	const DOK      = 'hkl_dokument';
	const RUBRIK   = 'hkl_rubrik';
	const PRODUKT  = 'hkl_produkt';
	const OPT_SHOP = 'hkl_shop_hinweis';
	const OPT_MAIL = 'hkl_shop_mail';
	const MAIL_STD = 'schwertkampf.luzern@gmail.com';

	public static function tab_res() {
		global $wpdb;
		return $wpdb->prefix . 'hkl_reservationen';
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$t = self::tab_res();
		dbDelta(
			"CREATE TABLE {$t} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				produkt_id bigint(20) unsigned NOT NULL,
				user_id bigint(20) unsigned NOT NULL,
				variante varchar(100) NOT NULL DEFAULT '',
				menge int(11) NOT NULL DEFAULT 1,
				nachricht text NULL,
				status varchar(20) NOT NULL DEFAULT 'offen',
				posten_id bigint(20) unsigned NULL,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY status (status),
				KEY user_id (user_id)
			) {$wpdb->get_charset_collate()};"
		);
		if ( 'Interesse? Sprich uns im Training an oder schreib dem Vorstand. Bestellte Artikel bringen wir ins Training mit, bezahlt wird per QR-Rechnung oder TWINT.' === get_option( self::OPT_SHOP ) ) {
			update_option( self::OPT_SHOP, 'Artikel reservieren: Menge wählen und Anfrage senden. Der Vorstand bestätigt die Reservation, die Rechnung erscheint danach unter «Meine Zahlungen». Abholung im Training.' );
		}
		if ( false === get_option( self::OPT_MAIL ) ) {
			update_option( self::OPT_MAIL, self::MAIL_STD );
		}
		self::alle_schuetzen();
	}

	public static function darf_shop() {
		return current_user_can( 'edit_others_hkl_produkts' );
	}

	public static function caps() {
		$caps = array();
		foreach ( array( 'hkl_dokuments', 'hkl_produkts' ) as $p ) {
			foreach ( array( 'edit_%s', 'edit_others_%s', 'edit_published_%s', 'edit_private_%s', 'publish_%s', 'read_private_%s', 'delete_%s', 'delete_others_%s', 'delete_published_%s', 'delete_private_%s' ) as $c ) {
				$caps[] = sprintf( $c, $p );
			}
		}
		$caps[] = 'upload_files';
		return $caps;
	}

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'after_setup_theme', array( __CLASS__, 'thumbnails' ), 99 );
		add_action( 'add_meta_boxes', array( __CLASS__, 'meta_boxes' ) );
		add_action( 'save_post_' . self::DOK, array( __CLASS__, 'save_dok' ) );
		add_action( 'save_post_' . self::PRODUKT, array( __CLASS__, 'save_produkt' ) );
		add_filter( 'manage_' . self::PRODUKT . '_posts_columns', array( __CLASS__, 'produkt_spalten' ) );
		add_action( 'manage_' . self::PRODUKT . '_posts_custom_column', array( __CLASS__, 'produkt_spalte' ), 10, 2 );
		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ) );
		add_action( 'admin_post_hkl_shop_hinweis', array( __CLASS__, 'handle_hinweis' ) );
		add_shortcode( 'hkl_bibliothek', array( __CLASS__, 'shortcode_bibliothek' ) );
		add_shortcode( 'hkl_shop', array( __CLASS__, 'shortcode_shop' ) );
		add_action( 'admin_post_hkl_reservieren', array( __CLASS__, 'handle_reservieren' ) );
		add_action( 'admin_post_hkl_reservation', array( __CLASS__, 'handle_reservation' ) );
		add_action( 'admin_post_hkl_bestand', array( __CLASS__, 'handle_bestand' ) );
		add_action( 'admin_post_hkl_res_erhalten', array( __CLASS__, 'handle_erhalten' ) );
		add_action( 'template_redirect', array( __CLASS__, 'lesen' ) );
		add_action( 'template_redirect', array( __CLASS__, 'leser' ) );
	}

	/** Ist das Dokument «nur lesen»? (Standard: ja) */
	public static function nur_lesen( $id ) {
		return '0' !== get_post_meta( $id, '_hkl_nur_lesen', true );
	}

	/** Pfad einer Datei aus der eigenen Mediathek, sonst ''. */
	private static function lokale_datei( $url ) {
		$up   = wp_get_upload_dir();
		$base = preg_replace( '#^https?:#', '', $up['baseurl'] );
		$rel  = preg_replace( '#^https?:#', '', (string) $url );
		if ( 0 !== strpos( $rel, $base . '/' ) ) {
			return '';
		}
		$pfad = realpath( $up['basedir'] . substr( strtok( $rel, '?#' ), strlen( $base ) ) );
		return ( $pfad && 0 === strpos( $pfad, realpath( $up['basedir'] ) ) && is_file( $pfad ) ) ? $pfad : '';
	}

	/** Geschützter Ordner (direkter Zugriff gesperrt). */
	const ORDNER = 'hkl-geschuetzt';

	/** Legt den geschützten Ordner an und sperrt ihn gegen direkten Aufruf. */
	public static function schutz_ordner() {
		$up  = wp_get_upload_dir();
		$dir = trailingslashit( $up['basedir'] ) . self::ORDNER;
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		$ht = "# HKL Trainings: kein direkter Zugriff\n<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n\tOrder allow,deny\n\tDeny from all\n</IfModule>\nOptions -Indexes\n";
		if ( ! file_exists( $dir . '/.htaccess' ) || file_get_contents( $dir . '/.htaccess' ) !== $ht ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
			file_put_contents( $dir . '/.htaccess', $ht ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		if ( ! file_exists( $dir . '/index.php' ) ) {
			file_put_contents( $dir . '/index.php', "<?php\n// Stille ist Gold.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		return $dir;
	}

	/**
	 * Verschiebt das PDF eines «Nur lesen»-Dokuments in den geschützten Ordner
	 * (mit zufälligem Namenszusatz) und passt Mediathek und Dokument an.
	 */
	public static function schuetzen( $id ) {
		if ( ! self::nur_lesen( $id ) ) {
			return false;
		}
		$url = (string) get_post_meta( $id, '_hkl_url', true );
		if ( '' === $url ) {
			// PDF-Link steht in der Beschreibung statt im Feld «Adresse»: übernehmen und Link aus dem Text entfernen.
			$post = get_post( $id );
			if ( $post && preg_match_all( '#<a\s[^>]*href=["\']([^"\']+\.pdf)(?:[?\#][^"\']*)?["\'][^>]*>.*?</a>#is', $post->post_content, $treffer, PREG_SET_ORDER ) ) {
				foreach ( $treffer as $t ) {
					if ( self::lokale_datei( $t[1] ) ) {
						global $wpdb;
						$url    = $t[1];
						$inhalt = trim( str_replace( $t[0], '', $post->post_content ) );
						$wpdb->update( $wpdb->posts, array( 'post_content' => $inhalt ), array( 'ID' => $id ) );
						clean_post_cache( $id );
						update_post_meta( $id, '_hkl_url', esc_url_raw( $url ) );
						break;
					}
				}
			}
		}
		$pfad = self::lokale_datei( $url );
		if ( ! $pfad || 'pdf' !== strtolower( pathinfo( $pfad, PATHINFO_EXTENSION ) ) ) {
			return false;
		}
		$dir = self::schutz_ordner();
		if ( 0 === strpos( $pfad, realpath( $dir ) . DIRECTORY_SEPARATOR ) ) {
			return false; // schon geschützt
		}
		$name = pathinfo( $pfad, PATHINFO_FILENAME ) . '-' . strtolower( wp_generate_password( 12, false ) ) . '.pdf';
		$ziel = $dir . '/' . $name;
		if ( ! @rename( $pfad, $ziel ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
			return false;
		}
		$up      = wp_get_upload_dir();
		$neu_url = trailingslashit( $up['baseurl'] ) . self::ORDNER . '/' . $name;
		$att     = attachment_url_to_postid( $url );
		if ( $att ) {
			update_post_meta( $att, '_wp_attached_file', self::ORDNER . '/' . $name );
			wp_update_post( array( 'ID' => $att, 'guid' => $neu_url ) );
			// Vorschaubilder der ersten Seite entfernen (würden den Inhalt zeigen).
			$meta = wp_get_attachment_metadata( $att );
			if ( is_array( $meta ) && ! empty( $meta['sizes'] ) ) {
				foreach ( $meta['sizes'] as $gr ) {
					if ( ! empty( $gr['file'] ) ) {
						@unlink( dirname( $pfad ) . '/' . $gr['file'] ); // phpcs:ignore
					}
				}
				unset( $meta['sizes'] );
				wp_update_attachment_metadata( $att, $meta );
			}
		}
		update_post_meta( $id, '_hkl_url', esc_url_raw( $neu_url ) );
		return true;
	}

	/** Alle bestehenden «Nur lesen»-PDFs schützen (beim Update). */
	public static function alle_schuetzen() {
		self::schutz_ordner();
		$ids = get_posts( array( 'post_type' => self::DOK, 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) );
		$n   = 0;
		foreach ( $ids as $id ) {
			$n += self::schuetzen( $id ) ? 1 : 0;
		}
		return $n;
	}

	/** Adresse des Lesers (eigene Seite mit PDF.js, ohne Download und Druck). */
	public static function leser_url( $id ) {
		return add_query_arg( array( 'hkl_leser' => (int) $id ), home_url( '/' ) );
	}

	/** Darf der aktuelle Besucher dieses Dokument lesen? */
	private static function darf_lesen( $id ) {
		return HKL_Bereich::ist_mitglied() && self::DOK === get_post_type( $id ) && 'publish' === get_post_status( $id );
	}

	/** Liefert die PDF-Daten an den Leser: nur eingeloggt, nur mit gültigem Schlüssel, nicht als direkter Seitenaufruf. */
	public static function lesen() {
		if ( empty( $_GET['hkl_lesen'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$id    = (int) $_GET['hkl_lesen']; // phpcs:ignore WordPress.Security.NonceVerification
		$ziel  = isset( $_SERVER['HTTP_SEC_FETCH_DEST'] ) ? sanitize_key( wp_unslash( $_SERVER['HTTP_SEC_FETCH_DEST'] ) ) : '';
		$nonce = isset( $_GET['k'] ) ? sanitize_key( wp_unslash( $_GET['k'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! self::darf_lesen( $id ) || ! wp_verify_nonce( $nonce, 'hkl_lesen_' . $id ) || ( $ziel && 'empty' !== $ziel ) ) {
			status_header( 403 );
			exit( 'Nur für eingeloggte Mitglieder, im Leser der Bibliothek.' );
		}
		$pfad = self::lokale_datei( get_post_meta( $id, '_hkl_url', true ) );
		if ( ! $pfad || 'pdf' !== strtolower( pathinfo( $pfad, PATHINFO_EXTENSION ) ) ) {
			status_header( 404 );
			exit( 'Datei nicht gefunden.' );
		}
		nocache_headers();
		header( 'Content-Type: application/octet-stream' );
		header( 'Content-Length: ' . filesize( $pfad ) );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Cache-Control: private, no-store' );
		readfile( $pfad ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}

	/** Eigene Leser-Seite: zeigt das PDF seitenweise als Bild (PDF.js), ohne Download- oder Druckknopf. */
	public static function leser() {
		if ( empty( $_GET['hkl_leser'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$id = (int) $_GET['hkl_leser']; // phpcs:ignore WordPress.Security.NonceVerification
		// Optimierungs-Plugins (Autoptimize u.ä.) dürfen diese Seite nicht umbauen.
		add_filter( 'autoptimize_filter_noptimize', '__return_true' );
		foreach ( array( 'DONOTMINIFY', 'DONOTCACHEPAGE', 'DONOTROCKETOPTIMIZE' ) as $k ) {
			if ( ! defined( $k ) ) {
				define( $k, true );
			}
		}
		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Cache-Control: private, no-store' );
		if ( ! self::darf_lesen( $id ) ) {
			status_header( 403 );
			exit( 'Nur für eingeloggte Mitglieder.' );
		}
		$daten = add_query_arg( array( 'hkl_lesen' => $id, 'k' => wp_create_nonce( 'hkl_lesen_' . $id ) ), home_url( '/' ) );
		$js    = plugins_url( 'assets/pdfjs/', HKL_TRAININGS_FILE );
		header( 'Content-Type: text/html; charset=utf-8' );
		?><!DOCTYPE html>
<html lang="de-CH"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">
<title><?php echo esc_html( get_the_title( $id ) ); ?></title>
<style>
html,body{margin:0;background:#525659;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;-webkit-user-select:none;user-select:none;-webkit-touch-callout:none}
#leiste{position:sticky;top:0;z-index:3;display:flex;flex-wrap:wrap;gap:6px;align-items:center;justify-content:center;padding:6px;background:#2b2e31;color:#fff;font-size:14px}
#leiste button{background:#444a50;color:#fff;border:0;border-radius:6px;padding:6px 11px;font-size:15px;cursor:pointer}
#leiste button:hover{background:#5b636b}
#leiste button:disabled{opacity:.4;cursor:default}
.gruppe{display:flex;gap:6px;align-items:center}
#q{width:170px;max-width:42vw;padding:6px 9px;border-radius:6px;border:0;font-size:15px;-webkit-user-select:text;user-select:text}
#treffer{min-width:64px;text-align:center;font-size:13px;color:#ddd}
#liste{display:none;position:sticky;top:46px;z-index:2;max-height:38vh;overflow:auto;background:#fff;margin:0 auto;max-width:1000px;box-shadow:0 2px 8px rgba(0,0,0,.5);font-size:14px}
#liste.offen{display:block}
#liste button{display:block;width:100%;text-align:left;border:0;border-bottom:1px solid #eee;background:#fff;padding:8px 12px;cursor:pointer;font:inherit;color:#222}
#liste button:hover,#liste button.akt{background:#fff6c7}
#liste b{color:#1565c0;margin-right:6px}
#liste mark{background:#ffe066;padding:0}
#seiten{padding:10px 0 30px}
.box{position:relative;margin:0 auto 10px;background:#fff;box-shadow:0 1px 4px rgba(0,0,0,.4)}
.seite{display:block;max-width:none}
.mk{position:absolute;background:rgba(255,214,0,.42);border-radius:2px;pointer-events:none;mix-blend-mode:multiply}
.mk.akt{background:rgba(255,120,0,.55);outline:2px solid #ff7800}
#info{color:#fff;text-align:center;padding:30px 10px}
#vb-aus{display:none;position:fixed;top:10px;right:10px;z-index:5;background:rgba(43,46,49,.85);color:#fff;border:0;border-radius:20px;padding:8px 14px;font-size:15px;cursor:pointer}
body.vb #leiste,body.vb #liste{display:none!important}
body.vb #vb-aus{display:block}
body.vb #seiten{padding-top:0}
.wz{position:fixed;bottom:6px;right:10px;color:rgba(255,255,255,.55);font-size:11px;pointer-events:none}
@media print{body{display:none!important}}
</style></head>
<body oncontextmenu="return false" ondragstart="return false">
<div id="leiste">
<span class="gruppe"><button type="button" id="minus" aria-label="Verkleinern">−</button><span id="zoom">100%</span><button type="button" id="plus" aria-label="Vergrössern">+</button><span id="nr" style="margin-left:6px"></span><button type="button" id="vollbild" aria-label="Vollbild" title="Vollbild">⛶ Vollbild</button></span>
<form class="gruppe" id="suche" role="search" onsubmit="return false"><input type="search" id="q" placeholder="🔍 Im Buch suchen" autocomplete="off" enterkeyhint="search"><button type="button" id="zurueck" aria-label="Vorheriger Treffer" disabled>‹</button><span id="treffer"></span><button type="button" id="weiter" aria-label="Nächster Treffer" disabled>›</button></form>
</div>
<div id="liste" role="listbox"></div>
<button type="button" id="vb-aus">✕ Vollbild beenden</button>
<div id="seiten"><div id="info">Dokument wird geladen …</div></div>
<div class="wz">Nur für Mitglieder · nicht weitergeben</div>
<script>
(function(){
var d=document,h=d.documentElement,b=d.getElementById('vollbild'),aus=d.getElementById('vb-aus');
var api=h.requestFullscreen?'requestFullscreen':(h.webkitRequestFullscreen?'webkitRequestFullscreen':'');
var an=function(){return d.fullscreenElement||d.webkitFullscreenElement;};
var raus=function(){(d.exitFullscreen||d.webkitExitFullscreen).call(d);};
var vonAussen=/[?&]vb=1/.test(location.search);
function text(){b.textContent=an()?'✕ Vollbild':'⛶ Vollbild';}
if(vonAussen){d.body.classList.add('vb');}
b.onclick=function(){
  if(api&&(d.fullscreenEnabled||d.webkitFullscreenEnabled)){if(an())raus();else{var r=h[api]();if(r&&r.catch)r.catch(function(){d.body.classList.add('vb');});}return;}
  if(window.top!==window){try{window.top.location.href=location.href+(location.search?'&':'?')+'vb=1';return;}catch(e){}}
  d.body.classList.add('vb');window.scrollBy(0,1);
};
aus.onclick=function(){if(an())raus();d.body.classList.remove('vb');if(vonAussen&&history.length>1)history.back();};
d.addEventListener('fullscreenchange',text);d.addEventListener('webkitfullscreenchange',text);
})();
</script>
<script src="<?php echo esc_url( $js . 'pdf.min.js' ); ?>"></script>
<script>
(function start(versuch){
if(!window.pdfjsLib&&(versuch||0)<40){return setTimeout(function(){start((versuch||0)+1);},150);}
var lib=window.pdfjsLib, box=document.getElementById('seiten'), info=document.getElementById('info'), faktor=1, doc=null, gen=0, seiten=[];
if(!lib){info.textContent='Der Leser konnte nicht geladen werden.';return;}
lib.GlobalWorkerOptions.workerSrc=<?php echo wp_json_encode( $js . 'pdf.worker.min.js' ); ?>;
window.addEventListener('keydown',function(e){if((e.ctrlKey||e.metaKey)&&/^[psu]$/i.test(e.key)){e.preventDefault();}if((e.ctrlKey||e.metaKey)&&/^f$/i.test(e.key)){e.preventDefault();q.focus();q.select();}});
function zeichnen(){
  var g=++gen; box.innerHTML=''; seiten=[]; var breite=Math.min(box.clientWidth-16,1000), dpr=Math.min(window.devicePixelRatio||1,2);
  document.getElementById('zoom').textContent=Math.round(faktor*100)+'%';
  for(var i=1;i<=doc.numPages;i++){(function(n){
    var b=document.createElement('div'); b.className='box'; b.dataset.n=n;
    var c=document.createElement('canvas'); c.className='seite'; b.appendChild(c); box.appendChild(b); seiten[n]=b;
    doc.getPage(n).then(function(p){
      if(g!==gen)return;
      var v0=p.getViewport({scale:1}), sk=breite/v0.width*faktor, v=p.getViewport({scale:sk*dpr});
      c.width=v.width;c.height=v.height;b.style.width=(v.width/dpr)+'px';b.style.height=(v.height/dpr)+'px';c.style.width='100%';c.style.height='100%';
      b._p=p;b._v=v;b._css=p.getViewport({scale:sk});beob.observe(b);marken(n);
    });
  })(i);}
}
function malen(b){if(b._fertig)return;b._fertig=1;b._p.render({canvasContext:b.firstChild.getContext('2d'),viewport:b._v});}
var beob=('IntersectionObserver' in window)?new IntersectionObserver(function(es){es.forEach(function(e){var b=e.target;if(e.isIntersecting){document.getElementById('nr').textContent='Seite '+b.dataset.n+' / '+doc.numPages;malen(b);}});},{rootMargin:'600px 0px'}):{observe:malen};
document.getElementById('plus').onclick=function(){faktor=Math.min(3,faktor+0.25);zeichnen();};
document.getElementById('minus').onclick=function(){faktor=Math.max(0.5,faktor-0.25);zeichnen();};
var rt;window.addEventListener('resize',function(){clearTimeout(rt);rt=setTimeout(function(){if(doc)zeichnen();},250);});

/* ---- Suche ---- */
var q=document.getElementById('q'), liste=document.getElementById('liste'), anz=document.getElementById('treffer'), texte=null, treffer=[], akt=-1, st;
function norm(s){return s.normalize('NFD').replace(/[̀-ͯ]/g,'').toLowerCase().replace(/ß/g,'ss').replace(/[’‘`´]/g,"'").replace(/\s+/g,' ');}
function esc(s){return s.replace(/[&<>"]/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c];});}
function textLaden(){
  if(texte)return texte;
  var jobs=[];for(var i=1;i<=doc.numPages;i++){jobs.push(doc.getPage(i).then(function(p){return p.getTextContent().then(function(t){
    var roh='',teile=[];t.items.forEach(function(it){if(!it.str)return;var a=roh.length;roh+=it.str;teile.push({a:a,e:roh.length,it:it});roh+=it.hasEOL?' ':(/\s$/.test(it.str)?'':' ');});
    return {n:p.pageNumber,roh:roh,low:norm(roh),teile:teile};});}));}
  texte=Promise.all(jobs);return texte;
}
function suchen(){
  var w=norm(q.value.trim());treffer=[];akt=-1;
  if(w.length<2){liste.classList.remove('offen');liste.innerHTML='';anz.textContent='';knoepfe();alleMarken();return;}
  anz.textContent='…';
  textLaden().then(function(ts){
    if(norm(q.value.trim())!==w)return;
    ts.forEach(function(t){var i=t.low.indexOf(w);while(i>-1){treffer.push({n:t.n,a:i,e:i+w.length,t:t});i=t.low.indexOf(w,i+w.length);}});
    anz.textContent=treffer.length?treffer.length+' Treffer':'keine Treffer';
    var h='';treffer.slice(0,300).forEach(function(r,k){var s=Math.max(0,r.a-45),e=Math.min(r.t.roh.length,r.e+45);h+='<button type="button" data-k="'+k+'"><b>S. '+r.n+'</b>'+(s>0?'… ':'')+esc(r.t.roh.slice(s,r.a))+'<mark>'+esc(r.t.roh.slice(r.a,r.e))+'</mark>'+esc(r.t.roh.slice(r.e,e))+(e<r.t.roh.length?' …':'')+'</button>';});
    if(treffer.length>300)h+='<div style="padding:8px 12px;color:#666">… weitere '+(treffer.length-300)+' Treffer, bitte genauer suchen</div>';
    if(!treffer.length)h='<div style="padding:10px 12px;color:#666">Keine Treffer. Hinweis: Gescannte Seiten ohne Textebene (z.B. Titelbild) lassen sich nicht durchsuchen.</div>';
    liste.innerHTML=h;liste.classList.add('offen');knoepfe();alleMarken();
  });
}
function knoepfe(){document.getElementById('zurueck').disabled=document.getElementById('weiter').disabled=!treffer.length;}
function marken(n){
  var b=seiten[n];if(!b||!b._css)return;
  [].slice.call(b.querySelectorAll('.mk')).forEach(function(m){m.remove();});
  treffer.forEach(function(r,k){if(r.n!==n)return;
    r.t.teile.forEach(function(tl){if(tl.e<=r.a||tl.a>=r.e)return;
      var it=tl.it,len=Math.max(1,it.str.length),x0=(Math.max(r.a,tl.a)-tl.a)/len,x1=(Math.min(r.e,tl.e)-tl.a)/len;
      var m=lib.Util.transform(b._css.transform,it.transform),fh=Math.hypot(m[2],m[3]),bw=it.width*b._css.scale;
      var d=document.createElement('div');d.className='mk'+(k===akt?' akt':'');d.style.left=(m[4]+bw*x0)+'px';d.style.top=(m[5]-fh*0.9)+'px';d.style.width=Math.max(4,bw*(x1-x0))+'px';d.style.height=(fh*1.15)+'px';b.appendChild(d);});
  });
}
function alleMarken(){for(var n=1;n<seiten.length;n++){if(seiten[n])marken(n);}}
function springe(k){
  if(!treffer.length)return;akt=(k+treffer.length)%treffer.length;var r=treffer[akt],b=seiten[r.n];
  anz.textContent=(akt+1)+' / '+treffer.length;
  [].forEach.call(liste.querySelectorAll('button'),function(x){x.classList.toggle('akt',+x.dataset.k===akt);});
  alleMarken();
  if(b){malen(b);var mk=b.querySelector('.mk.akt');var ziel=mk?b.offsetTop+mk.offsetTop-(window.innerHeight/3):b.offsetTop-60;window.scrollTo({top:Math.max(0,ziel),behavior:'smooth'});}
}
q.addEventListener('input',function(){clearTimeout(st);st=setTimeout(suchen,250);});
q.addEventListener('keydown',function(e){if(e.key==='Enter'){e.preventDefault();if(treffer.length){springe(akt+(e.shiftKey?-1:1));liste.classList.remove('offen');}}if(e.key==='Escape'){q.value='';suchen();}});
q.addEventListener('focus',function(){if(treffer.length||liste.innerHTML)liste.classList.add('offen');});
document.getElementById('weiter').onclick=function(){springe(akt+1);liste.classList.remove('offen');};
document.getElementById('zurueck').onclick=function(){springe(akt-1);liste.classList.remove('offen');};
liste.addEventListener('click',function(e){var x=e.target.closest('button');if(!x)return;springe(+x.dataset.k);liste.classList.remove('offen');});
box.addEventListener('click',function(){liste.classList.remove('offen');});
function listeOben(){liste.style.top=document.getElementById('leiste').offsetHeight+'px';}listeOben();window.addEventListener('resize',listeOben);

fetch(<?php echo wp_json_encode( $daten ); ?>,{credentials:'same-origin',cache:'no-store'}).then(function(r){if(!r.ok)throw new Error(r.status);return r.arrayBuffer();})
 .then(function(b){return lib.getDocument({data:new Uint8Array(b),isEvalSupported:false}).promise;})
 .then(function(d){doc=d;zeichnen();})
 .catch(function(){info.textContent='Das Dokument konnte nicht geladen werden. Bitte Seite neu laden oder neu einloggen.';});
})(0);
</script>
</body></html>
		<?php
		exit;
	}

	public static function thumbnails() {
		if ( ! current_theme_supports( 'post-thumbnails' ) ) {
			add_theme_support( 'post-thumbnails', array( self::PRODUKT ) );
		}
	}

	public static function register() {
		$basis = array(
			'public'       => false,
			'show_ui'      => true,
			'show_in_menu' => true,
			'show_in_rest' => false, // nicht über die öffentliche Schnittstelle abrufbar
			'map_meta_cap' => true,
		);
		register_post_type(
			self::DOK,
			$basis + array(
				'labels'          => array(
					'name'          => 'Bibliothek',
					'singular_name' => 'Dokument',
					'add_new'       => 'Dokument hinzufügen',
					'add_new_item'  => 'Neues Dokument / neuer Link',
					'edit_item'     => 'Dokument bearbeiten',
					'all_items'     => 'Alle Dokumente',
					'not_found'     => 'Keine Dokumente gefunden',
				),
				'menu_icon'       => 'dashicons-book',
				'menu_position'   => 28,
				'supports'        => array( 'title', 'editor' ),
				'capability_type' => array( 'hkl_dokument', 'hkl_dokuments' ),
			)
		);
		register_taxonomy(
			self::RUBRIK,
			self::DOK,
			array(
				'labels'            => array( 'name' => 'Rubriken', 'singular_name' => 'Rubrik', 'add_new_item' => 'Neue Rubrik', 'menu_name' => 'Rubriken' ),
				'public'            => false,
				'show_ui'           => true,
				'show_admin_column' => true,
				'hierarchical'      => true,
				'rewrite'           => false,
				'capabilities'      => array(
					'manage_terms' => HKL_Trainings::CAP_VERW,
					'edit_terms'   => HKL_Trainings::CAP_VERW,
					'delete_terms' => HKL_Trainings::CAP_VERW,
					'assign_terms' => 'edit_hkl_dokuments',
				),
			)
		);
		register_post_type(
			self::PRODUKT,
			$basis + array(
				'labels'          => array(
					'name'               => 'Shop',
					'singular_name'      => 'Produkt',
					'add_new'            => 'Produkt hinzufügen',
					'add_new_item'       => 'Neues Produkt',
					'edit_item'          => 'Produkt bearbeiten',
					'all_items'          => 'Alle Produkte',
					'not_found'          => 'Keine Produkte gefunden',
					'featured_image'     => 'Produktbild',
					'set_featured_image' => 'Produktbild festlegen',
				),
				'menu_icon'       => 'dashicons-store',
				'menu_position'   => 29,
				'supports'        => array( 'title', 'editor', 'thumbnail', 'page-attributes' ),
				'capability_type' => array( 'hkl_produkt', 'hkl_produkts' ),
			)
		);
	}

	/* ------------------------------ Metaboxen ------------------------------ */

	public static function meta_boxes() {
		add_meta_box( 'hkl_dok', 'Datei oder Link', array( __CLASS__, 'box_dok' ), self::DOK, 'normal', 'high' );
		add_meta_box( 'hkl_produkt', 'Preis und Verfügbarkeit', array( __CLASS__, 'box_produkt' ), self::PRODUKT, 'normal', 'high' );
	}

	public static function box_dok( $post ) {
		wp_nonce_field( 'hkl_dok', 'hkl_dok_nonce' );
		?>
		<p><label for="hkl_dok_url"><strong>Adresse der Datei oder des Links</strong></label><br>
			<input type="url" class="large-text" id="hkl_dok_url" name="hkl_dok_url" value="<?php echo esc_attr( get_post_meta( $post->ID, '_hkl_url', true ) ); ?>" placeholder="https://…"></p>
		<p><label><input type="checkbox" name="hkl_nur_lesen" value="1" <?php checked( self::nur_lesen( $post->ID ) ); ?>> 📖 Nur zum Lesen anbieten (kein «Öffnen»-Link; PDFs aus der Mediathek werden in einen geschützten Ordner verschoben und nur im Leser des Mitgliederbereichs angezeigt, ohne Download und Druck)</label></p>
		<p class="description">Datei hochladen: oben im Editor «Dateien hinzufügen» klicken, Datei hochladen, dann bei «Datei-URL» auf «URL in Zwischenablage kopieren» und hier einfügen. Oder einen Link einfügen (z.B. Wiktenauer, YouTube, Google Drive). Der Text im Editor ist eine optionale Beschreibung.</p>
		<?php
	}

	public static function save_dok( $post_id ) {
		if ( ! isset( $_POST['hkl_dok_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['hkl_dok_nonce'] ), 'hkl_dok' ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		update_post_meta( $post_id, '_hkl_nur_lesen', empty( $_POST['hkl_nur_lesen'] ) ? '0' : '1' );
		update_post_meta( $post_id, '_hkl_url', esc_url_raw( wp_unslash( isset( $_POST['hkl_dok_url'] ) ? $_POST['hkl_dok_url'] : '' ) ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		self::schuetzen( $post_id );
	}

	public static function box_produkt( $post ) {
		wp_nonce_field( 'hkl_produkt', 'hkl_produkt_nonce' );
		$preis  = get_post_meta( $post->ID, '_hkl_preis', true );
		$var    = get_post_meta( $post->ID, '_hkl_varianten', true );
		$status = get_post_meta( $post->ID, '_hkl_lieferbar', true );
		$status = $status ? $status : 'ja';
		?>
		<table class="form-table">
			<tr><th><label for="hkl_preis">Preis (CHF)</label></th><td><input type="text" id="hkl_preis" name="hkl_preis" value="<?php echo esc_attr( $preis ); ?>" placeholder="z.B. 85.00 oder «ab 40.–»"></td></tr>
			<tr><th><label for="hkl_var">Grössen / Varianten</label></th><td><input type="text" class="regular-text" id="hkl_var" name="hkl_varianten" value="<?php echo esc_attr( $var ); ?>" placeholder="z.B. S, M, L, XL"></td></tr>
			<tr><th><label for="hkl_bestand">Stückzahl an Lager</label></th><td><input type="number" min="0" id="hkl_bestand" name="hkl_bestand" value="<?php echo esc_attr( get_post_meta( $post->ID, '_hkl_bestand', true ) ); ?>" style="width:90px"> <span class="description">leer = nicht zählen. Wird bei jeder bestätigten Reservation automatisch reduziert.</span></td></tr>
			<tr><th><label for="hkl_bild_url">Bild-Link</label></th><td><input type="url" class="regular-text" id="hkl_bild_url" name="hkl_bild_url" value="<?php echo esc_attr( get_post_meta( $post->ID, '_hkl_bild_url', true ) ); ?>" placeholder="https://…"> <span class="description">Bild beim Hersteller verlinken statt hochladen. Hat Vorrang vor dem Produktbild.</span></td></tr>
			<tr><th>Verfügbarkeit</th><td>
				<label><input type="radio" name="hkl_lieferbar" value="ja" <?php checked( $status, 'ja' ); ?>> An Lager</label><br>
				<label><input type="radio" name="hkl_lieferbar" value="bestellung" <?php checked( $status, 'bestellung' ); ?>> Auf Bestellung (Sammelbestellung)</label><br>
				<label><input type="radio" name="hkl_lieferbar" value="nein" <?php checked( $status, 'nein' ); ?>> Zurzeit nicht erhältlich</label>
			</td></tr>
		</table>
		<p class="description">Produktbild rechts unter «Produktbild festlegen». Reihenfolge im Shop über «Reihenfolge» (kleine Zahl = weiter vorne).</p>
		<?php
	}

	public static function save_produkt( $post_id ) {
		if ( ! isset( $_POST['hkl_produkt_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['hkl_produkt_nonce'] ), 'hkl_produkt' ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$p = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		update_post_meta( $post_id, '_hkl_preis', sanitize_text_field( isset( $p['hkl_preis'] ) ? $p['hkl_preis'] : '' ) );
		update_post_meta( $post_id, '_hkl_varianten', sanitize_text_field( isset( $p['hkl_varianten'] ) ? $p['hkl_varianten'] : '' ) );
		if ( isset( $p['hkl_bild_url'] ) ) {
			$bu = trim( (string) $p['hkl_bild_url'] );
			if ( '' === $bu ) {
				delete_post_meta( $post_id, '_hkl_bild_url' );
			} elseif ( $bu !== get_post_meta( $post_id, '_hkl_bild_url', true ) ) {
				$bu = HKL_Shop_Verwaltung::bild_aufloesen( $bu );
				if ( $bu ) {
					update_post_meta( $post_id, '_hkl_bild_url', $bu );
				}
			}
		}
		$l = isset( $p['hkl_lieferbar'] ) && in_array( $p['hkl_lieferbar'], array( 'ja', 'bestellung', 'nein' ), true ) ? $p['hkl_lieferbar'] : 'ja';
		update_post_meta( $post_id, '_hkl_lieferbar', $l );
		$b = isset( $p['hkl_bestand'] ) ? trim( (string) $p['hkl_bestand'] ) : '';
		update_post_meta( $post_id, '_hkl_bestand', '' === $b ? '' : (string) max( 0, (int) $b ) );
	}

	public static function produkt_spalten( $cols ) {
		$cols['hkl_preis'] = 'Preis';
		$cols['hkl_lief']  = 'Verfügbarkeit';
		$cols['hkl_best']  = 'Stück';
		return $cols;
	}

	public static function produkt_spalte( $col, $id ) {
		if ( 'hkl_preis' === $col ) {
			echo esc_html( self::preis( $id ) );
		} elseif ( 'hkl_lief' === $col ) {
			echo esc_html( self::lieferbar_text( $id ) );
		} elseif ( 'hkl_best' === $col ) {
			$b = self::bestand( $id );
			echo null === $b ? '–' : (int) $b;
		}
	}

	private static function preis( $id ) {
		$p = trim( (string) get_post_meta( $id, '_hkl_preis', true ) );
		if ( '' === $p ) {
			return '';
		}
		$n = str_replace( array( "'", ',' ), array( '', '.' ), $p );
		return is_numeric( $n ) ? HKL_Zahlungen::chf( $n ) : 'CHF ' . $p;
	}

	/** Stückzahl an Lager oder null (nicht gezählt). */
	public static function bestand( $id ) {
		$b = get_post_meta( $id, '_hkl_bestand', true );
		return ( '' === $b || false === $b ) ? null : (int) $b;
	}

	private static function preis_zahl( $id ) {
		$n = str_replace( array( "'", ',', 'CHF', ' ' ), array( '', '.', '', '' ), (string) get_post_meta( $id, '_hkl_preis', true ) );
		return is_numeric( $n ) ? (float) $n : null;
	}

	private static function shop_zurueck( $msg ) {
		$url = wp_get_referer() ? wp_get_referer() : ( HKL_Bereich::seite_url( 'shop' ) ? HKL_Bereich::seite_url( 'shop' ) : home_url( '/' ) );
		wp_safe_redirect( add_query_arg( 'hkl_msg', $msg, remove_query_arg( 'hkl_msg', strtok( $url, '#' ) ) ) . '#hkl-shop' );
		exit;
	}

	/** Mitglied schickt eine Reservationsanfrage. */
	public static function handle_reservieren() {
		global $wpdb;
		if ( ! HKL_Bereich::ist_mitglied() ) {
			wp_die( 'Keine Berechtigung.', '', array( 'response' => 403 ) );
		}
		$pid = isset( $_POST['produkt_id'] ) ? (int) $_POST['produkt_id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification
		check_admin_referer( 'hkl_reservieren_' . $pid );
		if ( self::PRODUKT !== get_post_type( $pid ) || 'publish' !== get_post_status( $pid ) || 'nein' === get_post_meta( $pid, '_hkl_lieferbar', true ) ) {
			self::shop_zurueck( 'res_nicht' );
		}
		$menge = max( 1, min( 50, isset( $_POST['menge'] ) ? (int) $_POST['menge'] : 1 ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$best  = self::bestand( $pid );
		$lief  = get_post_meta( $pid, '_hkl_lieferbar', true );
		if ( null !== $best && $menge > $best && 'bestellung' !== $lief ) {
			self::shop_zurueck( 'res_zuviel' );
		}
		$var = sanitize_text_field( wp_unslash( isset( $_POST['variante'] ) ? $_POST['variante'] : '' ) ); // phpcs:ignore WordPress.Security
		$txt = sanitize_textarea_field( wp_unslash( isset( $_POST['nachricht'] ) ? $_POST['nachricht'] : '' ) ); // phpcs:ignore WordPress.Security
		$u   = wp_get_current_user();
		$wpdb->insert(
			self::tab_res(),
			array(
				'produkt_id' => $pid,
				'user_id'    => $u->ID,
				'variante'   => mb_substr( $var, 0, 100 ),
				'menge'      => $menge,
				'nachricht'  => mb_substr( $txt, 0, 1000 ),
				'status'     => 'offen',
				'created_at' => current_time( 'mysql' ),
				'updated_at' => current_time( 'mysql' ),
			)
		);
		$an = (string) get_option( self::OPT_MAIL, self::MAIL_STD );
		if ( is_email( $an ) ) {
			$name  = trim( $u->first_name . ' ' . $u->last_name );
			$name  = $name ? $name : $u->display_name;
			$preis = self::preis_zahl( $pid );
			$text  = "Neue Reservationsanfrage im Shop:\n\n"
				. 'Mitglied: ' . $name . ' (' . $u->user_email . ")\n"
				. 'Artikel: ' . get_the_title( $pid ) . ( $var ? ' – ' . $var : '' ) . "\n"
				. 'Menge: ' . $menge . ( null !== $preis ? ' × ' . HKL_Zahlungen::chf( $preis ) . ' = ' . HKL_Zahlungen::chf( $preis * $menge ) : '' ) . "\n"
				. ( $txt ? 'Nachricht: ' . $txt . "\n" : '' )
				. "\nBestätigen oder ablehnen im Shop (als Vorstand eingeloggt):\n" . ( HKL_Bereich::seite_url( 'shop' ) ? HKL_Bereich::seite_url( 'shop' ) : home_url( '/' ) ) . "\n";
			wp_mail( $an, 'Shop-Anfrage: ' . get_the_title( $pid ) . ' (' . $name . ')', $text, array( 'Reply-To: ' . $name . ' <' . $u->user_email . '>' ) );
		}
		self::shop_zurueck( 'res_ok' );
	}

	/** Vorstand bestätigt (Stückzahl −, Rechnung als Posten) oder lehnt ab. */
	public static function handle_reservation() {
		global $wpdb;
		$id = isset( $_POST['id'] ) ? (int) $_POST['id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! self::darf_shop() ) {
			wp_die( 'Keine Berechtigung.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'hkl_reservation_' . $id );
		$t   = self::tab_res();
		$r   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB
		$was = isset( $_POST['was'] ) ? sanitize_key( $_POST['was'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! $r ) {
			self::shop_zurueck( 'res_fehlt' );
		}
		if ( 'bestaetigen' === $was && 'offen' === $r->status ) {
			$u      = get_userdata( (int) $r->user_id );
			$betrag = str_replace( array( "'", ',', ' ' ), array( '', '.', '' ), sanitize_text_field( wp_unslash( isset( $_POST['betrag'] ) ? $_POST['betrag'] : '' ) ) ); // phpcs:ignore WordPress.Security
			if ( ! $u || ! is_numeric( $betrag ) || (float) $betrag < 0 ) {
				self::shop_zurueck( 'res_betrag' );
			}
			$best = self::bestand( (int) $r->produkt_id );
			if ( null !== $best ) {
				update_post_meta( (int) $r->produkt_id, '_hkl_bestand', (string) max( 0, $best - (int) $r->menge ) );
			}
			$posten_id = null;
			if ( (float) $betrag > 0 ) {
				$zt  = HKL_Zahlungen::table();
				$bez = 'Shop: ' . get_the_title( (int) $r->produkt_id ) . ( $r->variante ? ' ' . $r->variante : '' ) . ( (int) $r->menge > 1 ? ' ×' . (int) $r->menge : '' ) . ' (R' . (int) $r->id . ')';
				$wpdb->insert(
					$zt,
					array(
						'email'       => strtolower( $u->user_email ),
						'bezeichnung' => mb_substr( $bez, 0, 190 ),
						'betrag'      => round( (float) $betrag, 2 ),
						'faellig'     => gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) . ' +30 days' ) ),
						'referenz'    => '',
						'notiz'       => 'Reservation vom ' . wp_date( 'd.m.Y', strtotime( get_gmt_from_date( $r->created_at ) ) ),
						'updated_at'  => current_time( 'mysql' ),
					)
				);
				$posten_id = (int) $wpdb->insert_id;
			}
			$wpdb->update( $t, array( 'status' => 'bestaetigt', 'posten_id' => $posten_id, 'updated_at' => current_time( 'mysql' ) ), array( 'id' => $id ) );
			self::shop_zurueck( 'res_bestaetigt' );
		} elseif ( 'ablehnen' === $was && 'offen' === $r->status ) {
			$wpdb->update( $t, array( 'status' => 'abgelehnt', 'updated_at' => current_time( 'mysql' ) ), array( 'id' => $id ) );
			self::shop_zurueck( 'res_abgelehnt' );
		} elseif ( 'erledigt' === $was ) {
			$wpdb->update( $t, array( 'status' => 'abgeholt', 'updated_at' => current_time( 'mysql' ) ), array( 'id' => $id ) );
			self::shop_zurueck( 'res_ok_v' );
		}
		self::shop_zurueck( 'res_fehlt' );
	}

	/** Mitglied bestätigt, dass es den Artikel erhalten hat. */
	public static function handle_erhalten() {
		global $wpdb;
		$id = isset( $_POST['id'] ) ? (int) $_POST['id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification
		check_admin_referer( 'hkl_res_erhalten_' . $id );
		$t = self::tab_res();
		$r = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB
		if ( ! $r || (int) $r->user_id !== get_current_user_id() || 'bestaetigt' !== $r->status ) {
			self::shop_zurueck( 'res_fehlt' );
		}
		$wpdb->update( $t, array( 'status' => 'abgeholt', 'nachricht' => trim( (string) $r->nachricht . "\n[Erhalt bestätigt durch Mitglied am " . current_time( 'd.m.Y' ) . ']' ), 'updated_at' => current_time( 'mysql' ) ), array( 'id' => $id ) );
		self::shop_zurueck( 'res_erhalten' );
	}

	public static function handle_bestand() {
		$pid = isset( $_POST['produkt_id'] ) ? (int) $_POST['produkt_id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! self::darf_shop() || ! current_user_can( 'edit_post', $pid ) ) {
			wp_die( 'Keine Berechtigung.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'hkl_bestand_' . $pid );
		$b = trim( sanitize_text_field( wp_unslash( isset( $_POST['bestand'] ) ? $_POST['bestand'] : '' ) ) ); // phpcs:ignore WordPress.Security
		update_post_meta( $pid, '_hkl_bestand', '' === $b ? '' : (string) max( 0, (int) $b ) );
		self::shop_zurueck( 'res_ok_v' );
	}

	public static function offene_anfragen() {
		global $wpdb;
		$t = self::tab_res();
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t} WHERE status = 'offen'" ); // phpcs:ignore WordPress.DB
	}

	private static function lieferbar_text( $id ) {
		$l = get_post_meta( $id, '_hkl_lieferbar', true );
		return 'nein' === $l ? 'Zurzeit nicht erhältlich' : ( 'bestellung' === $l ? 'Auf Bestellung' : 'An Lager' );
	}

	public static function admin_menu() {
		add_submenu_page( 'edit.php?post_type=' . self::PRODUKT, 'Hinweistext Shop', 'Hinweistext', 'edit_others_hkl_produkts', 'hkl-shop-hinweis', array( __CLASS__, 'page_hinweis' ) );
	}

	public static function page_hinweis() {
		?>
		<div class="wrap"><h1>Hinweistext Shop</h1>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="hkl_shop_hinweis"><?php wp_nonce_field( 'hkl_shop_hinweis' ); ?>
				<textarea name="hinweis" rows="4" class="large-text"><?php echo esc_textarea( get_option( self::OPT_SHOP, 'Artikel reservieren: Menge wählen und Anfrage senden. Der Vorstand bestätigt die Reservation, die Rechnung erscheint danach unter «Meine Zahlungen». Abholung im Training.' ) ); ?></textarea>
				<p class="description">Erscheint im Shop über den Produkten.</p>
				<p><label><strong>Reservationsanfragen per E-Mail an</strong><br><input type="email" name="mail" class="regular-text" value="<?php echo esc_attr( get_option( self::OPT_MAIL, self::MAIL_STD ) ); ?>"></label></p>
				<?php submit_button( 'Speichern' ); ?>
			</form></div>
		<?php
	}

	public static function handle_hinweis() {
		if ( ! current_user_can( 'edit_others_hkl_produkts' ) ) {
			wp_die( 'Keine Berechtigung.' );
		}
		check_admin_referer( 'hkl_shop_hinweis' );
		$mail = sanitize_email( wp_unslash( isset( $_POST['mail'] ) ? $_POST['mail'] : '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( is_email( $mail ) ) {
			update_option( self::OPT_MAIL, $mail );
		}
		update_option( self::OPT_SHOP, sanitize_textarea_field( wp_unslash( isset( $_POST['hinweis'] ) ? $_POST['hinweis'] : '' ) ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( ! empty( $_POST['frontend'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			self::shop_zurueck( 'sv_hinw' );
		}
		wp_safe_redirect( admin_url( 'edit.php?post_type=' . self::PRODUKT . '&page=hkl-shop-hinweis' ) );
		exit;
	}

	/* ------------------------------ Shortcodes ------------------------------ */

	private static function basis_css() {
		return '<style>.hkl-inh{color:#1f1f1f}.hkl-inh *{position:static!important;float:none!important}.hkl-inh .hkl-karte{background:#fff;color:#1f1f1f!important;border:1px solid #ddd;border-radius:10px;padding:14px 16px}.hkl-inh .hkl-karte *{color:inherit}.hkl-inh .hkl-karte a{color:#1565c0!important}.hkl-inh small,.hkl-inh .hkl-grau{color:#666!important}</style>';
	}

	/** Werkzeugleiste für den Vorstand (Links ins Dashboard). */
	private static function vs_leiste( $typ ) {
		$cap = self::DOK === $typ ? 'edit_hkl_dokuments' : 'edit_hkl_produkts';
		if ( ! current_user_can( $cap ) ) {
			return '';
		}
		$k   = 'display:inline-block;background:#1d2228;color:#fff!important;text-decoration:none;border-radius:6px;padding:7px 12px;font-size:.88em;font-weight:600';
		$k2  = 'display:inline-block;background:#e8e8e8;color:#1f1f1f!important;text-decoration:none;border-radius:6px;padding:7px 12px;font-size:.88em';
		$h   = '<div class="hkl-vs-leiste" style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;background:#fff8e6;border:1px solid #f0d58a;border-radius:8px;padding:10px 12px;margin:0 0 16px;color:#1f1f1f"><strong style="margin-right:4px">Vorstand:</strong>';
		if ( self::DOK === $typ ) {
			$h .= '<a style="' . $k . '" href="' . esc_url( admin_url( 'post-new.php?post_type=' . self::DOK ) ) . '">➕ Dokument / Link erfassen</a>';
			$h .= '<a style="' . $k2 . '" href="' . esc_url( admin_url( 'edit.php?post_type=' . self::DOK ) ) . '">Alle Dokumente verwalten</a>';
			if ( current_user_can( HKL_Trainings::CAP_VERW ) ) {
				$h .= '<a style="' . $k2 . '" href="' . esc_url( admin_url( 'edit-tags.php?taxonomy=' . self::RUBRIK . '&post_type=' . self::DOK ) ) . '">Rubriken</a>';
			}
		} else {
			$h .= '<a style="' . $k . '" href="' . esc_url( admin_url( 'post-new.php?post_type=' . self::PRODUKT ) ) . '">➕ Artikel erfassen</a>';
			$h .= '<a style="' . $k2 . '" href="' . esc_url( admin_url( 'edit.php?post_type=' . self::PRODUKT ) ) . '">Alle Artikel verwalten</a>';
			if ( current_user_can( 'edit_others_hkl_produkts' ) ) {
				$h .= '<a style="' . $k2 . '" href="' . esc_url( admin_url( 'edit.php?post_type=' . self::PRODUKT . '&page=hkl-shop-hinweis' ) ) . '">Hinweistext &amp; Mail</a>';
			}
		}
		return $h . '</div>';
	}

	private static function bearbeiten_link( $id ) {
		$url = current_user_can( 'edit_post', $id ) ? get_edit_post_link( $id ) : '';
		return $url ? ' <a href="' . esc_url( $url ) . '" style="font-size:.8em;font-weight:400">✏️ bearbeiten</a>' : '';
	}

	/** Vorschau-Adresse für PDF, Google Drive/Docs oder Bilder, sonst ''. */
	public static function vorschau_url( $url ) {
		if ( ! $url ) {
			return '';
		}
		if ( preg_match( '#https://drive\.google\.com/file/d/([\w-]+)#', $url, $m ) ) {
			return 'https://drive.google.com/file/d/' . $m[1] . '/preview';
		}
		if ( preg_match( '#https://drive\.google\.com/open\?id=([\w-]+)#', $url, $m ) ) {
			return 'https://drive.google.com/file/d/' . $m[1] . '/preview';
		}
		if ( preg_match( '#https://docs\.google\.com/(document|spreadsheets|presentation)/d/([\w-]+)#', $url, $m ) ) {
			return 'https://docs.google.com/' . $m[1] . '/d/' . $m[2] . '/preview';
		}
		$ext = strtolower( pathinfo( (string) wp_parse_url( $url, PHP_URL_PATH ), PATHINFO_EXTENSION ) );
		if ( 'pdf' === $ext ) {
			return $url . '#view=FitH';
		}
		return in_array( $ext, array( 'jpg', 'jpeg', 'png', 'gif', 'webp' ), true ) ? $url : '';
	}

	/** [hkl_bibliothek] – Liste aller Dokumente (nach Rubrik), Suche und eingeblendete Vorschau. */
	/** Reiter oben in der Bibliothek: Compendium (Start) | Bücher & Dokumente. */
	private static function bib_reiter( $comp ) {
		$url = HKL_Bereich::seite_url( 'bibliothek' );
		$url = $url ? $url : get_permalink();
		$k   = 'display:inline-block;padding:8px 14px;font-size:.95em;text-decoration:none!important;border:1px solid #ddd;border-bottom:0;border-radius:8px 8px 0 0;white-space:nowrap;';
		$an  = 'background:#1d2228!important;color:#fff!important;border-color:#1d2228;';
		$aus = 'background:#f3f3f3!important;color:#1f1f1f!important;';
		return '<nav class="hkl-bib-reiter" aria-label="Bibliothek" style="display:flex;flex-wrap:wrap;gap:4px;border-bottom:2px solid #d4a017;margin:0 0 16px">'
			. '<a href="' . esc_url( $url ) . '" style="' . $k . ( $comp ? $an : $aus ) . '"' . ( $comp ? ' aria-current="page"' : '' ) . '>📖 Compendium</a>'
			. '<a href="' . esc_url( add_query_arg( 'ansicht', 'buecher', $url ) ) . '" style="' . $k . ( $comp ? $aus : $an ) . '"' . ( $comp ? '' : ' aria-current="page"' ) . '>📚 Bücher &amp; Dokumente</a></nav>';
	}

	public static function shortcode_bibliothek() {
		if ( ! HKL_Bereich::ist_mitglied() ) {
			return HKL_Bereich::login_hinweis();
		}
		$comp = class_exists( 'HKL_Compendium' ) && ! ( isset( $_GET['ansicht'] ) && 'buecher' === $_GET['ansicht'] ); // Compendium ist die Startansicht. phpcs:ignore WordPress.Security.NonceVerification
		if ( $comp ) {
			return self::bib_reiter( true ) . HKL_Compendium::shortcode();
		}
		$reiter = class_exists( 'HKL_Compendium' ) ? self::bib_reiter( false ) : '';
		$docs = get_posts( array( 'post_type' => self::DOK, 'post_status' => 'publish', 'numberposts' => 500, 'orderby' => 'title', 'order' => 'ASC' ) );
		$html = self::basis_css() . '<style>.hkl-bib h3{margin:1.2em 0 .5em}.hkl-bib ul{list-style:none;margin:0;padding:0}.hkl-bib li{padding:10px 0;border-bottom:1px solid #eee}.hkl-bib li:last-child{border-bottom:0}.hkl-bib .t{font-weight:600;display:flex;flex-wrap:wrap;gap:6px 10px;align-items:baseline}.hkl-bib .b{font-size:.9em;color:#555!important;margin-top:2px}.hkl-bib .b>:last-child{margin-bottom:0}'
			. '.hkl-bib .knopf{font-size:.8em;font-weight:600;border:1px solid #1565c0;color:#1565c0!important;background:#fff;border-radius:14px;padding:2px 10px;cursor:pointer;text-decoration:none}.hkl-bib .knopf[aria-expanded=true]{background:#1565c0;color:#fff!important}'
			. '.hkl-bib .vs{display:none;margin-top:8px;border:1px solid #ddd;border-radius:8px;overflow:hidden;background:#f2f2f2}.hkl-bib .vs.offen{display:block}.hkl-bib .vs iframe{width:100%;height:75vh;min-height:420px;border:0;display:block;background:#fff}.hkl-bib .vs img{max-width:100%;display:block;margin:0 auto}'
			. '.hkl-bib .such{width:100%;padding:8px 10px;border:1px solid #bbb!important;border-radius:6px;background:#fff!important;color:#1f1f1f!important;margin-bottom:4px}.hkl-bib .anz{font-size:.85em;color:#666!important}.hkl-bib-hinweis{background:#fff8e1;border:1px solid #f0c36d;border-radius:8px;padding:10px 12px;margin:0 0 14px;font-size:.92em;color:#5d4300!important}.hkl-bib .vs.lesen iframe{height:85vh}</style><div class="hkl-inh hkl-bib">';
		$html .= $reiter . self::vs_leiste( self::DOK );
		$html .= '<div class="hkl-bib-hinweis">⚠️ <strong>Nur für Mitglieder.</strong> Die Bücher und Dokumente sind urheberrechtlich geschützt und nur für das persönliche Studium im Verein bestimmt. Weitergeben, Kopieren, Hochladen an anderen Orten oder Teilen in Chats ist nicht erlaubt.</div>';
		if ( ! $docs ) {
			return $html . '<p>Die Bibliothek ist noch leer.</p></div>';
		}
		$gruppen = array();
		foreach ( $docs as $d ) {
			$terms = get_the_terms( $d->ID, self::RUBRIK );
			$name  = ( $terms && ! is_wp_error( $terms ) ) ? $terms[0]->name : 'Allgemein';
			$gruppen[ $name ][] = $d;
		}
		ksort( $gruppen, SORT_NATURAL | SORT_FLAG_CASE );
		if ( isset( $gruppen['Allgemein'] ) && count( $gruppen ) > 1 ) { // «Allgemein» ans Ende
			$a = $gruppen['Allgemein'];
			unset( $gruppen['Allgemein'] );
			$gruppen['Allgemein'] = $a;
		}
		$html .= '<input type="search" class="such" id="hkl-bib-such" placeholder="🔍 In ' . count( $docs ) . ' Dokumenten suchen"><div class="anz">' . count( $docs ) . ' Dokumente in ' . count( $gruppen ) . ' Rubriken</div>';
		foreach ( $gruppen as $name => $liste ) {
			$html .= '<div class="hkl-bib-gruppe"><h3>' . esc_html( $name ) . ' <small>(' . count( $liste ) . ')</small></h3><div class="hkl-karte"><ul>';
			foreach ( $liste as $d ) {
				$url   = (string) get_post_meta( $d->ID, '_hkl_url', true );
				$ext   = strtolower( pathinfo( (string) wp_parse_url( $url, PHP_URL_PATH ), PATHINFO_EXTENSION ) );
				$vs    = self::vorschau_url( $url );
				$nur   = self::nur_lesen( $d->ID );
				$lokal = $nur && 'pdf' === $ext && self::lokale_datei( $url );
				if ( $lokal ) {
					$vs = self::leser_url( $d->ID );
				}
				$link  = $url && ! $nur;
				$icon  = 'pdf' === $ext || false !== strpos( $url, 'drive.google.com' ) ? '📄' : ( in_array( $ext, array( 'doc', 'docx', 'odt', 'xls', 'xlsx', 'ppt', 'pptx' ), true ) ? '📝' : ( in_array( $ext, array( 'jpg', 'jpeg', 'png', 'gif', 'webp' ), true ) ? '🖼️' : ( in_array( $ext, array( 'mp4', 'mov' ), true ) ? '🎬' : '🔗' ) ) );
				$titel = esc_html( get_the_title( $d ) );
				$html .= '<li data-such="' . esc_attr( mb_strtolower( get_the_title( $d ) . ' ' . wp_strip_all_tags( $d->post_content ) . ' ' . $name ) ) . '"><div class="t"><span>' . $icon . ' ' . ( $link ? '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . $titel . '</a>' . ( $ext && strlen( $ext ) <= 4 ? ' <small>(' . esc_html( strtoupper( $ext ) ) . ')</small>' : '' ) : $titel ) . '</span>';
				if ( $vs ) {
					$html .= '<button type="button" class="knopf hkl-vs-knopf" aria-expanded="false" data-vs="' . esc_url( $vs ) . '" data-bild="' . ( in_array( $ext, array( 'jpg', 'jpeg', 'png', 'gif', 'webp' ), true ) ? '1' : '' ) . '" data-label="' . ( $lokal ? '📖 Lesen' : '👁 Vorschau' ) . '">' . ( $lokal ? '📖 Lesen' : '👁 Vorschau' ) . '</button>';
				}
				if ( $nur && $url && ! $vs ) {
					$html .= '<a class="knopf" href="' . esc_url( $url ) . '" target="_blank" rel="noopener">Ansehen ↗</a>';
				} elseif ( $link ) {
					$html .= '<a class="knopf" href="' . esc_url( $url ) . '" target="_blank" rel="noopener">Öffnen ↗</a>';
				}
				$html .= self::bearbeiten_link( $d->ID );
				$html .= '</div>';
				if ( trim( $d->post_content ) ) {
					$html .= '<div class="b">' . wp_kses_post( wpautop( $d->post_content ) ) . '</div>';
				}
				$html .= $vs ? '<div class="vs' . ( $lokal ? ' lesen' : '' ) . '"' . ( $lokal ? ' oncontextmenu="return false"' : '' ) . '></div>' : '';
				$html .= '</li>';
			}
			$html .= '</ul></div></div>';
		}
		$html .= '<script>(function(){document.querySelectorAll(".hkl-vs-knopf").forEach(function(b){b.addEventListener("click",function(){var v=b.closest("li").querySelector(".vs"),o=!v.classList.contains("offen");if(o&&!v.firstChild){var e;if(b.dataset.bild){e=document.createElement("img");e.src=b.dataset.vs;e.alt="";}else{e=document.createElement("iframe");e.src=b.dataset.vs;e.title="Vorschau";e.setAttribute("allow","fullscreen");e.setAttribute("allowfullscreen","");}v.appendChild(e);}v.classList.toggle("offen",o);b.setAttribute("aria-expanded",o?"true":"false");b.textContent=o?"✕ Schliessen":b.dataset.label;});});'
			. 'var s=document.getElementById("hkl-bib-such");s.addEventListener("input",function(){var q=s.value.toLowerCase().trim();document.querySelectorAll(".hkl-bib li[data-such]").forEach(function(l){l.style.display=!q||l.dataset.such.indexOf(q)>-1?"":"none";});document.querySelectorAll(".hkl-bib-gruppe").forEach(function(g){var n=[].some.call(g.querySelectorAll("li[data-such]"),function(l){return l.style.display!=="none";});g.style.display=n?"":"none";});});})();</script>';
		return $html . '</div>';
	}

	private static function form( $action, $nonce, $inhalt ) {
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( $action ) . '">' . wp_nonce_field( $nonce, '_wpnonce', true, false ) . $inhalt . '</form>';
	}

	/** [hkl_shop] – Produkte mit Stückzahl und Reservation; Vorstand sieht oben die Anfragen. */
	public static function shortcode_shop() {
		if ( ! HKL_Bereich::ist_mitglied() ) {
			return HKL_Bereich::login_hinweis();
		}
		global $wpdb;
		$t        = self::tab_res();
		$produkte = get_posts( array( 'post_type' => self::PRODUKT, 'post_status' => 'publish', 'numberposts' => 300, 'orderby' => array( 'menu_order' => 'ASC', 'title' => 'ASC' ) ) );
		$hinweis  = (string) get_option( self::OPT_SHOP, 'Artikel reservieren: Menge wählen und Anfrage senden. Der Vorstand bestätigt die Reservation, die Rechnung erscheint danach unter «Meine Zahlungen». Abholung im Training.' );
		$msg      = isset( $_GET['hkl_msg'] ) ? sanitize_key( $_GET['hkl_msg'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$meld     = array(
			'res_ok'         => array( 'Danke! Deine Anfrage wurde an den Vorstand geschickt. Du siehst den Stand unten unter «Meine Anfragen».', true ),
			'res_zuviel'     => array( 'So viele Stück sind nicht an Lager. Bitte eine kleinere Menge wählen oder dem Vorstand schreiben.', false ),
			'res_nicht'      => array( 'Dieser Artikel ist zurzeit nicht erhältlich.', false ),
			'res_bestaetigt' => array( 'Reservation bestätigt: Stückzahl angepasst und Rechnung beim Mitglied erstellt.', true ),
			'res_abgelehnt'  => array( 'Anfrage abgelehnt.', true ),
			'res_betrag'     => array( 'Bitte einen gültigen Rechnungsbetrag angeben.', false ),
			'res_ok_v'       => array( 'Gespeichert.', true ),
			'res_erhalten'   => array( 'Danke! Du hast den Erhalt bestätigt.', true ),
			'res_fehlt'      => array( 'Diese Anfrage wurde bereits bearbeitet.', false ),
		);
		$meld    += HKL_Shop_Verwaltung::meldungen();
		$html  = self::basis_css() . '<style>.hkl-shop .grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(230px,1fr));gap:16px}.hkl-shop .hkl-karte{padding:0;overflow:hidden;display:flex;flex-direction:column}.hkl-shop .bild{aspect-ratio:4/3;background:#f2f2f2;display:flex;align-items:center;justify-content:center;font-size:2.5em}.hkl-shop .bild img{width:100%;height:100%;object-fit:cover;display:block}.hkl-shop .inh{padding:12px 14px;display:flex;flex-direction:column;gap:5px;flex:1}.hkl-shop .titel{font-weight:700;font-size:1.05em}.hkl-shop .preis{font-weight:700;font-size:1.1em;margin-top:auto;padding-top:6px}.hkl-shop .lief{font-size:.8em;display:inline-block;border-radius:10px;padding:1px 8px;background:#eef6ee;color:#2e7d32!important;align-self:flex-start}.hkl-shop .lief.bestellung{background:#fff4e0;color:#a15c00!important}.hkl-shop .lief.nein,.hkl-shop .lief.leer{background:#eee;color:#666!important}.hkl-shop .besch{font-size:.88em;color:#555!important}.hkl-shop .besch>:last-child{margin-bottom:0}.hkl-shop .hinweis{background:#f6f8fa;color:#1f1f1f;border-radius:8px;padding:12px 14px;margin-bottom:16px}'
			. '.hkl-shop form{margin:0}.hkl-shop .res{display:flex;flex-wrap:wrap;gap:6px;align-items:center;margin-top:6px}.hkl-shop input,.hkl-shop select,.hkl-shop textarea{background:#fff!important;color:#1f1f1f!important;border:1px solid #bbb!important;border-radius:6px;padding:5px 7px;font-size:.9em;max-width:100%}.hkl-shop textarea{width:100%;min-height:44px;box-sizing:border-box}.hkl-shop .hkl-karte *{box-sizing:border-box}.hkl-shop button{background:#1f1f1f!important;color:#fff!important;border:0!important;border-radius:6px;padding:6px 12px;cursor:pointer;font-size:.88em}.hkl-shop button.hell{background:#e8e8e8!important;color:#1f1f1f!important}.hkl-shop button.gruen{background:#2e7d32!important}'
			. '.hkl-shop table{width:100%;border-collapse:collapse;margin:6px 0}.hkl-shop td,.hkl-shop th{text-align:left;padding:7px 6px;border-bottom:1px solid #eee;font-size:.9em;vertical-align:top}.hkl-shop .msg{background:#eef6ee;border:1px solid #b9dcb9;border-radius:6px;padding:8px 12px;margin-bottom:12px}.hkl-shop .msg.f{background:#fdecea;border-color:#f5c2c0}.hkl-shop .box{background:#fff;color:#1f1f1f!important;border:2px solid #d98200;border-radius:10px;padding:12px 14px;margin-bottom:18px}.hkl-shop .vs{font-size:.8em;border-top:1px dashed #ddd;padding-top:6px;margin-top:6px}</style>';
		$html .= '<div class="hkl-inh hkl-shop" id="hkl-shop">' . ( HKL_Shop_Verwaltung::leiste( $produkte ) ?: self::vs_leiste( self::PRODUKT ) );
		if ( isset( $meld[ $msg ] ) ) {
			$html .= '<div class="msg' . ( $meld[ $msg ][1] ? '' : ' f' ) . '">' . esc_html( $meld[ $msg ][0] ) . '</div>';
		}

		// Vorstand: offene Anfragen.
		if ( self::darf_shop() ) {
			$anfr  = $wpdb->get_results( "SELECT * FROM {$t} WHERE status IN ('offen','bestaetigt') ORDER BY status = 'offen' DESC, created_at ASC LIMIT 200" ); // phpcs:ignore WordPress.DB
			$offen = count( array_filter( $anfr, function ( $r ) { return 'offen' === $r->status; } ) );
			$html .= '<div class="box"><strong>🧾 Anfragen (Vorstand): ' . (int) $offen . ' offen</strong>';
			if ( $anfr ) {
				$html .= '<table><thead><tr><th>Mitglied</th><th>Artikel</th><th>Stück</th><th></th></tr></thead><tbody>';
				foreach ( $anfr as $r ) {
					$u     = get_userdata( (int) $r->user_id );
					$preis = self::preis_zahl( (int) $r->produkt_id );
					$best  = self::bestand( (int) $r->produkt_id );
					$name  = $u ? trim( $u->first_name . ' ' . $u->last_name ) : '';
					$name  = $name ? $name : ( $u ? $u->display_name : 'Gelöschter Benutzer' );
					$html .= '<tr><td>' . esc_html( $name ) . '<br><small>' . esc_html( wp_date( 'd.m.Y', strtotime( get_gmt_from_date( $r->created_at ) ) ) ) . '</small></td>';
					$html .= '<td>' . esc_html( get_the_title( (int) $r->produkt_id ) ) . ( $r->variante ? ' – ' . esc_html( $r->variante ) : '' ) . ( $r->nachricht ? '<br><small>«' . esc_html( $r->nachricht ) . '»</small>' : '' ) . '</td>';
					$html .= '<td>' . (int) $r->menge . ( null !== $best ? '<br><small>Lager: ' . (int) $best . '</small>' : '' ) . '</td><td>';
					$hid   = '<input type="hidden" name="id" value="' . (int) $r->id . '">';
					if ( 'offen' === $r->status ) {
						$html .= self::form( 'hkl_reservation', 'hkl_reservation_' . $r->id, $hid . '<div class="res">Rechnung CHF <input name="betrag" size="7" inputmode="decimal" value="' . esc_attr( null !== $preis ? number_format( $preis * (int) $r->menge, 2, '.', '' ) : '' ) . '" required> <button class="gruen" name="was" value="bestaetigen">✓ Bestätigen</button> <button class="hell" name="was" value="ablehnen">Ablehnen</button></div>' );
					} else {
						$html .= '✅ bestätigt, noch nicht erhalten ' . self::form( 'hkl_reservation', 'hkl_reservation_' . $r->id, $hid . '<button class="hell" name="was" value="erledigt">Als erhalten markieren</button>' );
					}
					$html .= '</td></tr>';
				}
				$html .= '</tbody></table><small>Bestätigen reduziert die Stückzahl und erstellt die Rechnung (mit QR-Code) unter «Meine Zahlungen» des Mitglieds. Sobald das Mitglied oder der Vorstand den Erhalt bestätigt, wandert die Zeile in den Verlauf.</small>';
			} else {
				$html .= '<p style="margin:6px 0 0">Keine offenen Anfragen.</p>';
			}
			// Verlauf: erledigte und abgelehnte Anfragen.
			$alt = $wpdb->get_results( "SELECT * FROM {$t} WHERE status IN ('abgeholt','abgelehnt') ORDER BY updated_at DESC LIMIT 300" ); // phpcs:ignore WordPress.DB
			if ( $alt ) {
				$html .= '<details style="margin-top:10px"><summary style="cursor:pointer;font-weight:600">📜 Vergangene Transaktionen anzeigen (' . count( $alt ) . ')</summary><table><thead><tr><th>Datum</th><th>Mitglied</th><th>Artikel</th><th>Stück</th><th>Status</th></tr></thead><tbody>';
				foreach ( $alt as $r ) {
					$u     = get_userdata( (int) $r->user_id );
					$name  = $u ? trim( $u->first_name . ' ' . $u->last_name ) : '';
					$name  = $name ? $name : ( $u ? $u->display_name : 'Gelöschter Benutzer' );
					$wer   = false !== strpos( (string) $r->nachricht, '[Erhalt bestätigt durch Mitglied' ) ? ' (vom Mitglied bestätigt)' : '';
					$preis = '';
					if ( $r->posten_id ) {
						$zt    = HKL_Zahlungen::table();
						$p     = $wpdb->get_row( $wpdb->prepare( "SELECT betrag, bezahlt_am FROM {$zt} WHERE id = %d", (int) $r->posten_id ) ); // phpcs:ignore WordPress.DB
						$preis = $p ? '<br><small>' . esc_html( HKL_Zahlungen::chf( $p->betrag ) ) . ( $p->bezahlt_am ? ', bezahlt' : ', offen' ) . '</small>' : '';
					}
					$html .= '<tr><td>' . esc_html( wp_date( 'd.m.Y', strtotime( get_gmt_from_date( $r->updated_at ) ) ) ) . '<br><small>angefragt ' . esc_html( wp_date( 'd.m.Y', strtotime( get_gmt_from_date( $r->created_at ) ) ) ) . '</small></td><td>' . esc_html( $name ) . '</td><td>' . esc_html( get_the_title( (int) $r->produkt_id ) ) . ( $r->variante ? ' – ' . esc_html( $r->variante ) : '' ) . $preis . '</td><td>' . (int) $r->menge . '</td><td>' . ( 'abgeholt' === $r->status ? '✅ erhalten' . esc_html( $wer ) : '✕ abgelehnt' ) . '</td></tr>';
				}
				$html .= '</tbody></table></details>';
			}
			$html .= '</div>';
		}

		if ( $hinweis ) {
			$html .= '<div class="hinweis">' . esc_html( $hinweis ) . '</div>';
		}
		// Ausverkaufte Artikel (Lager 0) sind archiviert: für Mitglieder unsichtbar, der Vorstand sieht sie unten im Archiv.
		$archiv   = array_values( array_filter( $produkte, array( 'HKL_Shop_Verwaltung', 'archiviert' ) ) );
		$produkte = array_values( array_filter( $produkte, function ( $p ) { return ! HKL_Shop_Verwaltung::archiviert( $p ); } ) );
		if ( ! $produkte ) {
			$html .= '<p>Zurzeit sind keine Produkte eingetragen.</p>';
		} else {
			$html .= '<div class="grid">';
			foreach ( $produkte as $p ) {
				$l     = get_post_meta( $p->ID, '_hkl_lieferbar', true );
				$l     = $l ? $l : 'ja';
				$best  = self::bestand( $p->ID );
				$var   = array_filter( array_map( 'trim', explode( ',', (string) get_post_meta( $p->ID, '_hkl_varianten', true ) ) ) );
				$bild  = HKL_Shop_Verwaltung::bild( $p );
				$leer  = 'ja' === $l && null !== $best && $best <= 0;
				$html .= '<div class="hkl-karte" id="hkl-p' . (int) $p->ID . '">' . ( $bild ? '<div class="bild">' . $bild . '</div>' : '' ) . '<div class="inh">';
				$html .= '<div class="titel">' . esc_html( get_the_title( $p ) ) . '</div>';
				$status = $leer ? 'Ausverkauft' : self::lieferbar_text( $p->ID ) . ( 'ja' === $l && null !== $best ? ': ' . (int) $best . ' Stück' : '' );
				$html .= '<span class="lief ' . esc_attr( $leer ? 'leer' : $l ) . '">' . esc_html( $status ) . '</span>';
				if ( trim( $p->post_content ) ) {
					$html .= '<div class="besch">' . wp_kses_post( wpautop( $p->post_content ) ) . '</div>';
				}
				$preis = self::preis( $p->ID );
				if ( $preis ) {
					$html .= '<div class="preis">' . esc_html( $preis ) . '</div>';
				}
				if ( 'nein' !== $l && ! $leer ) {
					$max   = ( 'ja' === $l && null !== $best ) ? max( 1, $best ) : 20;
					$inh   = '<input type="hidden" name="produkt_id" value="' . (int) $p->ID . '"><div class="res">';
					$inh  .= '<input type="number" name="menge" value="1" min="1" max="' . (int) $max . '" style="width:64px" aria-label="Menge">';
					if ( $var ) {
						$inh .= '<select name="variante" aria-label="Grösse / Variante">';
						foreach ( $var as $v ) {
							$inh .= '<option>' . esc_html( $v ) . '</option>';
						}
						$inh .= '</select>';
					}
					$inh  .= '</div><textarea name="nachricht" placeholder="Nachricht (optional)"></textarea><div class="res"><button>' . ( 'bestellung' === $l ? 'Bestellung anfragen' : 'Reservieren' ) . '</button></div>';
					$html .= self::form( 'hkl_reservieren', 'hkl_reservieren_' . $p->ID, $inh );
				}
				$html .= HKL_Shop_Verwaltung::karte( $p );
				if ( false ) {
					$html .= '<div class="vs">' . self::form( 'hkl_bestand', 'hkl_bestand_' . $p->ID, '<input type="hidden" name="produkt_id" value="' . (int) $p->ID . '"><div class="res">Lager (Vorstand): <input type="number" name="bestand" min="0" style="width:64px" value="' . esc_attr( null === $best ? '' : $best ) . '" placeholder="–"><button class="hell">Speichern</button></div>' ) . '</div>';
				}
				$html .= '</div></div>';
			}
			$html .= '</div>';
		}

		if ( $archiv && self::darf_shop() ) {
			$html .= '<details class="hkl-archiv" id="hkl-archiv" style="margin-top:22px;background:#f6f6f6;border:1px solid #ddd;border-radius:10px;padding:10px 14px"' . ( isset( $_GET['hkl_archiv'] ) ? ' open' : '' ) . '><summary style="cursor:pointer;font-weight:700">📦 Archiv: ausverkaufte Artikel (' . count( $archiv ) . ') <small style="font-weight:400">nur für den Vorstand sichtbar</small></summary>'; // phpcs:ignore WordPress.Security.NonceVerification
			$html .= '<style>.hkl-shop .hkl-archiv .hkl-karte{flex-direction:row!important;align-items:center;text-align:left}.hkl-shop .hkl-archiv summary{text-align:left}</style>';
			$html .= '<p style="font-size:.88em;margin:8px 0">Fällt die Stückzahl auf 0, verschwindet der Artikel für die Mitglieder und landet hier. Neue Stückzahl eintragen, und er ist sofort wieder im Shop.</p>';
			foreach ( $archiv as $p ) {
				$bild  = HKL_Shop_Verwaltung::bild( $p );
				$html .= '<div class="hkl-karte" id="hkl-p' . (int) $p->ID . '" style="display:flex;flex-wrap:wrap;gap:12px;align-items:center;padding:10px 12px;margin:8px 0">';
				$html .= '<div style="width:72px;height:54px;flex:none;border-radius:6px;overflow:hidden;background:#eee">' . ( $bild ? str_replace( '<img ', '<img style="width:100%;height:100%;object-fit:cover" ', $bild ) : '' ) . '</div>';
				$html .= '<div style="flex:1;min-width:160px"><strong>' . esc_html( get_the_title( $p ) ) . '</strong><br><small>' . esc_html( self::preis( $p->ID ) ) . '</small></div>';
				$html .= self::form( 'hkl_bestand', 'hkl_bestand_' . $p->ID, '<input type="hidden" name="produkt_id" value="' . (int) $p->ID . '"><div class="res">Neue Stückzahl <input type="number" name="bestand" min="1" value="1" style="width:64px" required> <button class="gruen">↩ Wieder in den Shop</button></div>' );
				$html .= '<div style="flex-basis:100%">' . HKL_Shop_Verwaltung::karte( $p ) . '</div></div>';
			}
			$html .= '</details>';
		}

		// Eigene Anfragen des Mitglieds.
		$meine = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE user_id = %d ORDER BY created_at DESC LIMIT 30", get_current_user_id() ) ); // phpcs:ignore WordPress.DB
		if ( $meine ) {
			$texte = array( 'offen' => '⏳ wartet auf Bestätigung', 'bestaetigt' => '✅ bestätigt, Rechnung unter «Meine Zahlungen»', 'abgelehnt' => '✕ abgelehnt, bitte beim Vorstand nachfragen', 'abgeholt' => '✅ erhalten' );
			$html .= '<h3 style="margin:1.4em 0 .4em">Meine Anfragen</h3><div class="hkl-karte" style="padding:8px 14px"><table><tbody>';
			foreach ( $meine as $r ) {
				$html .= '<tr><td>' . esc_html( wp_date( 'd.m.Y', strtotime( get_gmt_from_date( $r->created_at ) ) ) ) . '</td><td>' . (int) $r->menge . '× ' . esc_html( get_the_title( (int) $r->produkt_id ) ) . ( $r->variante ? ' – ' . esc_html( $r->variante ) : '' ) . '</td><td>' . esc_html( isset( $texte[ $r->status ] ) ? $texte[ $r->status ] : $r->status )
					. ( 'bestaetigt' === $r->status ? ' ' . self::form( 'hkl_res_erhalten', 'hkl_res_erhalten_' . $r->id, '<input type="hidden" name="id" value="' . (int) $r->id . '"><button class="gruen" style="margin-top:4px">✓ Artikel erhalten</button>' ) : '' ) . '</td></tr>';
			}
			$html .= '</tbody></table></div>';
		}
		return $html . '</div>';
	}
}
