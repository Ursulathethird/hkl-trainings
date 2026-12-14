<?php
/**
 * Vereins-News: Der Vorstand schreibt Mitteilungen, wahlweise öffentlich oder nur für eingeloggte Mitglieder.
 * Anzeige über den Shortcode [hkl_news anzahl="5"].
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class HKL_News {

	const CPT = 'hkl_news';

	public static function caps() {
		return array(
			'edit_hkl_newss', 'edit_others_hkl_newss', 'edit_published_hkl_newss', 'edit_private_hkl_newss',
			'publish_hkl_newss', 'read_private_hkl_newss',
			'delete_hkl_newss', 'delete_others_hkl_newss', 'delete_published_hkl_newss', 'delete_private_hkl_newss',
		);
	}

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'meta_boxes' ) );
		add_action( 'save_post_' . self::CPT, array( __CLASS__, 'save' ) );
		add_filter( 'manage_' . self::CPT . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . self::CPT . '_posts_custom_column', array( __CLASS__, 'column_content' ), 10, 2 );
		add_shortcode( 'hkl_news', array( __CLASS__, 'shortcode' ) );
	}

	public static function register() {
		register_post_type(
			self::CPT,
			array(
				'labels'          => array(
					'name'               => 'Vereins-News',
					'singular_name'      => 'News',
					'menu_name'          => 'News',
					'add_new'            => 'News schreiben',
					'add_new_item'       => 'Neue News schreiben',
					'edit_item'          => 'News bearbeiten',
					'all_items'          => 'Alle News',
					'search_items'       => 'News suchen',
					'not_found'          => 'Keine News gefunden',
					'not_found_in_trash' => 'Keine News im Papierkorb',
				),
				'public'          => false,
				'show_ui'         => true,
				'show_in_menu'    => true,
				'show_in_rest'    => false, // Keine öffentliche Schnittstelle, damit Mitglieder-News nicht abrufbar sind.
				'menu_icon'       => 'dashicons-megaphone',
				'menu_position'   => 26,
				'supports'        => array( 'title', 'editor', 'author' ),
				'capability_type' => array( 'hkl_news', 'hkl_newss' ),
				'map_meta_cap'    => true,
			)
		);
	}

	public static function meta( $id ) {
		return array(
			'intern' => (bool) get_post_meta( $id, '_hkl_intern', true ),
			'oben'   => (bool) get_post_meta( $id, '_hkl_oben', true ),
		);
	}

	public static function meta_boxes() {
		add_meta_box( 'hkl_news_opt', 'Sichtbarkeit', array( __CLASS__, 'box' ), self::CPT, 'side', 'high' );
	}

	public static function box( $post ) {
		$m = self::meta( $post->ID );
		if ( 'auto-draft' === $post->post_status ) {
			$m['intern'] = true; // Standard für neue News: nur Mitglieder.
		}
		wp_nonce_field( 'hkl_news_save', 'hkl_news_nonce' );
		?>
		<p><label><input type="radio" name="hkl_intern" value="1" <?php checked( $m['intern'] ); ?>> 🔒 Nur für eingeloggte Mitglieder</label><br>
			<label><input type="radio" name="hkl_intern" value="0" <?php checked( ! $m['intern'] ); ?>> 🌐 Öffentlich (alle Besucher)</label></p>
		<p><label><input type="checkbox" name="hkl_oben" value="1" <?php checked( $m['oben'] ); ?>> 📌 Oben anheften</label></p>
		<p class="description">Namen, Adressen und Telefonnummern von Mitgliedern nur in internen News erwähnen.</p>
		<?php
	}

	public static function save( $post_id ) {
		if ( ! isset( $_POST['hkl_news_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['hkl_news_nonce'] ), 'hkl_news_save' ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		update_post_meta( $post_id, '_hkl_intern', ( isset( $_POST['hkl_intern'] ) && '0' === $_POST['hkl_intern'] ) ? '' : '1' );
		update_post_meta( $post_id, '_hkl_oben', empty( $_POST['hkl_oben'] ) ? '0' : '1' );
	}

	public static function columns( $cols ) {
		$neu = array();
		foreach ( $cols as $k => $v ) {
			$neu[ $k ] = $v;
			if ( 'title' === $k ) {
				$neu['hkl_sicht'] = 'Sichtbar für';
			}
		}
		return $neu;
	}

	public static function column_content( $col, $id ) {
		if ( 'hkl_sicht' === $col ) {
			$m = self::meta( $id );
			echo esc_html( ( $m['intern'] ? '🔒 Mitglieder' : '🌐 Öffentlich' ) . ( $m['oben'] ? ' · 📌 angeheftet' : '' ) );
		}
	}

	/** [hkl_news anzahl="5"] */
	public static function shortcode( $atts ) {
		$atts    = shortcode_atts( array( 'anzahl' => 5 ), $atts, 'hkl_news' );
		$anzahl  = max( 1, min( 50, (int) $atts['anzahl'] ) );
		$mitglied = is_user_logged_in() && ( current_user_can( HKL_Trainings::CAP ) || current_user_can( 'edit_hkl_newss' ) );
		$seite   = isset( $_GET['news_seite'] ) ? max( 1, (int) $_GET['news_seite'] ) : 1; // phpcs:ignore WordPress.Security.NonceVerification

		$args = array(
			'post_type'      => self::CPT,
			'post_status'    => 'publish',
			'posts_per_page' => $anzahl,
			'paged'          => $seite,
			// Angeheftete zuerst, dann neueste.
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery
				'relation' => 'AND',
				'oben'     => array( 'key' => '_hkl_oben', 'compare' => 'EXISTS' ),
			),
			'orderby'        => array( 'oben' => 'DESC', 'date' => 'DESC' ),
		);
		if ( ! $mitglied ) {
			$args['meta_query'][] = array(
				'relation' => 'OR',
				array( 'key' => '_hkl_intern', 'compare' => 'NOT EXISTS' ),
				array( 'key' => '_hkl_intern', 'value' => '1', 'compare' => '!=' ),
			);
		}
		$q = new WP_Query( $args );

		$html = '<style>
.hkl-news{max-width:900px}
.hkl-news *{position:static!important;float:none!important}
.hkl-news .hkl-news-item{color:#1f1f1f!important}
.hkl-news .hkl-news-item *{color:inherit}
.hkl-news .hkl-news-item a{color:#1565c0!important}
.hkl-news .hkl-news-meta{color:#666!important}
.hkl-news-item{border:1px solid #ddd;border-radius:8px;padding:14px 16px;margin:0 0 12px;background:#fff}
.hkl-news-item.hkl-oben{border-color:#d98200;background:#fffaf0}
.hkl-news-meta{font-size:.85em;color:#666;margin-bottom:4px;display:flex;gap:10px;flex-wrap:wrap}
.hkl-news-titel{margin:0 0 6px;font-size:1.15em}
.hkl-news-text > :last-child{margin-bottom:0}
.hkl-news-nav{display:flex;justify-content:space-between;margin-top:8px}
</style><div class="hkl-news">';

		if ( ! $q->have_posts() ) {
			$html .= '<p>Zurzeit gibt es keine News.</p>';
		}
		while ( $q->have_posts() ) {
			$q->the_post();
			$id    = get_the_ID();
			$m     = self::meta( $id );
			$html .= '<article class="hkl-news-item' . ( $m['oben'] ? ' hkl-oben' : '' ) . '">';
			$html .= '<div class="hkl-news-meta"><span>' . esc_html( HKL_Trainings::datum_de( get_post_timestamp( $id ), '{j}. {monat} {Y}' ) ) . '</span>';
			$html .= '<span>' . esc_html( get_the_author() ) . '</span>';
			if ( $m['oben'] ) {
				$html .= '<span>📌 angeheftet</span>';
			}
			if ( $m['intern'] ) {
				$html .= '<span>🔒 nur Mitglieder</span>';
			}
			$html .= '</div><h3 class="hkl-news-titel">' . esc_html( get_the_title() ) . '</h3>';
			$html .= '<div class="hkl-news-text">' . apply_filters( 'the_content', get_the_content() ) . '</div></article>'; // phpcs:ignore WordPress.NamingConventions
		}
		wp_reset_postdata();

		if ( $q->max_num_pages > 1 ) {
			$html .= '<div class="hkl-news-nav"><span>';
			if ( $seite < $q->max_num_pages ) {
				$html .= '<a href="' . esc_url( add_query_arg( 'news_seite', $seite + 1 ) ) . '">← Ältere News</a>';
			}
			$html .= '</span><span>';
			if ( $seite > 1 ) {
				$html .= '<a href="' . esc_url( add_query_arg( 'news_seite', $seite - 1 ) ) . '">Neuere News →</a>';
			}
			$html .= '</span></div>';
		}
		if ( ! $mitglied ) {
			$html .= '<p class="hkl-news-meta">Mitglieder sehen nach dem <a href="' . esc_url( HKL_Konto::login_url( get_permalink() ) ) . '">Login</a> auch die internen News.</p>';
		}
		return $html . '</div>';
	}
}
