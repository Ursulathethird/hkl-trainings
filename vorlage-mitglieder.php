<?php
/**
 * Eigenes Layout für den Mitgliederbereich (ohne Kopf, Menü und Fuss des Themes).
 * Wird von HKL_Bereich::vorlage() für Mitgliederseiten und die Login-Seite verwendet.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$hkl_eingeloggt = HKL_Bereich::ist_mitglied();
$hkl_menue      = $hkl_eingeloggt ? HKL_Bereich::mitglieder_menue() : array();
$hkl_aktuell    = get_queried_object_id();
$hkl_icon       = get_site_icon_url( 64 );
$hkl_konto      = HKL_Konto::seite_url();
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php echo esc_html( ( is_user_logged_in() && (int) $hkl_aktuell === (int) get_option( HKL_Konto::OPT_SEITE ) ? 'Mein Konto' : wp_strip_all_tags( get_the_title( $hkl_aktuell ) ) ) . ' – ' . get_bloginfo( 'name' ) ); ?></title>
<?php if ( $hkl_icon ) : ?><link rel="icon" href="<?php echo esc_url( $hkl_icon ); ?>"><?php endif; ?>
<?php echo HKL_App::head(); // phpcs:ignore WordPress.Security.EscapeOutput ?>
<style>
html{background:#eef0f3}
body{margin:0;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,"Helvetica Neue",Arial,sans-serif;font-size:16px;line-height:1.5;color:#1f1f1f;background:#eef0f3;-webkit-text-size-adjust:100%}
a{color:#1565c0}
.hm-kopf{background:#1d2228;color:#fff;position:sticky;top:0;z-index:50;box-shadow:0 1px 6px rgba(0,0,0,.25)}
.hm-kopf-in{max-width:1040px;margin:0 auto;padding:0 16px;display:flex;align-items:center;gap:14px;min-height:56px}
.hm-marke{display:flex;align-items:center;gap:10px;color:#fff;text-decoration:none;font-weight:700;font-size:1.02em;white-space:nowrap}
.hm-marke img{width:32px;height:32px;border-radius:6px}
.hm-marke small{display:block;font-weight:400;font-size:.72em;opacity:.7;letter-spacing:.04em;text-transform:uppercase}
.hm-web{margin-left:auto;color:#cfd6de;text-decoration:none;font-size:.85em;white-space:nowrap}
.hm-web:hover{color:#fff}
.hm-logout{margin-left:auto;color:#fff;text-decoration:none;font-size:.85em;font-weight:600;border:1px solid rgba(255,255,255,.55);border-radius:18px;padding:5px 14px;white-space:nowrap}
.hm-logout:hover{background:#e53935;border-color:#e53935}
.hm-nav{background:#2a3038;border-top:1px solid rgba(255,255,255,.06)}
.hm-nav ul{max-width:1040px;margin:0 auto;padding:0 10px;list-style:none;display:flex;gap:2px;overflow-x:auto;scrollbar-width:none}
.hm-nav ul::-webkit-scrollbar{display:none}
.hm-nav a{display:block;padding:11px 12px;color:#dfe4ea;text-decoration:none;font-size:.92em;white-space:nowrap;border-bottom:3px solid transparent}
.hm-nav a:hover{color:#fff;background:rgba(255,255,255,.05)}
.hm-nav a.aktiv{color:#fff;border-bottom-color:#e53935;font-weight:600}
.hm-nav .rechts{margin-left:auto}
.hm-nav a{position:relative}
.hm-punkt{position:absolute;top:6px;right:2px;width:10px;height:10px;border-radius:50%;background:#e53935;box-shadow:0 0 0 2px #2a3038}
.hm-haupt{max-width:1040px;margin:0 auto;padding:22px 16px 40px}
.hm-titel{font-size:1.6em;line-height:1.2;margin:4px 0 16px;font-weight:700}
.hm-inhalt{background:#fff;border-radius:12px;box-shadow:0 1px 3px rgba(0,0,0,.08);padding:22px 22px 26px}
.hm-inhalt>:first-child{margin-top:0}
.hm-inhalt .hkl-zahl{border:0!important;padding:0!important;max-width:none!important}
.hm-inhalt .hkl-zahl td small{overflow-wrap:anywhere;word-break:break-all}
.hm-inhalt button,.hm-inhalt input[type=submit]{font:inherit;font-size:.9em;background:#1d2228;color:#fff;border:0;border-radius:6px;padding:6px 12px;cursor:pointer}
.hm-inhalt button:hover{background:#000}
.hm-inhalt select,.hm-inhalt input[type=text],.hm-inhalt input[type=email],.hm-inhalt input[type=password],.hm-inhalt input[type=date],.hm-inhalt input[type=time],.hm-inhalt input[type=number],.hm-inhalt input[type=url],.hm-inhalt input[type=search],.hm-inhalt textarea{font:inherit;font-size:.95em;border:1px solid #bbb;border-radius:6px;padding:5px 8px;background:#fff;color:#1f1f1f;max-width:100%;box-sizing:border-box}
.hm-breit .hm-haupt,.hm-breit .hm-kopf-in,.hm-breit .hm-nav ul,.hm-breit .hm-fuss{max-width:1500px}
.hm-inhalt .hkl-kalender{width:auto!important;left:auto;transform:none}
.hm-fuss{max-width:1040px;margin:0 auto;padding:0 16px 30px;font-size:.85em;color:#667}
.hm-fuss a{color:#667}
@media(max-width:640px){.hm-web{display:none}.hm-logout{margin-left:auto}.hm-haupt{padding:14px 10px 30px}.hm-inhalt{padding:16px 12px 20px;border-radius:10px}.hm-titel{font-size:1.3em}.hm-marke small{display:none}}
<?php echo HKL_App::css(); // phpcs:ignore WordPress.Security.EscapeOutput ?>
</style>
</head>
<body class="hkl-mitglieder-layout<?php echo false !== strpos( (string) get_post_field( 'post_content', $hkl_aktuell ), '[hkl_kalender' ) ? ' hm-breit' : ''; ?>">
<header class="hm-kopf">
	<div class="hm-kopf-in">
		<a class="hm-marke" href="<?php echo esc_url( $hkl_konto ? $hkl_konto : home_url( '/' ) ); ?>">
			<?php if ( $hkl_icon ) : ?><img src="<?php echo esc_url( $hkl_icon ); ?>" alt=""><?php endif; ?>
			<span><?php bloginfo( 'name' ); ?><small>Mitgliederbereich</small></span>
		</a>
		<?php echo HKL_App::knopf(); // phpcs:ignore WordPress.Security.EscapeOutput ?>
		<?php if ( is_user_logged_in() ) : ?>
			<a class="hm-logout" href="<?php echo esc_url( wp_logout_url( home_url( '/' ) ) ); ?>">Abmelden</a>
		<?php endif; ?>
	</div>
	<?php if ( $hkl_menue ) : ?>
	<nav class="hm-nav" aria-label="Mitgliederbereich">
		<ul>
			<?php foreach ( $hkl_menue as $hkl_m ) : ?>
				<li<?php echo ! empty( $hkl_m['rechts'] ) ? ' class="rechts"' : ''; ?>><a href="<?php echo esc_url( $hkl_m['url'] ); ?>"<?php echo ! empty( $hkl_m['extern'] ) ? ' target="_blank" rel="noopener"' : ''; ?><?php echo ( $hkl_m['id'] && (int) $hkl_m['id'] === (int) $hkl_aktuell ) ? ' class="aktiv" aria-current="page"' : ''; ?>><?php echo esc_html( $hkl_m['text'] ); ?><?php echo ! empty( $hkl_m['punkt'] ) ? '<span class="hm-punkt" title="Offene Zahlung"></span>' : ''; ?></a></li>
			<?php endforeach; ?>
		</ul>
	</nav>
	<?php endif; ?>
</header>
<main class="hm-haupt">
	<?php
	while ( have_posts() ) :
		the_post();
		?>
		<h1 class="hm-titel"><?php echo ( is_user_logged_in() && (int) get_the_ID() === (int) get_option( HKL_Konto::OPT_SEITE ) ) ? 'Mein Konto' : esc_html( get_the_title() ); ?></h1>
		<div class="hm-inhalt"><?php the_content(); ?></div>
		<?php
	endwhile;
	?>
</main>
<script>
/* Bildoptimierer (z.B. ShortPixel) ersetzen Bilder durch Platzhalter und laden sie per Skript nach.
   Dieses Skript fehlt im schlanken Mitgliederlayout, darum hier die echten Bildquellen setzen. */
(function(){document.querySelectorAll('img[data-src],img[data-srcset],img[data-lazy-src]').forEach(function(i){
var s=i.getAttribute('data-src')||i.getAttribute('data-lazy-src'),ss=i.getAttribute('data-srcset')||i.getAttribute('data-lazy-srcset'),sz=i.getAttribute('data-sizes');
if(ss){i.setAttribute('srcset',ss);}if(sz){i.setAttribute('sizes',sz.replace(/^auto,\s*/,''));}if(s){i.setAttribute('src',s);}i.classList.remove('lazyload');});})();
</script>
</body>
</html>
