<?php
/**
 * Mitgliederbereich als App auf dem Handy (Web-App / PWA):
 * Manifest, kleiner Service Worker und ein Knopf «App installieren».
 * Android/Chrome: Knopf startet die Installation direkt. iPhone: Apple erlaubt das nicht,
 * dort zeigt der Knopf eine kurze Anleitung («Teilen › Zum Home-Bildschirm»).
 */
defined( 'ABSPATH' ) || exit;

class HKL_App {

	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'ausliefern' ), 0 );
	}

	/**
	 * App-Symbole in exakter Grösse (Chrome installiert nur mit Symbolen von mindestens 144 px,
	 * deren Grösse stimmt). Quelle: Logo des Themes, sonst Website-Icon, sonst HKL-Ersatzsymbol.
	 * Erzeugt einmal quadratische PNGs auf weissem Grund unter uploads/hkl-app/.
	 */
	private static function quelle() {
		foreach ( array( (int) get_theme_mod( 'custom_logo' ), (int) get_option( 'site_logo' ), (int) get_option( 'site_icon' ) ) as $id ) {
			if ( ! $id ) {
				continue;
			}
			$pfad = get_attached_file( $id );
			if ( $pfad && is_readable( $pfad ) ) {
				$gr = @getimagesize( $pfad ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
				if ( $gr && min( $gr[0], $gr[1] ) >= 144 ) {
					return array( $id, $pfad );
				}
			}
		}
		return array( 0, '' );
	}

	public static function symbole() {
		list( $id, $pfad ) = self::quelle();
		$fertig = get_option( 'hkl_app_symbole' );
		$up     = wp_get_upload_dir();
		$dir    = trailingslashit( $up['basedir'] ) . 'hkl-app';
		$url    = trailingslashit( $up['baseurl'] ) . 'hkl-app';
		$schl   = $id . '-' . ( $pfad ? filemtime( $pfad ) : 0 ) . '-v2';
		if ( is_array( $fertig ) && isset( $fertig['k'] ) && $fertig['k'] === $schl && file_exists( $dir . '/icon-512.png' ) ) {
			return $fertig['u'];
		}
		$urls = array();
		if ( $pfad && function_exists( 'imagecreatefromstring' ) ) {
			$src = @imagecreatefromstring( file_get_contents( $pfad ) ); // phpcs:ignore
			if ( $src ) {
				wp_mkdir_p( $dir );
				$sw = imagesx( $src );
				$sh = imagesy( $src );
				// Transparenz (GIF/PNG) auf weissen Grund legen.
				$voll = imagecreatetruecolor( $sw, $sh );
				imagefill( $voll, 0, 0, imagecolorallocate( $voll, 255, 255, 255 ) );
				imagealphablending( $voll, true );
				imagecopy( $voll, $src, 0, 0, 0, 0, $sw, $sh );
				imagedestroy( $src );
				$src = $voll;
				foreach ( array( 180, 192, 512 ) as $px ) {
					$im = imagecreatetruecolor( $px, $px );
					imagefill( $im, 0, 0, imagecolorallocate( $im, 255, 255, 255 ) );
					$rand = (int) round( $px * 0.08 );
					$ziel = $px - 2 * $rand;
					$f    = min( $ziel / $sw, $ziel / $sh );
					$w    = (int) round( $sw * $f );
					$h    = (int) round( $sh * $f );
					imagecopyresampled( $im, $src, (int) ( ( $px - $w ) / 2 ), (int) ( ( $px - $h ) / 2 ), 0, 0, $w, $h, $sw, $sh );
					imagepng( $im, $dir . '/icon-' . $px . '.png' );
					imagedestroy( $im );
					$urls[ $px ] = $url . '/icon-' . $px . '.png?v=' . substr( md5( $schl ), 0, 6 );
				}
				imagedestroy( $src );
			}
		}
		if ( ! $urls ) {
			$urls = array(
				180 => plugins_url( 'assets/app-192.png', HKL_TRAININGS_FILE ),
				192 => plugins_url( 'assets/app-192.png', HKL_TRAININGS_FILE ),
				512 => plugins_url( 'assets/app-512.png', HKL_TRAININGS_FILE ),
			);
		}
		update_option( 'hkl_app_symbole', array( 'k' => $schl, 'u' => $urls ), false );
		return $urls;
	}

	private static function icon( $px ) {
		$u = self::symbole();
		return $px >= 512 ? $u[512] : ( $px <= 180 ? $u[180] : $u[192] );
	}

	private static function start_url() {
		$k = HKL_Bereich::seite_url( 'kalender' );
		return $k ? $k : ( HKL_Konto::seite_url() ? HKL_Konto::seite_url() : home_url( '/' ) );
	}

	public static function ausliefern() {
		if ( isset( $_GET['hkl_manifest'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$name = get_bloginfo( 'name' );
			nocache_headers();
			header( 'Content-Type: application/manifest+json; charset=utf-8' );
			echo wp_json_encode(
				array(
					'id'               => '/?hkl_app',
					'name'             => $name . ' – Mitglieder',
					'short_name'       => 'HKL',
					'description'      => 'Trainings, Anmeldung und Mitgliederbereich',
					'lang'             => 'de-CH',
					'start_url'        => self::start_url(),
					'scope'            => home_url( '/' ),
					'display'          => 'standalone',
					'background_color' => '#eef0f3',
					'theme_color'      => '#1d2228',
					'icons'            => array(
						array( 'src' => self::icon( 192 ), 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any' ),
						array( 'src' => self::icon( 512 ), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any' ),
					),
				),
				JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
			);
			exit;
		}
		if ( isset( $_GET['hkl_sw'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			header( 'Content-Type: application/javascript; charset=utf-8' );
			header( 'Service-Worker-Allowed: /' );
			header( 'Cache-Control: no-cache' );
			// Speichert nichts: alle Seiten kommen immer frisch vom Server (Daten bleiben aktuell und privat).
			echo "self.addEventListener('install',function(){self.skipWaiting();});\n"
				. "self.addEventListener('activate',function(e){e.waitUntil(self.clients.claim());});\n"
				. "self.addEventListener('fetch',function(e){if(e.request.mode==='navigate'){e.respondWith(fetch(e.request).catch(function(){return new Response('<meta name=viewport content=\"width=device-width\"><p style=\"font-family:sans-serif;padding:2em\">Keine Internetverbindung. Bitte später nochmals versuchen.</p>',{headers:{'Content-Type':'text/html; charset=utf-8'}});}));}});\n";
			exit;
		}
	}

	/** Für den <head> des Mitgliederbereichs. */
	public static function head() {
		$h  = '<link rel="manifest" href="' . esc_url( add_query_arg( 'hkl_manifest', '1', home_url( '/' ) ) ) . '">';
		$h .= '<meta name="theme-color" content="#1d2228">';
		$h .= '<meta name="apple-mobile-web-app-capable" content="yes"><meta name="mobile-web-app-capable" content="yes">';
		$h .= '<meta name="apple-mobile-web-app-title" content="HKL"><meta name="apple-mobile-web-app-status-bar-style" content="black">';
		$h .= '<link rel="apple-touch-icon" href="' . esc_url( self::icon( 180 ) ) . '">';
		return $h;
	}

	/** Knopf «App installieren» samt Anleitung für iPhone. Unsichtbar, wenn schon als App geöffnet. */
	public static function knopf() {
		if ( ! is_user_logged_in() ) {
			return '';
		}
		$sw = esc_url( add_query_arg( 'hkl_sw', '1', home_url( '/' ) ) );
		return '<button type="button" class="hm-app" id="hm-app" hidden>📲 App</button>'
			. '<div class="hm-app-hilfe" id="hm-app-hilfe" hidden><div class="hm-app-box"><strong>Mitgliederbereich als App</strong>'
			. '<p id="hm-app-ios">Auf dem iPhone: unten auf <b>Teilen</b> <span aria-hidden="true">⬆︎</span> tippen, dann <b>«Zum Home-Bildschirm»</b> wählen und <b>Hinzufügen</b>.</p>'
			. '<p id="hm-app-andere" hidden>Im Browser-Menü (⋮) <b>«App installieren»</b> oder <b>«Zum Startbildschirm hinzufügen»</b> wählen.</p>'
			. '<button type="button" id="hm-app-zu">OK</button></div></div>'
			. '<script>(function(){var b=document.getElementById("hm-app"),h=document.getElementById("hm-app-hilfe"),ev=null;'
			. 'var app=window.matchMedia("(display-mode: standalone)").matches||navigator.standalone===true;if(app)return;'
			. 'if("serviceWorker" in navigator){navigator.serviceWorker.register("' . $sw . '",{scope:"/"}).catch(function(){});}'
			. 'var ios=/iphone|ipad|ipod/i.test(navigator.userAgent)||(navigator.platform==="MacIntel"&&navigator.maxTouchPoints>1);'
			. 'window.addEventListener("beforeinstallprompt",function(e){e.preventDefault();ev=e;b.hidden=false;});'
			. 'if(ios||/android/i.test(navigator.userAgent)){b.hidden=false;}'
			. 'b.addEventListener("click",function(){if(ev){ev.prompt();ev.userChoice.then(function(){ev=null;b.hidden=true;});return;}'
			. 'document.getElementById("hm-app-ios").hidden=!ios;document.getElementById("hm-app-andere").hidden=ios;h.hidden=false;});'
			. 'document.getElementById("hm-app-zu").addEventListener("click",function(){h.hidden=true;});'
			. 'window.addEventListener("appinstalled",function(){b.hidden=true;});})();</script>';
	}

	public static function css() {
		return '.hm-app{margin-left:auto;background:#1565c0;color:#fff;border:0;border-radius:18px;padding:6px 14px;font:inherit;font-size:.85em;font-weight:600;cursor:pointer;white-space:nowrap}'
			. '.hm-app[hidden]{display:none}.hm-app+.hm-logout{margin-left:8px}'
			. '.hm-app-hilfe{position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:100;display:flex;align-items:flex-end;justify-content:center;padding:16px}.hm-app-hilfe[hidden]{display:none}'
			. '.hm-app-box{background:#fff;color:#1f1f1f;border-radius:14px;padding:18px 18px 14px;max-width:420px;width:100%;box-shadow:0 8px 30px rgba(0,0,0,.3)}.hm-app-box p{margin:.6em 0 1em}'
			. '.hm-kopf-in .hm-marke{min-width:0;flex:0 1 auto}.hm-kopf-in .hm-marke>span{overflow:hidden;text-overflow:ellipsis;white-space:nowrap;min-width:0}.hm-app,.hm-logout{flex:none}'
			. '@media(max-width:420px){.hm-kopf-in{gap:8px;padding:0 10px}.hm-marke img{display:none}.hm-app{padding:6px 10px}.hm-logout{padding:5px 10px}}'
			. '.hm-app-box button{background:#1d2228;color:#fff;border:0;border-radius:8px;padding:8px 18px;font:inherit;cursor:pointer}';
	}
}
