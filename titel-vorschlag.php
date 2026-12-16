<?php
/**
 * Vorschläge für Termintitel: «Langes Messer» und «Langschwert» (plus bisher verwendete Titel)
 * erscheinen als Auswahl, sobald man etwas Ähnliches tippt.
 */
defined( 'ABSPATH' ) || exit;

class HKL_Titel_Vorschlag {
	const FEST = array( 'Langes Messer', 'Langschwert' );
	private static $js = false;

	public static function init() {
		add_action( 'admin_footer-post.php', array( __CLASS__, 'admin_titel' ) );
		add_action( 'admin_footer-post-new.php', array( __CLASS__, 'admin_titel' ) );
	}

	/** Feste Vorschläge zuerst, danach bisher verwendete Titel (ohne Doppelte). */
	public static function liste() {
		global $wpdb;
		$alle = self::FEST;
		$db   = $wpdb->get_col( $wpdb->prepare( "SELECT post_title FROM {$wpdb->posts} WHERE post_type = %s AND post_status IN ('publish','future','draft','private') AND post_title <> '' GROUP BY post_title ORDER BY COUNT(*) DESC LIMIT 40", HKL_Trainings::CPT ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( (array) $db as $t ) {
			$t = trim( wp_strip_all_tags( $t ) );
			if ( '' !== $t && ! in_array( mb_strtolower( $t ), array_map( 'mb_strtolower', $alle ), true ) ) {
				$alle[] = $t;
			}
		}
		return $alle;
	}

	/** Attribut für ein Titelfeld plus (einmal pro Seite) das Skript. */
	public static function attr() {
		return ' autocomplete="off" data-hkl-vorschlag="' . esc_attr( wp_json_encode( self::liste() ) ) . '"';
	}

	public static function js() {
		if ( self::$js ) {
			return '';
		}
		self::$js = true;
		return '<style>.hkl-vs-box{position:absolute;z-index:99999;background:#fff;border:1px solid #c3c4c7;border-radius:6px;box-shadow:0 4px 14px rgba(0,0,0,.15);padding:4px 0;min-width:180px;font-size:15px}.hkl-vs-box div{padding:7px 12px;cursor:pointer;color:#1d2327}.hkl-vs-box div.akt,.hkl-vs-box div:hover{background:#e8f0fe}</style>'
			. '<script>(function(){'
			. 'function n(s){return (s||"").toLowerCase().normalize("NFD").replace(/[̀-ͯ]/g,"").replace(/ä/g,"a").replace(/ö/g,"o").replace(/ü/g,"u");}'
			. 'function passt(v,s){v=n(v).trim();if(v.length<2)return 0;var S=n(s);if(S.indexOf(v)===0)return 4;if(S.indexOf(v)>=0)return 3;'
			. 'var w=v.split(/[^a-z0-9]+/).filter(function(x){return x.length>=2;}),sw=S.split(/[^a-z0-9]+/).filter(Boolean),p=0;'
			. 'w.forEach(function(t){sw.forEach(function(x){if(x.indexOf(t)>=0||t.indexOf(x)>=0&&x.length>=4)p=Math.max(p,2);else if(t.length>=3&&x.indexOf(t.slice(0,3))>=0)p=Math.max(p,1);});if(S.replace(/ /g,"").indexOf(t)>=0)p=Math.max(p,2);});return p;}'
			. 'function an(i){if(i._hklVs)return;i._hklVs=1;var L=[];try{L=JSON.parse(i.getAttribute("data-hkl-vorschlag"))||[];}catch(e){}var box=document.createElement("div");box.className="hkl-vs-box";box.hidden=true;document.body.appendChild(box);var akt=-1;'
			. 'function zu(){box.hidden=true;akt=-1;}'
			. 'function zeig(){var v=i.value,r=L.map(function(s,k){var q=passt(v,s);return {s:s,p:q?q+(k<' . count( self::FEST ) . '?1.5:0):0,k:k};}).filter(function(o){return o.p>0&&n(o.s)!==n(v).trim();}).sort(function(a,b){return b.p-a.p||a.k-b.k;}).slice(0,6);'
			. 'if(!r.length){zu();return;}box.innerHTML="";r.forEach(function(o){var d=document.createElement("div");d.textContent=o.s;d.addEventListener("mousedown",function(e){e.preventDefault();i.value=o.s;zu();i.dispatchEvent(new Event("input"));});box.appendChild(d);});'
			. 'var b=i.getBoundingClientRect();box.style.left=(b.left+window.scrollX)+"px";box.style.top=(b.bottom+window.scrollY+2)+"px";box.style.width=b.width+"px";box.hidden=false;akt=-1;}'
			. 'i.addEventListener("input",function(e){if(e.isTrusted!==false)zeig();});i.addEventListener("focus",zeig);i.addEventListener("blur",function(){setTimeout(zu,150);});'
			. 'i.addEventListener("keydown",function(e){if(box.hidden)return;var d=box.children;if(e.key==="ArrowDown"||e.key==="ArrowUp"){e.preventDefault();akt=(akt+(e.key==="ArrowDown"?1:-1)+d.length)%d.length;[].forEach.call(d,function(x,k){x.classList.toggle("akt",k===akt);});}else if(e.key==="Enter"&&akt>=0){e.preventDefault();i.value=d[akt].textContent;zu();}else if(e.key==="Escape"){zu();}});}'
			. 'function alle(){document.querySelectorAll("input[data-hkl-vorschlag]").forEach(an);}if(document.readyState!=="loading")alle();else document.addEventListener("DOMContentLoaded",alle);'
			. '})();</script>';
	}

	/** Titelfeld im WordPress-Editor für Termine. */
	public static function admin_titel() {
		$s = get_current_screen();
		if ( ! $s || HKL_Trainings::CPT !== $s->post_type ) {
			return;
		}
		echo self::js(); // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<script>(function(){var t=document.getElementById("title");if(t){t.setAttribute("data-hkl-vorschlag",' . wp_json_encode( wp_json_encode( self::liste() ) ) . ');t.setAttribute("autocomplete","off");}})();</script>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}
}
