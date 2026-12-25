<?php
/**
 * Εμφάνιση: [imerologio_sxoleiou], [imerologio_epomenes] και συνδρομή ημερολογίου (ICS).
 */

defined( 'ABSPATH' ) || exit;

final class Imerologio_View {

	const MONTHS = array( 'ΙΑΝ', 'ΦΕΒ', 'ΜΑΡ', 'ΑΠΡ', 'ΜΑΪ', 'ΙΟΥΝ', 'ΙΟΥΛ', 'ΑΥΓ', 'ΣΕΠ', 'ΟΚΤ', 'ΝΟΕ', 'ΔΕΚ' );
	const FULL   = array( 'Ιανουαρίου', 'Φεβρουαρίου', 'Μαρτίου', 'Απριλίου', 'Μαΐου', 'Ιουνίου', 'Ιουλίου', 'Αυγούστου', 'Σεπτεμβρίου', 'Οκτωβρίου', 'Νοεμβρίου', 'Δεκεμβρίου' );

	const NOM    = array( 'Ιανουάριος', 'Φεβρουάριος', 'Μάρτιος', 'Απρίλιος', 'Μάιος', 'Ιούνιος', 'Ιούλιος', 'Αύγουστος', 'Σεπτέμβριος', 'Οκτώβριος', 'Νοέμβριος', 'Δεκέμβριος' );
	const WEEK   = array( 'Κυριακή', 'Δευτέρα', 'Τρίτη', 'Τετάρτη', 'Πέμπτη', 'Παρασκευή', 'Σάββατο' );
	const SHORT  = array( 'Κυρ', 'Δευ', 'Τρί', 'Τετ', 'Πέμ', 'Παρ', 'Σάβ' );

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
		$main = $pick( 'color_secondary', '#2F6F73' );
		// Λευκά ή σκούρα γράμματα πάνω στο χρώμα του θέματος, ώστε να διαβάζονται πάντα (αντίθεση 4,5:1).
		$lum = 0;
		foreach ( array( 0.2126, 0.7152, 0.0722 ) as $i => $weight ) {
			$c    = hexdec( substr( $main, 1 + 2 * $i, 2 ) ) / 255;
			$lum += $weight * ( $c <= 0.03928 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 ) );
		}
		return '--im-main:' . $main . ';--im-on:' . ( 1.05 / ( $lum + 0.05 ) >= 4.5 ? '#fff' : '#1b242c' ) . ';--im-accent:' . $pick( 'color_primary', '#D4A017' );
	}

	private static function icon( $name ) {
		$paths = array(
			'time'  => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
			'group' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.6-3.6 3.2-5.5 6.5-5.500s5.9 1.9 6.5 5.500M16 4.800a3.5 3.5 0 0 1 0 6.400M18.5 14.900c1.7.9 2.7 2.6 3 5.1"/>',
			'place' => '<path d="M12 21s7-6.3 7-11.500a7 7 0 0 0-14 0C5 14.7 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/>',
			'phone' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4M12 13v5M9.5 15.500h5"/>',
		);
		return '<svg class="im-ico" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths[ $name ] . '</svg>';
	}

	private static function card( $e, $colors, $level, $extra = '' ) {
		list( $y, $m, $d ) = explode( '-', $e['date'] );
		$week      = (int) gmdate( 'w', gmmktime( 12, 0, 0, (int) $m, (int) $d, (int) $y ) );
		$time      = $e['start'] . ( '' !== $e['start'] && '' !== $e['end'] ? '–' . $e['end'] : '' );
		$cancelled = 'Ακυρώθηκε' === $e['status'];
		$meta      = array_filter(
			array(
				'time'  => $time,
				'group' => $e['group'],
				'place' => $e['place'],
			),
			'strlen'
		);
		$labels    = array(
			'time'  => 'Ώρα',
			'group' => 'Τάξη',
			'place' => 'Τοποθεσία',
		);
		ob_start();
		?>
		<article class="im-card<?php echo $cancelled ? ' im-cancelled' : ''; ?>" id="<?php echo esc_attr( 'im-' . self::$count . '-' . $e['id'] ); ?>" data-date="<?php echo esc_attr( $e['date'] ); ?>" data-cat="<?php echo esc_attr( $e['category'] ); ?>" style="--c:<?php echo esc_attr( $colors[ $e['category'] ] ?? '#5B6B7A' ); ?>"<?php echo $extra; // phpcs:ignore WordPress.Security.EscapeOutput -- σταθερό κείμενο ?>>
			<time class="im-date" datetime="<?php echo esc_attr( $e['date'] ); ?>"><span class="im-sr"><?php echo esc_html( self::WEEK[ $week ] . ' ' . (int) $d . ' ' . self::FULL[ (int) $m - 1 ] . ' ' . $y ); ?></span><span class="im-wd" aria-hidden="true"><?php echo esc_html( self::SHORT[ $week ] ); ?></span><b aria-hidden="true"><?php echo (int) $d; ?></b><span class="im-mon" aria-hidden="true"><?php echo esc_html( self::MONTHS[ (int) $m - 1 ] ); ?></span></time>
			<div class="im-body">
				<p class="im-top"><?php if ( '' !== $e['category'] ) : ?><span class="im-cat"><?php echo esc_html( $e['category'] ); ?></span><?php endif; ?><?php if ( $cancelled ) : ?><span class="im-badge">Ακυρώθηκε</span><?php else : ?><span class="im-when" hidden></span><?php endif; ?></p>
				<h<?php echo (int) $level; ?> class="im-title"><?php echo esc_html( $e['title'] ); ?></h<?php echo (int) $level; ?>>
				<?php if ( $meta ) : ?>
					<p class="im-meta"><?php foreach ( $meta as $key => $value ) : ?><span><?php echo self::icon( $key ); // phpcs:ignore WordPress.Security.EscapeOutput -- σταθερό SVG ?><span class="im-sr"><?php echo esc_html( $labels[ $key ] ); ?>: </span><?php echo esc_html( $value ); ?></span><?php endforeach; ?></p>
				<?php endif; ?>
				<?php if ( '' !== $e['text'] ) : ?><p class="im-text"><?php echo nl2br( esc_html( $e['text'] ) ); ?></p><?php endif; ?>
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
				<button type="button" role="tab" id="<?php echo esc_attr( $uid ); ?>-t1" aria-controls="<?php echo esc_attr( $uid ); ?>-list" aria-selected="true">Λίστα</button>
				<button type="button" role="tab" id="<?php echo esc_attr( $uid ); ?>-t2" aria-controls="<?php echo esc_attr( $uid ); ?>-month" aria-selected="false" tabindex="-1">Μήνας</button>
			</div>
			<?php if ( count( $cats ) > 1 ) : ?>
				<div class="im-filters" role="group" aria-label="Φίλτρο κατηγορίας" hidden>
					<button type="button" data-cat="" aria-pressed="true">Όλες</button>
					<?php foreach ( $cats as $c ) : ?>
						<button type="button" data-cat="<?php echo esc_attr( $c ); ?>" aria-pressed="false" style="--c:<?php echo esc_attr( $colors[ $c ] ?? '#5B6B7A' ); ?>"><i aria-hidden="true"></i><?php echo esc_html( $c ); ?></button>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
			<div class="im-list" id="<?php echo esc_attr( $uid ); ?>-list" role="tabpanel" aria-labelledby="<?php echo esc_attr( $uid ); ?>-t1">
				<button type="button" class="im-past-toggle" aria-expanded="false" hidden>Προηγούμενες δράσεις</button>
				<?php
				$months = array();
				foreach ( $events as $e ) {
					$months[ substr( $e['date'], 0, 7 ) ][] = $e;
				}
				foreach ( $months as $ym => $items ) {
					$old = end( $items )['date'] < $today;
					echo '<section class="im-group"' . ( $old ? ' hidden' : '' ) . '><h' . (int) $level . ' class="im-gtitle">' . esc_html( self::NOM[ (int) substr( $ym, 5 ) - 1 ] . ' ' . substr( $ym, 0, 4 ) ) . '</h' . (int) $level . '>';
					foreach ( $items as $e ) {
						echo self::card( $e, $colors, min( 6, $level + 1 ), $e['date'] < $today ? ' hidden' : '' ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped μέσα
					}
					echo '</section>';
				}
				?>
				<button type="button" class="im-more" hidden></button>
				<p class="im-empty" hidden>Δεν υπάρχουν προσεχείς δράσεις.</p>
			</div>
			<div class="im-month" id="<?php echo esc_attr( $uid ); ?>-month" role="tabpanel" aria-labelledby="<?php echo esc_attr( $uid ); ?>-t2" hidden></div>
			<details class="im-subscribe">
				<summary><?php echo self::icon( 'phone' ); // phpcs:ignore WordPress.Security.EscapeOutput -- σταθερό SVG ?>Βάλτε το ημερολόγιο στο κινητό σας</summary>
				<p>Οι δράσεις του σχολείου εμφανίζονται στο δικό σας ημερολόγιο και ενημερώνονται μόνες τους. Το κάνετε μία φορά.</p>
				<div class="im-way">
					<strong>iPhone ή iPad</strong>
					<p>Πατήστε το κουμπί από τη συσκευή και επιβεβαιώστε την εγγραφή.</p>
					<a class="im-btn" href="<?php echo esc_url( $webcal, array( 'webcal' ) ); ?>">Προσθήκη στο iPhone</a>
				</div>
				<div class="im-way">
					<strong>Κινητό Android (Google Calendar)</strong>
					<p>Η Google δέχεται την προσθήκη μόνο από υπολογιστή. Μετά το ημερολόγιο φαίνεται και στο κινητό.</p>
					<ol>
						<li>Ανοίξτε αυτή τη σελίδα σε <b>υπολογιστή</b>, με τον λογαριασμό Google που έχετε στο κινητό.</li>
						<li>Πατήστε το κουμπί και μετά «Προσθήκη».</li>
						<li>Αν δεν εμφανιστεί στο κινητό: Google Calendar → Ρυθμίσεις → το ημερολόγιο του σχολείου → ανοίξτε τον «Συγχρονισμό».</li>
					</ol>
					<a class="im-btn" href="<?php echo esc_url( 'https://calendar.google.com/calendar/r?cid=' . rawurlencode( $webcal ) ); ?>" target="_blank" rel="noopener">Προσθήκη στο Google Calendar<span class="im-sr"> (ανοίγει σε νέα καρτέλα)</span></a>
				</div>
				<div class="im-way">
					<strong><label for="<?php echo esc_attr( $uid ); ?>-feed">Outlook ή άλλη εφαρμογή</label></strong>
					<p>Αντιγράψτε τον σύνδεσμο και επικολλήστε τον στην «Προσθήκη ημερολογίου από διεύθυνση URL».</p>
					<div class="im-copy">
						<input type="text" readonly id="<?php echo esc_attr( $uid ); ?>-feed" value="<?php echo esc_url( $feed ); ?>">
						<button type="button" class="im-btn" hidden>Αντιγραφή συνδέσμου</button>
						<span class="im-sr" role="status"></span>
					</div>
				</div>
				<p class="im-note">Οι αλλαγές μπορεί να φανούν στο κινητό σας έως και μία ημέρα αργότερα. Η τελευταία εικόνα είναι πάντα σε αυτή τη σελίδα.</p>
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
