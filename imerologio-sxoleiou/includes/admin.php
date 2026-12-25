<?php
/**
 * Διαχείριση: κωδικός σύνδεσης, έτοιμα shortcodes, πλαίσιο στον πίνακα ελέγχου.
 */

defined( 'ABSPATH' ) || exit;

final class Imerologio_Admin {

	const PAGE = 'imerologio-sxoleiou';
	const CAP  = 'manage_options';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'wp_dashboard_setup', array( __CLASS__, 'dashboard' ) );
		add_action( 'admin_post_imerologio_key', array( __CLASS__, 'key' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( IMEROLOGIO_SXOLEIOU_FILE ), array( __CLASS__, 'links' ) );
	}

	public static function menu() {
		add_menu_page( 'Ημερολόγιο σχολείου', 'Ημερολόγιο', self::CAP, self::PAGE, array( __CLASS__, 'page' ), 'dashicons-calendar-alt', 57 );
	}

	private static function url() {
		return admin_url( 'admin.php?page=' . self::PAGE );
	}

	public static function links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">Ρυθμίσεις</a>' );
		return $links;
	}

	/** Νέος κωδικός ή διακοπή. Ο κωδικός φαίνεται μία φορά και μόνο σε όποιον τον ζήτησε. */
	public static function key() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'Δεν έχετε δικαίωμα για αυτή την ενέργεια.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'imerologio_key' );
		if ( isset( $_POST['stop'] ) ) {
			delete_option( Imerologio_Data::KEY );
		} else {
			set_transient( 'imerologio_code_' . get_current_user_id(), Imerologio_Data::new_code(), 5 * MINUTE_IN_SECONDS );
		}
		wp_safe_redirect( self::url() );
		exit;
	}

	private static function summary() {
		$data = Imerologio_Data::get();
		if ( '' === $data['updated'] ) {
			return Imerologio_Data::has_key() ? 'Περιμένει την πρώτη δημοσίευση από την εφαρμογή.' : 'Δεν έχει συνδεθεί ακόμη με την εφαρμογή.';
		}
		$n = count( Imerologio_Data::events() );
		return ( 1 === $n ? '1 δράση' : $n . ' δράσεις' ) . ' · τελευταία ενημέρωση ' . $data['updated'];
	}

	public static function page() {
		$slot = 'imerologio_code_' . get_current_user_id();
		$code = get_transient( $slot );
		delete_transient( $slot );
		?>
		<div class="wrap" style="max-width:820px">
			<h1>Ημερολόγιο σχολείου</h1>
			<?php echo Imerologio_Updater::notice_html(); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			<p style="font-size:14px"><strong><?php echo esc_html( self::summary() ); ?></strong></p>
			<p>Οι δράσεις γράφονται και αλλάζουν μόνο στην εφαρμογή «Γραμματεία Σχολείου». Εδώ δεν χρειάζεται να συμπληρώσετε τίποτα.</p>

			<h2>1. Σύνδεση με την εφαρμογή</h2>
			<?php if ( $code ) : ?>
				<div class="notice notice-success inline"><p><strong>Ο κωδικός σύνδεσης είναι έτοιμος.</strong> Αντιγράψτε τον τώρα, δεν θα εμφανιστεί ξανά. Στη Γραμματεία: Πρόγραμμα Δράσεων → Ρυθμίσεις → Ιστοσελίδα → επικόλληση → «Σύνδεση».</p>
				<p><input type="text" readonly class="large-text code" id="im-code" value="<?php echo esc_attr( $code ); ?>" aria-label="Κωδικός σύνδεσης" onfocus="this.select()"></p>
				<p><button type="button" class="button button-primary" data-copy="im-code">Αντιγραφή κωδικού</button></p></div>
			<?php elseif ( Imerologio_Data::has_key() ) : ?>
				<p>✓ Υπάρχει ενεργός κωδικός σύνδεσης. Νέος κωδικός χρειάζεται μόνο αν χάθηκε ο παλιός ή αλλάξατε υπολογιστή χωρίς τα δεδομένα· ο προηγούμενος τότε παύει να ισχύει.</p>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="imerologio_key">
				<?php wp_nonce_field( 'imerologio_key' ); ?>
				<button class="button<?php echo Imerologio_Data::has_key() ? '' : ' button-primary'; ?>">Νέος κωδικός σύνδεσης</button>
				<?php if ( Imerologio_Data::has_key() ) : ?>
					<button class="button" name="stop" value="1" onclick="return confirm('Να διακοπεί η σύνδεση; Το ημερολόγιο μένει όπως είναι, αλλά η εφαρμογή δεν θα μπορεί να το ενημερώνει.')">Διακοπή σύνδεσης</button>
				<?php endif; ?>
			</form>

			<h2>2. Εμφάνιση στις σελίδες</h2>
			<p>Αντιγράψτε και επικολλήστε στη σελίδα (στο Flatsome: στοιχείο «Text» ή «HTML»).</p>
			<table class="form-table" role="presentation">
				<tr><th scope="row"><label for="im-s1">Πλήρες ημερολόγιο</label></th><td><input type="text" readonly class="regular-text code" id="im-s1" value="[imerologio_sxoleiou]" onfocus="this.select()"> <button type="button" class="button" data-copy="im-s1">Αντιγραφή</button></td></tr>
				<tr><th scope="row"><label for="im-s2">Επόμενες δράσεις (αρχική)</label></th><td><input type="text" readonly class="regular-text code" id="im-s2" value='[imerologio_epomenes plithos="3"]' onfocus="this.select()"> <button type="button" class="button" data-copy="im-s2">Αντιγραφή</button></td></tr>
			</table>
			<p class="description">Ημερολόγιο Σχολείου <?php echo esc_html( Imerologio_Sxoleiou::VERSION ); ?></p>
			<script>
			document.querySelectorAll('[data-copy]').forEach(function (b) {
				b.addEventListener('click', function () {
					var i = document.getElementById(b.dataset.copy), done = function () { b.textContent = '✓ Αντιγράφηκε'; };
					i.focus(); i.select();
					if (navigator.clipboard) { navigator.clipboard.writeText(i.value).then(done, function () { document.execCommand('copy'); done(); }); } else { document.execCommand('copy'); done(); }
				});
			});
			</script>
		</div>
		<?php
	}

	public static function dashboard() {
		if ( current_user_can( self::CAP ) ) {
			wp_add_dashboard_widget( 'imerologio_sxoleiou', 'Ημερολόγιο σχολείου', array( __CLASS__, 'box' ) );
		}
	}

	public static function box() {
		echo Imerologio_Updater::notice_html(); // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<p>' . esc_html( self::summary() ) . '</p>';
		$today = wp_date( 'Y-m-d' );
		$next  = array_slice(
			array_filter(
				Imerologio_Data::events(),
				static function ( $e ) use ( $today ) {
					return $e['date'] >= $today && 'Ακυρώθηκε' !== $e['status'];
				}
			),
			0,
			3
		);
		if ( $next ) {
			echo '<ul>';
			foreach ( $next as $e ) {
				echo '<li><strong>' . esc_html( implode( '/', array_reverse( explode( '-', $e['date'] ) ) ) ) . '</strong> ' . esc_html( $e['title'] ) . '</li>';
			}
			echo '</ul>';
		}
		echo '<p><a class="button" href="' . esc_url( self::url() ) . '">Ρυθμίσεις ημερολογίου</a></p>';
	}
}

Imerologio_Admin::init();
