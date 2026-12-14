<?php
/**
 * Updates direkt von GitHub (Zweig «main»): WordPress zeigt neue Versionen wie bei jedem anderen Plugin an
 * und kann sie automatisch installieren (Plugins › «Automatische Aktualisierungen aktivieren»).
 */
defined( 'ABSPATH' ) || exit;

class HKL_Updater {
	const REPO  = 'Ursulathethird/hkl-trainings';
	const CACHE = 'hkl_update_info';

	public static function init() {
		add_filter( 'pre_set_site_transient_update_plugins', array( __CLASS__, 'pruefen' ) );
		// Auch beim Lesen ergänzen: so erscheint der Eintrag sofort, ohne auf die nächste WordPress-Prüfung zu warten.
		add_filter( 'site_transient_update_plugins', array( __CLASS__, 'pruefen' ) );
		add_filter( 'plugins_api', array( __CLASS__, 'details' ), 10, 3 );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'cache_leeren' ), 10, 0 );
		add_filter( 'upgrader_source_selection', array( __CLASS__, 'ordner' ), 10, 4 );
		// «Erneut prüfen» unter Dashboard › Aktualisierungen fragt GitHub sofort neu an.
		add_action(
			'load-update-core.php',
			function () {
				if ( isset( $_GET['force-check'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
					delete_site_transient( HKL_Updater::CACHE );
				}
			}
		);
	}

	private static function basename() {
		return plugin_basename( HKL_TRAININGS_FILE );
	}

	/** Neueste Version von GitHub (6 Stunden zwischengespeichert). */
	private static function info() {
		$info = get_site_transient( self::CACHE );
		if ( is_array( $info ) ) {
			return $info;
		}
		$info = array();
		// Die Version steht im Kopf der Hauptdatei auf dem Zweig «main»; das Paket ist das ZIP dieses Zweigs.
		$r = wp_remote_get(
			'https://raw.githubusercontent.com/' . self::REPO . '/main/hkl-trainings.php',
			array( 'timeout' => 10, 'headers' => array( 'User-Agent' => 'hkl-trainings-updater' ) )
		);
		if ( ! is_wp_error( $r ) && 200 === wp_remote_retrieve_response_code( $r ) && preg_match( '/^\s*\*\s*Version:\s*([0-9][0-9.]*)/m', wp_remote_retrieve_body( $r ), $t ) ) {
			$info = array(
				'version' => $t[1],
				'zip'     => 'https://github.com/' . self::REPO . '/archive/refs/heads/main.zip',
				'text'    => 'Alle Änderungen stehen in der Anleitung (LIESMICH.md) auf GitHub.',
				'datum'   => '',
			);
		}
		set_site_transient( self::CACHE, $info, $info ? 6 * HOUR_IN_SECONDS : HOUR_IN_SECONDS );
		return $info;
	}

	public static function pruefen( $transient ) {
		if ( ! is_object( $transient ) ) {
			$transient = new stdClass();
		}
		if ( ! isset( $transient->response ) || ! is_array( $transient->response ) ) {
			$transient->response = array();
		}
		if ( ! isset( $transient->no_update ) || ! is_array( $transient->no_update ) ) {
			$transient->no_update = array();
		}
		$info = self::info();
		$bn   = self::basename();
		$item = (object) array(
			'id'          => 'github.com/' . self::REPO,
			'slug'        => 'hkl-trainings',
			'plugin'      => $bn,
			'new_version' => $info ? $info['version'] : HKL_Trainings::VERSION,
			'url'         => 'https://github.com/' . self::REPO,
			'package'     => $info ? $info['zip'] : '',
		);
		unset( $transient->response[ $bn ], $transient->no_update[ $bn ] );
		if ( $info && version_compare( $info['version'], HKL_Trainings::VERSION, '>' ) ) {
			$transient->response[ $bn ] = $item;
		} else {
			// Auch ohne Update eintragen, damit der Schalter für automatische Updates erscheint.
			$transient->no_update[ $bn ] = $item;
		}
		return $transient;
	}

	public static function details( $res, $action, $args ) {
		if ( 'plugin_information' !== $action || empty( $args->slug ) || 'hkl-trainings' !== $args->slug ) {
			return $res;
		}
		$info = self::info();
		return (object) array(
			'name'          => 'HKL Trainings',
			'slug'          => 'hkl-trainings',
			'version'       => $info ? $info['version'] : HKL_Trainings::VERSION,
			'author'        => 'Historische Kampfkunst Luzern',
			'homepage'      => 'https://github.com/' . self::REPO,
			'download_link' => $info ? $info['zip'] : '',
			'last_updated'  => $info ? $info['datum'] : '',
			'sections'      => array( 'changelog' => $info ? nl2br( esc_html( $info['text'] ) ) : '' ),
		);
	}

	/** Das GitHub-ZIP entpackt in «hkl-trainings-main»: in «hkl-trainings» umbenennen. */
	public static function ordner( $source, $remote_source, $upgrader, $extra = array() ) {
		global $wp_filesystem;
		if ( empty( $extra['plugin'] ) || self::basename() !== $extra['plugin'] || ! $wp_filesystem ) {
			return $source;
		}
		$ziel = trailingslashit( $remote_source ) . 'hkl-trainings/';
		if ( untrailingslashit( $source ) === untrailingslashit( $ziel ) ) {
			return $source;
		}
		return $wp_filesystem->move( $source, $ziel, true ) ? $ziel : new WP_Error( 'hkl_update', 'Update-Ordner konnte nicht umbenannt werden.' );
	}

	public static function cache_leeren() {
		delete_site_transient( self::CACHE );
	}
}
