<?php
/**
 * Αποθήκευση των δράσεων και σύνδεση με την εφαρμογή (REST).
 *
 * Η εφαρμογή στέλνει πάντα ολόκληρη τη λίστα που πρέπει να φαίνεται, άρα δεν δημιουργούνται ποτέ διπλές
 * εγγραφές. Τα κείμενα φυλάσσονται όπως ήρθαν και προστατεύονται (escape) κατά την εμφάνιση.
 */

defined( 'ABSPATH' ) || exit;

final class Imerologio_Data {

	const OPTION = 'imerologio_sxoleiou_data';
	const KEY    = 'imerologio_sxoleiou_key'; // Μόνο το αποτύπωμα (sha256) του κλειδιού.
	const MAX    = 3000;
	const FIELDS = array(
		'date'     => 10,
		'start'    => 5,
		'end'      => 5,
		'title'    => 300,
		'text'     => 3000,
		'group'    => 200,
		'place'    => 200,
		'category' => 120,
		'status'   => 40,
	);

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/* ---------- Δεδομένα ---------- */

	public static function get() {
		// Αποθηκεύεται ως JSON με καθαρό ASCII, ώστε να μη χάνεται τίποτα (π.χ. emoji) σε παλιές βάσεις.
		$data = json_decode( (string) get_option( self::OPTION, '' ), true );
		return ( is_array( $data ) ? $data : array() ) + array(
			'rev'     => '0',
			'updated' => '',
			'events'  => array(),
			'meta'    => array(
				'school'     => '',
				'categories' => array(),
			),
		);
	}

	/** Οι δράσεις του σχολικού έτους και μετά, με χρονική σειρά. */
	public static function events() {
		$events = self::get()['events'];
		usort(
			$events,
			static function ( $a, $b ) {
				return strcmp( $a['date'] . $a['start'], $b['date'] . $b['start'] ) ?: $a['id'] - $b['id'];
			}
		);
		$now   = current_datetime();
		$start = ( (int) $now->format( 'n' ) >= 9 ? $now->format( 'Y' ) : (string) ( (int) $now->format( 'Y' ) - 1 ) ) . '-09-01';
		return array_values(
			array_filter(
				$events,
				static function ( $e ) use ( $start ) {
					return $e['date'] >= $start;
				}
			)
		);
	}

	/** Κατηγορία → χρώμα, με τη σειρά της εφαρμογής. */
	public static function colors() {
		$out = array();
		foreach ( self::get()['meta']['categories'] as $c ) {
			$out[ $c['name'] ] = $c['color'];
		}
		return $out;
	}

	/* ---------- Σύνδεση ---------- */

	public static function new_code() {
		$key = wp_generate_password( 48, false );
		update_option( self::KEY, hash( 'sha256', $key ), false );
		return rest_url( 'imerologio/v1/events' ) . '#' . $key;
	}

	public static function has_key() {
		return '' !== (string) get_option( self::KEY, '' );
	}

	public static function routes() {
		register_rest_route(
			'imerologio/v1',
			'/events',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'read' ),
					'permission_callback' => array( __CLASS__, 'allowed' ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'write' ),
					'permission_callback' => array( __CLASS__, 'allowed' ),
				),
			)
		);
	}

	public static function allowed( $request ) {
		$hash = (string) get_option( self::KEY, '' );
		$key  = (string) $request->get_header( 'x_imerologio_key' );
		if ( '' !== $hash && '' !== $key && hash_equals( $hash, hash( 'sha256', $key ) ) ) {
			return true;
		}
		return new WP_Error( 'imerologio_key', 'Μη έγκυρος κωδικός σύνδεσης.', array( 'status' => 403 ) );
	}

	private static function reply() {
		$data = self::get();
		$res  = new WP_REST_Response(
			array(
				'rev'     => $data['rev'],
				'updated' => $data['updated'],
				'events'  => $data['events'],
				'meta'    => $data['meta'],
			)
		);
		$res->header( 'Cache-Control', 'no-store, private' );
		return $res;
	}

	public static function read() {
		return self::reply();
	}

	public static function write( $request ) {
		$body = $request->get_json_params();
		if ( ! is_array( $body ) || ! isset( $body['base'], $body['events'] ) || ! is_array( $body['events'] ) || count( $body['events'] ) > self::MAX ) {
			return self::bad( 'Μη αποδεκτά δεδομένα.' );
		}
		// Αν άλλαξε κάτι μετά τον έλεγχο του χρήστη (π.χ. από άλλον υπολογιστή), δεν γράφεται τίποτα.
		if ( (string) $body['base'] !== (string) self::get()['rev'] ) {
			return new WP_Error( 'imerologio_changed', 'Το ημερολόγιο άλλαξε στο μεταξύ.', array( 'status' => 409 ) );
		}
		$events = array();
		foreach ( $body['events'] as $in ) {
			$event = is_array( $in ) ? self::clean( $in ) : null;
			if ( ! $event || isset( $events[ $event['id'] ] ) ) {
				return self::bad( 'Μια δράση έχει μη αποδεκτά στοιχεία.' );
			}
			$events[ $event['id'] ] = $event;
		}
		$meta = self::clean_meta( $body['meta'] ?? null );
		if ( ! $meta ) {
			return self::bad( 'Μη αποδεκτές κατηγορίες.' );
		}
		update_option(
			self::OPTION,
			wp_json_encode(
				array(
					'rev'     => wp_generate_password( 16, false ),
					'updated' => wp_date( 'd/m/Y H:i' ),
					'events'  => array_values( $events ),
					'meta'    => $meta,
				)
			),
			false
		);
		self::clear_cache();
		return self::reply();
	}

	private static function bad( $message ) {
		return new WP_Error( 'imerologio_data', $message, array( 'status' => 400 ) );
	}

	/** Έλεγχος μορφής· το κείμενο δεν αλλάζει, για να συμφωνεί ακριβώς με την εφαρμογή. */
	private static function clean( $in ) {
		$out = array( 'id' => isset( $in['id'] ) && is_int( $in['id'] ) ? $in['id'] : 0 );
		foreach ( self::FIELDS as $field => $max ) {
			$value = $in[ $field ] ?? '';
			if ( ! is_string( $value ) || mb_strlen( $value, 'UTF-8' ) > $max ) {
				return null;
			}
			$out[ $field ] = $value;
		}
		$ok = $out['id'] > 0 && '' !== $out['title']
			&& preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/D', $out['date'], $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] )
			&& preg_match( '/^(([01]\d|2[0-3]):[0-5]\d)?$/D', $out['start'] )
			&& preg_match( '/^(([01]\d|2[0-3]):[0-5]\d)?$/D', $out['end'] );
		return $ok ? $out : null;
	}

	private static function clean_meta( $in ) {
		if ( ! is_array( $in ) || ! is_string( $in['school'] ?? null ) || ! is_array( $in['categories'] ?? null ) || count( $in['categories'] ) > 60 ) {
			return null;
		}
		$categories = array();
		foreach ( $in['categories'] as $c ) {
			if ( ! is_string( $c['name'] ?? null ) || mb_strlen( $c['name'], 'UTF-8' ) > 120 || ! preg_match( '/^#[0-9a-fA-F]{6}$/D', (string) ( $c['color'] ?? '' ) ) ) {
				return null;
			}
			$categories[] = array(
				'name'  => $c['name'],
				'color' => $c['color'],
			);
		}
		return array(
			'school'     => mb_substr( $in['school'], 0, 200, 'UTF-8' ),
			'categories' => $categories,
		);
	}

	private static function clear_cache() {
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			wp_cache_clear_cache(); // WP Super Cache.
		}
		if ( function_exists( 'w3tc_flush_all' ) ) {
			w3tc_flush_all();
		}
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
		}
		do_action( 'litespeed_purge_all' );
	}
}

Imerologio_Data::init();
