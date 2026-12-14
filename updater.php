<?php
/**
 * Updates direkt von GitHub: WordPress zeigt neue Versionen wie bei jedem anderen Plugin an
 * und kann sie automatisch installieren (Plugins › «Automatische Aktualisierungen aktivieren»).
 */
defined( 'ABSPATH' ) || exit;

class HKL_Updater {
	const REPO  = 'Ursulathethird/hkl-trainings';
	const CACHE = 'hkl_update_info';

	public static function init() {
		add_filter( 'pre_set_site_transient_update_plugins', array( __CLASS__, 'pruefen' ) );
		add_filter( 'plugins_api', array( __CLASS__, 'details' ), 10, 3 );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'cache_leeren' ), 10, 0 );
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
		$r    = wp_remote_get(
			'https://api.github.com/repos/' . self::REPO . '/releases/latest',
			array(
				'timeout' => 10,
				'headers' => array( 'Accept' => 'application/vnd.github+json', 'User-Agent' => 'hkl-trainings-updater' ),
			)
		);
		if ( ! is_wp_error( $r ) && 200 === wp_remote_retrieve_response_code( $r ) ) {
			$d   = json_decode( wp_remote_retrieve_body( $r ), true );
			$zip = '';
			foreach ( isset( $d['assets'] ) ? (array) $d['assets'] : array() as $a ) {
				if ( isset( $a['name'], $a['browser_download_url'] ) && 'hkl-trainings.zip' === $a['name'] ) {
					$zip = $a['browser_download_url'];
				}
			}
			if ( $zip && ! empty( $d['tag_name'] ) ) {
				$info = array(
					'version' => ltrim( (string) $d['tag_name'], 'vV' ),
					'zip'     => $zip,
					'text'    => isset( $d['body'] ) ? (string) $d['body'] : '',
					'datum'   => isset( $d['published_at'] ) ? (string) $d['published_at'] : '',
				);
			}
		}
		set_site_transient( self::CACHE, $info, $info ? 6 * HOUR_IN_SECONDS : HOUR_IN_SECONDS );
		return $info;
	}

	public static function pruefen( $transient ) {
		if ( ! is_object( $transient ) ) {
			return $transient;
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

	public static function cache_leeren() {
		delete_site_transient( self::CACHE );
	}
}
