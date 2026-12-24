<?php
/**
 * Εμφάνιση: [imerologio_sxoleiou], [imerologio_epomenes] και συνδρομή ημερολογίου (ICS).
 */

defined( 'ABSPATH' ) || exit;

final class Imerologio_View {

	const MONTHS = array( 'ΙΑΝ', 'ΦΕΒ', 'ΜΑΡ', 'ΑΠΡ', 'ΜΑΪ', 'ΙΟΥΝ', 'ΙΟΥΛ', 'ΑΥΓ', 'ΣΕΠ', 'ΟΚΤ', 'ΝΟΕ', 'ΔΕΚ' );
	const FULL   = array( 'Ιανουαρίου', 'Φεβρουαρίου', 'Μαρτίου', 'Απριλίου', 'Μαΐου', 'Ιουνίου', 'Ιουλίου', 'Αυγούστου', 'Σεπτεμβρίου', 'Οκτωβρίου', 'Νοεμβρίου', 'Δεκεμβρίου' );

	private static $count = 0;

	public static function init() {
		add_shortcode( 'imerologio_sxoleiou', array( __CLASS__, 'calendar' ) );
		add_shortcode( 'imerologio_epomenes', array( __CLASS__, 'upcoming' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register' ) );
		add_action( 'init', array( __CLASS__, 'ics' ), 20 );
	}

	public static function register() {
		wp_register_style( 'imerologio-sxoleiou', plugins_url( 'assets/calendar.css', IMEROLOGIO_SXOLEIOU_FILE ), array(), Imerologio_Sxoleiou::VERSION );
		wp_register_script( 'imerologio-sxoleiou', plugins_url( 'assets/calendar.js', IMEROLOGIO_SXOLEIOU_FILE ), array(), Imerologio_Sxoleiou::VERSION, true );
	}

	private static function assets() {
		wp_enqueue_style( 'imerologio-sxoleiou' );
		wp_enqueue_script( 'imerologio-sxoleiou' );
	}

	/** Χρώματα του θέματος (Flatsome), αλλιώς πετρόλ και χρυσό. */
	private static function style() {
		$pick = static function ( $mod, $default ) {
			$c = get_theme_mod( $mod );
			return is_string( $c ) && preg_match( '/^#[0-9a-fA-F]{6}$/D', $c ) ? $c : $default;
		};
		return '--im-main:' . $pick( 'color_secondary', '#2F6F73' ) . ';--im-accent:' . $pick( 'color_primary', '#D4A017' );
	}

	private static function card( $e, $colors, $level, $extra = '' ) {
		list( $y, $m, $d ) = explode( '-', $e['date'] );
		$time      = $e['start'] . ( '' !== $e['start'] && '' !== $e['end'] ? '–' . $e['end'] : '' );
		$cancelled = 'Ακυρώθηκε' === $e['status'];
		$meta      = array_filter(
			array(
				'Ώρα'       => $time,
				'Τάξη'      => $e['group'],
				'Τοποθεσία' => $e['place'],
			)
		);
		ob_start();
		?>
		<article class="im-card<?php echo $cancelled ? ' im-cancelled' : ''; ?>" id="<?php echo esc_attr( 'im-' . self::$count . '-' . $e['id'] ); ?>" data-date="<?php echo esc_attr( $e['date'] ); ?>" data-cat="<?php echo esc_attr( $e['category'] ); ?>" style="--c:<?php echo esc_attr( $colors[ $e['category'] ] ?? '#5B6B7A' ); ?>"<?php echo $extra; // phpcs:ignore WordPress.Security.EscapeOutput -- σταθερό κείμενο ?>>
			<time class="im-date" datetime="<?php echo esc_attr( $e['date'] ); ?>"><span class="im-sr"><?php echo esc_html( (int) $d . ' ' . self::FULL[ (int) $m - 1 ] . ' ' . $y ); ?></span><b aria-hidden="true"><?php echo esc_html( $d ); ?></b><span aria-hidden="true"><?php echo esc_html( self::MONTHS[ (int) $m - 1 ] ); ?></span></time>
			<div class="im-body">
				<?php if ( '' !== $e['category'] ) : ?><p class="im-cat"><?php echo esc_html( $e['category'] ); ?></p><?php endif; ?>
				<?php if ( $cancelled ) : ?><p class="im-badge">Ακυρώθηκε</p><?php endif; ?>
				<h<?php echo (int) $level; ?> class="im-title"><?php echo esc_html( $e['title'] ); ?></h<?php echo (int) $level; ?>>
				<?php if ( '' !== $e['text'] ) : ?><p class="im-text"><?php echo nl2br( esc_html( $e['text'] ) ); ?></p><?php endif; ?>
				<?php if ( $meta ) : ?>
					<p class="im-meta"><?php foreach ( $meta as $label => $value ) : ?><span><b><?php echo esc_html( $label ); ?>:</b> <?php echo esc_html( $value ); ?></span><?php endforeach; ?></p>
				<?php endif; ?>
			</div>
		</article>
		<?php
		return ob_get_clean();
	}

	/** Επόμενες δράσεις, π.χ. για την αρχική: [imerologio_epomenes plithos="3"]. */
	public static function upcoming( $atts ) {
		$a = shortcode_atts(
			array(
				'plithos'     => 3,
				'epikefalida' => 3,
			),
			$atts,
			'imerologio_epomenes'
		);
		self::assets();
		++self::$count;
		$n      = max( 1, min( 20, (int) $a['plithos'] ) );
		$level  = max( 2, min( 6, (int) $a['epikefalida'] ) );
		$today  = wp_date( 'Y-m-d' );
		$colors = Imerologio_Data::colors();
		$html   = '';
		$i      = 0;
		// Μερικές επιπλέον, κρυφές: αν η σελίδα έρθει από την cache άλλης ημέρας, ο browser δείχνει τις σωστές.
		foreach ( Imerologio_Data::events() as $e ) {
			if ( $e['date'] < $today || 'Ακυρώθηκε' === $e['status'] ) {
				continue;
			}
			if ( $i >= $n + 12 ) {
				break;
			}
			$html .= self::card( $e, $colors, $level, $i >= $n ? ' hidden' : '' );
			++$i;
		}
		return '<div class="im im-next" data-n="' . $n . '" style="' . esc_attr( self::style() ) . '">' . $html . '<p class="im-empty"' . ( $i ? ' hidden' : '' ) . '>Δεν υπάρχουν προγραμματισμένες δράσεις.</p></div>';
	}

	/** Πλήρες ημερολόγιο: λίστα με φίλτρα, μηνιαία προβολή, συνδρομή. */
	public static function calendar( $atts ) {
		$a = shortcode_atts( array( 'epikefalida' => 3 ), $atts, 'imerologio_sxoleiou' );
		self::assets();
		++self::$count;
		$uid    = 'im-' . self::$count;
		$level  = max( 2, min( 6, (int) $a['epikefalida'] ) );
		$today  = wp_date( 'Y-m-d' );
		$events = Imerologio_Data::events();
		$colors = Imerologio_Data::colors();
		$used   = array_unique( array_column( $events, 'category' ) );
		$cats   = array_values( array_intersect( array_keys( $colors ), $used ) );
		$cats   = array_merge( $cats, array_diff( $used, $cats ) );
		$feed   = add_query_arg( 'imerologio', 'ics', home_url( '/' ) );
		$webcal = preg_replace( '/^https?:/', 'webcal:', $feed );
		ob_start();
		?>
		<div class="im im-full" id="<?php echo esc_attr( $uid ); ?>" style="<?php echo esc_attr( self::style() ); ?>">
			<div class="im-tabs" role="tablist" aria-label="Προβολή ημερολογίου" hidden>
				<button type="button" role="tab" id="<?php echo esc_attr( $uid ); ?>-t1" aria-controls="<?php echo esc_attr( $uid ); ?>-list" aria-selected="true">Δράσεις (Λίστα)</button>
				<button type="button" role="tab" id="<?php echo esc_attr( $uid ); ?>-t2" aria-controls="<?php echo esc_attr( $uid ); ?>-month" aria-selected="false" tabindex="-1">Μηνιαία Προβολή</button>
			</div>
			<?php if ( count( $cats ) > 1 ) : ?>
				<div class="im-filters" role="group" aria-label="Φίλτρο κατηγορίας" hidden>
					<button type="button" data-cat="" aria-pressed="true">Όλες</button>
					<?php foreach ( $cats as $c ) : ?>
						<button type="button" data-cat="<?php echo esc_attr( $c ); ?>" aria-pressed="false"><?php echo esc_html( $c ); ?></button>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
			<div class="im-list" id="<?php echo esc_attr( $uid ); ?>-list" role="tabpanel" aria-labelledby="<?php echo esc_attr( $uid ); ?>-t1">
				<button type="button" class="im-past-toggle" aria-expanded="false" hidden>Εμφάνιση προηγούμενων δράσεων</button>
				<?php
				foreach ( $events as $e ) {
					echo self::card( $e, $colors, $level, $e['date'] < $today ? ' hidden' : '' ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped μέσα
				}
				?>
				<p class="im-empty" hidden>Δεν υπάρχουν προσεχείς δράσεις σε αυτή την κατηγορία.</p>
			</div>
			<div class="im-month" id="<?php echo esc_attr( $uid ); ?>-month" role="tabpanel" aria-labelledby="<?php echo esc_attr( $uid ); ?>-t2" hidden></div>
			<details class="im-subscribe">
				<summary>Προσθήκη στο ημερολόγιό σας</summary>
				<p>Οι δράσεις εμφανίζονται στο κινητό ή στον υπολογιστή σας και ενημερώνονται μόνες τους, συνήθως μέσα σε λίγες ώρες.</p>
				<p class="im-links">
					<a href="<?php echo esc_url( 'https://calendar.google.com/calendar/r?cid=' . rawurlencode( $webcal ) ); ?>" target="_blank" rel="noopener">Google Calendar<span class="im-sr"> (ανοίγει σε νέα καρτέλα)</span></a>
					<a href="<?php echo esc_url( $webcal, array( 'webcal' ) ); ?>">iPhone / Outlook</a>
				</p>
			</details>
		</div>
		<?php
		return ob_get_clean();
	}

	/* ---------- ICS ---------- */

	private static function text( $s ) {
		return str_replace( array( '\\', ';', ',', "\n" ), array( '\\\\', '\\;', '\\,', '\\n' ), $s );
	}

	/** Γραμμές έως 75 octets, χωρίς να κόβονται ελληνικοί χαρακτήρες (RFC 5545). */
	private static function fold( $line ) {
		$out = '';
		$len = 0;
		foreach ( preg_split( '//u', $line, -1, PREG_SPLIT_NO_EMPTY ) as $ch ) {
			$n = strlen( $ch );
			if ( $len + $n > 74 ) {
				$out .= "\r\n ";
				$len  = 1;
			}
			$out .= $ch;
			$len += $n;
		}
		return $out . "\r\n";
	}

	public static function ics() {
		if ( ! isset( $_GET['imerologio'] ) || 'ics' !== $_GET['imerologio'] ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$data   = Imerologio_Data::get();
		$utc    = new DateTimeZone( 'UTC' );
		$athens = new DateTimeZone( 'Europe/Athens' );
		$stamp  = gmdate( 'Ymd\THis\Z' );
		$host   = wp_parse_url( home_url(), PHP_URL_HOST );
		$name   = '' !== $data['meta']['school'] ? $data['meta']['school'] : get_bloginfo( 'name' );
		$lines  = array( 'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Imerologio Sxoleiou//EL', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH', 'X-WR-CALNAME:' . self::text( $name ), 'X-WR-TIMEZONE:Europe/Athens', 'REFRESH-INTERVAL;VALUE=DURATION:PT4H', 'X-PUBLISHED-TTL:PT4H' );
		foreach ( Imerologio_Data::events() as $e ) {
			$lines[] = 'BEGIN:VEVENT';
			$lines[] = 'UID:drasi-' . $e['id'] . '@' . $host;
			$lines[] = 'DTSTAMP:' . $stamp;
			$day     = new DateTimeImmutable( $e['date'], $athens );
			if ( '' !== $e['start'] ) {
				$from = new DateTimeImmutable( $e['date'] . ' ' . $e['start'], $athens );
				$to   = '' !== $e['end'] && $e['end'] > $e['start'] ? new DateTimeImmutable( $e['date'] . ' ' . $e['end'], $athens ) : $from->modify( '+1 hour' );
				$lines[] = 'DTSTART:' . $from->setTimezone( $utc )->format( 'Ymd\THis\Z' );
				$lines[] = 'DTEND:' . $to->setTimezone( $utc )->format( 'Ymd\THis\Z' );
			} else {
				$lines[] = 'DTSTART;VALUE=DATE:' . $day->format( 'Ymd' );
				$lines[] = 'DTEND;VALUE=DATE:' . $day->modify( '+1 day' )->format( 'Ymd' );
				$lines[] = 'TRANSP:TRANSPARENT';
			}
			$cancelled = 'Ακυρώθηκε' === $e['status'];
			$lines[]   = 'SUMMARY:' . self::text( ( $cancelled ? 'ΑΚΥΡΩΘΗΚΕ: ' : '' ) . $e['title'] );
			$about     = trim( $e['text'] . ( '' !== $e['group'] ? "\nΤάξη: " . $e['group'] : '' ) );
			if ( '' !== $about ) {
				$lines[] = 'DESCRIPTION:' . self::text( $about );
			}
			if ( '' !== $e['place'] ) {
				$lines[] = 'LOCATION:' . self::text( $e['place'] );
			}
			if ( $cancelled ) {
				$lines[] = 'STATUS:CANCELLED';
			}
			$lines[] = 'END:VEVENT';
		}
		$lines[] = 'END:VCALENDAR';
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		header( 'Content-Type: text/calendar; charset=utf-8' );
		header( 'Content-Disposition: inline; filename="imerologio.ics"' );
		header( 'Cache-Control: public, max-age=900' );
		header( 'X-Robots-Tag: noindex' );
		echo implode( '', array_map( array( __CLASS__, 'fold' ), $lines ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- text/calendar
		exit;
	}
}

Imerologio_View::init();
