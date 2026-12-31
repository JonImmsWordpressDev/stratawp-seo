<?php
/**
 * Local SEO — NAP (name/address/phone), opening hours, geo, area served,
 * and LocalBusiness JSON-LD output for brick-and-mortar / service-area sites.
 *
 * Settings page lives at admin.php?page=swps-local-seo. Schema is injected
 * on the homepage (and optionally a designated "contact" page) via wp_head.
 * Defers entirely when Yoast / RankMath / AIOSEO are active (same as
 * SWPS_Schema).
 *
 * @package StrataWP_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SWPS_Local_SEO {

	public const OPTION_KEY = 'swps_local_seo';

	/**
	 * Schema.org LocalBusiness sub-types we surface in the picker.
	 * Not exhaustive — covers the most common small-business cases.
	 */
	public const BUSINESS_TYPES = array(
		'LocalBusiness'               => 'Local business (generic)',
		'Restaurant'                  => 'Restaurant',
		'CafeOrCoffeeShop'            => 'Cafe / coffee shop',
		'Bakery'                      => 'Bakery',
		'Store'                       => 'Store / retail',
		'ClothingStore'               => 'Clothing store',
		'GroceryStore'                => 'Grocery store',
		'Dentist'                     => 'Dentist',
		'MedicalClinic'               => 'Medical clinic',
		'Physician'                   => 'Physician',
		'HealthAndBeautyBusiness'     => 'Health & beauty',
		'BeautySalon'                 => 'Beauty salon',
		'HairSalon'                   => 'Hair salon',
		'DaySpa'                      => 'Day spa',
		'AutoRepair'                  => 'Auto repair',
		'Plumber'                     => 'Plumber',
		'Electrician'                 => 'Electrician',
		'HVACBusiness'                => 'HVAC',
		'RoofingContractor'           => 'Roofing contractor',
		'GeneralContractor'           => 'General contractor',
		'HomeAndConstructionBusiness' => 'Home & construction',
		'RealEstateAgent'             => 'Real estate agent',
		'LegalService'                => 'Legal services',
		'Attorney'                    => 'Attorney',
		'AccountingService'           => 'Accounting',
		'FinancialService'            => 'Financial services',
		'InsuranceAgency'             => 'Insurance',
		'TravelAgency'                => 'Travel agency',
		'Hotel'                       => 'Hotel',
		'LodgingBusiness'             => 'Lodging',
		'GymLocation'                 => 'Gym',
		'SportsActivityLocation'      => 'Sports / fitness',
		'ChildCare'                   => 'Childcare',
		'EducationOrganization'       => 'Education',
		'ProfessionalService'         => 'Professional services',
	);

	public const DAYS = array(
		'Monday'    => 'Mon',
		'Tuesday'   => 'Tue',
		'Wednesday' => 'Wed',
		'Thursday'  => 'Thu',
		'Friday'    => 'Fri',
		'Saturday'  => 'Sat',
		'Sunday'    => 'Sun',
	);

	/**
	 * Most special-hours rows kept on save.
	 */
	public const MAX_SPECIAL_HOURS = 30;

	/**
	 * Days a special-hours row is kept after it ends, so a row that just
	 * passed does not vanish while the owner is looking at it.
	 */
	public const SPECIAL_HOURS_KEEP_DAYS = 30;

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menu' ), 20 );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );

		// The LocalBusiness node is absorbed into the main SWPS_Schema @graph (with an
		// @id and a founder link to the site entity) via SWPS_Schema::add_local_business_node(),
		// rather than emitted as a disconnected standalone <script> block.
	}

	public function register_menu(): void {
		add_submenu_page(
			'stratawp-seo',
			__( 'Local SEO', 'stratawp-seo' ),
			__( 'Local SEO', 'stratawp-seo' ),
			'manage_options',
			'swps-local-seo',
			array( $this, 'render_page' )
		);
	}

	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'stratawp-seo' ) );
		}
		require SWPS_PLUGIN_DIR . 'templates/local-seo-page.php';
	}

	public function enqueue_assets( string $hook ): void {
		if ( 'stratawp-seo_page_swps-local-seo' !== $hook ) {
			return;
		}
		wp_enqueue_style(
			'swps-page-local-seo',
			SWPS_PLUGIN_URL . 'admin/css/pages/local-seo.css',
			array( 'swps-tokens', 'swps-components', 'swps-templates' ),
			SWPS_VERSION
		);
	}

	// ---------- Settings ----------

	public function register_settings(): void {
		register_setting(
			'swps_local_seo_group',
			self::OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => $this->defaults(),
			)
		);
	}

	public static function defaults(): array {
		return array(
			'enabled'       => 0,
			'business_type' => 'LocalBusiness',
			'name'          => '',
			'phone'         => '',
			'email'         => '',
			'special_hours' => array(),
			'price_range'   => '',
			'street'        => '',
			'locality'      => '',
			'region'        => '',
			'postal_code'   => '',
			'country'       => '',
			'latitude'      => '',
			'longitude'     => '',
			'area_served'   => '', // newline-separated list
			'hours'         => array(), // day => [ 'open' => 'HH:MM', 'close' => 'HH:MM', 'closed' => 0 ]
			'place_id'      => '', // Google Business Profile place ID (optional)
		);
	}

	public function get(): array {
		$stored = get_option( self::OPTION_KEY, array() );
		return wp_parse_args( is_array( $stored ) ? $stored : array(), $this->defaults() );
	}

	public function is_enabled(): bool {
		$data = $this->get();
		if ( empty( $data['enabled'] ) ) {
			return false;
		}
		// Need at least a name + locality to publish anything meaningful.
		return '' !== trim( (string) $data['name'] ) && '' !== trim( (string) $data['locality'] );
	}

	public function sanitize( $input ): array {
		$defaults = $this->defaults();
		$clean    = $defaults;

		if ( ! is_array( $input ) ) {
			return $clean;
		}

		$clean['enabled']       = empty( $input['enabled'] ) ? 0 : 1;
		$clean['business_type'] = isset( $input['business_type'], self::BUSINESS_TYPES[ $input['business_type'] ] )
			? sanitize_text_field( $input['business_type'] )
			: 'LocalBusiness';

		foreach ( array( 'name', 'phone', 'price_range', 'street', 'locality', 'region', 'postal_code', 'country', 'place_id' ) as $key ) {
			$clean[ $key ] = isset( $input[ $key ] ) ? sanitize_text_field( $input[ $key ] ) : '';
		}

		$clean['email'] = isset( $input['email'] ) ? sanitize_email( $input['email'] ) : '';

		$geo                = self::sanitize_geo( $input['latitude'] ?? '', $input['longitude'] ?? '' );
		$clean['latitude']  = $geo['latitude'];
		$clean['longitude'] = $geo['longitude'];
		foreach ( $geo['rejected'] as $field ) {
			add_settings_error(
				self::OPTION_KEY,
				'swps_geo_' . $field,
				'latitude' === $field
					? __( 'Latitude was not saved: enter a number from -90 to 90, or paste both coordinates as Google Maps copies them.', 'stratawp-seo' )
					: __( 'Longitude was not saved: enter a number from -180 to 180, or paste both coordinates as Google Maps copies them.', 'stratawp-seo' ),
				'warning'
			);
		}

		// Area served — newline-separated list, one location per line.
		$area_raw             = isset( $input['area_served'] ) ? (string) $input['area_served'] : '';
		$lines                = array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', $area_raw ) ?: array() ) );
		$lines                = array_map( 'sanitize_text_field', $lines );
		$clean['area_served'] = implode( "\n", array_slice( $lines, 0, 25 ) );

		// Hours — keyed by canonical day name.
		$clean['hours'] = self::sanitize_hours( $input['hours'] ?? array() );

		$half_filled = self::half_filled_days( $input['hours'] ?? array() );
		if ( ! empty( $half_filled ) ) {
			add_settings_error(
				self::OPTION_KEY,
				'swps_half_filled_hours',
				sprintf(
					/* translators: %s: comma-separated day names */
					__( 'Hours for %s have an opening time without a closing time, or the other way round. Those hours are left out of the schema, so search engines may show the day as closed. Add the missing time, or tick Closed.', 'stratawp-seo' ),
					implode( ', ', $half_filled )
				),
				'warning'
			);
		}

		$today                  = (string) wp_date( 'Y-m-d' );
		$clean['special_hours'] = self::sanitize_special_hours( $input['special_hours'] ?? array(), $today );
		$over_cap               = self::special_hours_over_cap( $input['special_hours'] ?? array(), $today );
		if ( $over_cap > 0 ) {
			add_settings_error(
				self::OPTION_KEY,
				'swps_special_hours_cap',
				sprintf(
					/* translators: 1: number of rows not saved, 2: most rows kept */
					_n(
						'%1$d upcoming special hours row was not saved: at most %2$d upcoming rows are kept, the soonest first.',
						'%1$d upcoming special hours rows were not saved: at most %2$d upcoming rows are kept, the soonest first.',
						$over_cap,
						'stratawp-seo'
					),
					$over_cap,
					self::MAX_SPECIAL_HOURS
				),
				'warning'
			);
		}

		return $clean;
	}

	/**
	 * Clean the latitude and longitude fields.
	 *
	 * Google Maps copies both coordinates as one string ("41.25650, -95.93450").
	 * Pasted into either field while the other is empty, it fills both, in that
	 * order. A value that is not a number, or is outside -90..90 (latitude) or
	 * -180..180 (longitude), is stored empty and its field is listed in
	 * `rejected`, so the settings page can say it was not saved.
	 *
	 * @param mixed $lat_in Raw latitude from the settings form.
	 * @param mixed $lng_in Raw longitude from the settings form.
	 * @return array{latitude: string, longitude: string, rejected: list<string>}
	 */
	public static function sanitize_geo( $lat_in, $lng_in ): array {
		$raw = array(
			'latitude'  => is_scalar( $lat_in ) ? trim( (string) $lat_in ) : '',
			'longitude' => is_scalar( $lng_in ) ? trim( (string) $lng_in ) : '',
		);

		$pair   = '/^([-+]?\d+(?:\.\d+)?)\s*(?:,\s*|\s+)([-+]?\d+(?:\.\d+)?)$/';
		$others = array(
			'latitude'  => 'longitude',
			'longitude' => 'latitude',
		);
		foreach ( $others as $field => $other ) {
			if ( '' === $raw[ $other ] && preg_match( $pair, $raw[ $field ], $m ) ) {
				$raw = array(
					'latitude'  => $m[1],
					'longitude' => $m[2],
				);
				break;
			}
		}

		$limits = array(
			'latitude'  => 90.0,
			'longitude' => 180.0,
		);
		$out    = array(
			'latitude'  => '',
			'longitude' => '',
			'rejected'  => array(),
		);
		foreach ( $limits as $field => $limit ) {
			if ( '' === $raw[ $field ] ) {
				continue;
			}
			if ( is_numeric( $raw[ $field ] ) && abs( (float) $raw[ $field ] ) <= $limit ) {
				$out[ $field ] = (string) (float) $raw[ $field ];
			} else {
				$out['rejected'][] = $field;
			}
		}
		return $out;
	}

	/**
	 * Clean the weekly hours, keyed by canonical day name.
	 *
	 * Each day has `open` / `close` and an optional second range in `open2` /
	 * `close2` (split hours, e.g. a lunch break). The second range is kept only
	 * when both of its times are set. "Closed" clears every time.
	 *
	 * A day open around the clock is stored as 00:00 to 23:59, the time Google
	 * reads as open all day (00:00 to 00:00 means closed all day): from the
	 * "Open 24 hours" box (`all_day`), or from 00:00 to 00:00 or 00:00 to
	 * 24:00. A close of 24:00 in any range is stored as 23:59.
	 *
	 * @param mixed $hours_in Raw hours from the settings form.
	 * @return array<string, array{closed: int, open: string, close: string, open2: string, close2: string}>
	 */
	public static function sanitize_hours( $hours_in ): array {
		$hours_in = is_array( $hours_in ) ? $hours_in : array();
		$hours    = array();
		foreach ( array_keys( self::DAYS ) as $day ) {
			$row    = isset( $hours_in[ $day ] ) && is_array( $hours_in[ $day ] ) ? $hours_in[ $day ] : array();
			$closed = ! empty( $row['closed'] ) ? 1 : 0;
			$open   = isset( $row['open'] ) ? self::normalize_time( (string) $row['open'] ) : '';
			$close  = isset( $row['close'] ) ? self::normalize_close_time( (string) $row['close'] ) : '';
			$open2  = isset( $row['open2'] ) ? self::normalize_time( (string) $row['open2'] ) : '';
			$close2 = isset( $row['close2'] ) ? self::normalize_close_time( (string) $row['close2'] ) : '';
			if ( ! empty( $row['all_day'] ) || ( '00:00' === $open && in_array( $close, array( '00:00', '23:59' ), true ) ) ) {
				$open   = '00:00';
				$close  = '23:59';
				$open2  = '';
				$close2 = '';
			}
			if ( $closed || '' === $open2 || '' === $close2 ) {
				$open2  = '';
				$close2 = '';
			}
			$hours[ $day ] = array(
				'closed' => $closed,
				'open'   => $closed ? '' : $open,
				'close'  => $closed ? '' : $close,
				'open2'  => $open2,
				'close2' => $close2,
			);
		}
		return $hours;
	}

	/**
	 * The days, in day order, where a range has an opening time without a
	 * closing time or the other way round. The schema leaves such a range out,
	 * so a day with nothing else is published as closed. Closed and "Open 24
	 * hours" days are not listed.
	 *
	 * Reads the raw form input, because sanitize_hours() drops a half-filled
	 * second range.
	 *
	 * @param mixed $hours_in Raw hours from the settings form.
	 * @return array<int, string> Canonical day names.
	 */
	public static function half_filled_days( $hours_in ): array {
		$hours_in = is_array( $hours_in ) ? $hours_in : array();
		$days     = array();
		foreach ( array_keys( self::DAYS ) as $day ) {
			$row = isset( $hours_in[ $day ] ) && is_array( $hours_in[ $day ] ) ? $hours_in[ $day ] : array();
			if ( ! empty( $row['closed'] ) || ! empty( $row['all_day'] ) ) {
				continue;
			}
			foreach ( array( array( 'open', 'close' ), array( 'open2', 'close2' ) ) as $keys ) {
				$open  = isset( $row[ $keys[0] ] ) ? self::normalize_time( (string) $row[ $keys[0] ] ) : '';
				$close = isset( $row[ $keys[1] ] ) ? self::normalize_close_time( (string) $row[ $keys[1] ] ) : '';
				if ( ( '' === $open ) !== ( '' === $close ) ) {
					$days[] = $day;
					break;
				}
			}
		}
		return $days;
	}

	/**
	 * Build the openingHoursSpecification list from stored weekly hours: one
	 * entry per complete range, in day order, the earlier range first. A day
	 * stored as 00:00 to 00:00 (saved before all-day hours were handled) is
	 * printed as open all day, 00:00 to 23:59.
	 *
	 * @param mixed $hours Stored hours keyed by canonical day name.
	 * @return array<int, array<string, string>>
	 */
	public static function opening_hours_spec( $hours ): array {
		$hours   = is_array( $hours ) ? $hours : array();
		$opening = array();
		foreach ( array_keys( self::DAYS ) as $day ) {
			$row = $hours[ $day ] ?? array();
			if ( ! is_array( $row ) || empty( $row ) || ! empty( $row['closed'] ) ) {
				continue;
			}
			if ( '00:00' === ( $row['open'] ?? '' ) && '00:00' === ( $row['close'] ?? '' ) ) {
				$opening[] = array(
					'@type'     => 'OpeningHoursSpecification',
					'dayOfWeek' => 'https://schema.org/' . $day,
					'opens'     => '00:00',
					'closes'    => '23:59',
				);
				continue;
			}
			$ranges = array();
			foreach ( array( array( 'open', 'close' ), array( 'open2', 'close2' ) ) as $keys ) {
				$open  = (string) ( $row[ $keys[0] ] ?? '' );
				$close = (string) ( $row[ $keys[1] ] ?? '' );
				if ( '' !== $open && '' !== $close ) {
					$ranges[] = array( $open, $close );
				}
			}
			usort(
				$ranges,
				static function ( array $a, array $b ): int {
					return $a[0] <=> $b[0];
				}
			);
			foreach ( $ranges as $range ) {
				$opening[] = array(
					'@type'     => 'OpeningHoursSpecification',
					'dayOfWeek' => 'https://schema.org/' . $day,
					'opens'     => $range[0],
					'closes'    => $range[1],
				);
			}
		}
		return $opening;
	}

	/**
	 * Whether a stored weekly hours row is open all day (00:00 to 23:59 and
	 * not closed). The settings page ticks "Open 24 hours" for such a day.
	 *
	 * @param mixed $row Stored hours for one day.
	 * @return bool
	 */
	public static function is_all_day( $row ): bool {
		return is_array( $row )
			&& empty( $row['closed'] )
			&& '00:00' === ( $row['open'] ?? '' )
			&& '23:59' === ( $row['close'] ?? '' )
			&& '' === ( $row['open2'] ?? '' );
	}

	/**
	 * Clean the special (holiday / one-off) hours rows, stored under
	 * `special_hours` as a list of from / to (Y-m-d), closed, open and close.
	 *
	 * A row needs a valid start date. An empty end date means a single day, and
	 * a reversed range is swapped. An open row needs both times; a row that is
	 * neither closed nor fully timed is dropped. Rows come back sorted by start
	 * date, at most MAX_SPECIAL_HOURS of them.
	 *
	 * With $today, rows that ended more than SPECIAL_HOURS_KEEP_DAYS days ago
	 * are dropped, and the cap keeps rows that have not ended yet first (the
	 * soonest), then the most recently ended ones. Without it, the cap keeps
	 * the earliest rows.
	 *
	 * @param mixed  $rows  Raw rows from the settings form.
	 * @param string $today Today's date (Y-m-d) in the site timezone, or ''.
	 * @return array<int, array{from: string, to: string, closed: int, open: string, close: string}>
	 */
	public static function sanitize_special_hours( $rows, string $today = '' ): array {
		$clean = self::valid_special_rows( $rows );
		$today = self::normalize_date( $today );

		if ( '' !== $today ) {
			$keep_from = gmdate( 'Y-m-d', (int) strtotime( $today . ' 00:00:00 UTC -' . self::SPECIAL_HOURS_KEEP_DAYS . ' days' ) );
			$upcoming  = array();
			$past      = array();
			foreach ( $clean as $row ) {
				if ( $row['to'] >= $today ) {
					$upcoming[] = $row;
				} elseif ( $row['to'] >= $keep_from ) {
					$past[] = $row;
				}
			}
			usort(
				$past,
				static function ( array $a, array $b ): int {
					return array( $b['to'], $b['from'] ) <=> array( $a['to'], $a['from'] );
				}
			);
			$clean = array_merge( $upcoming, $past );
		}

		$clean = array_slice( $clean, 0, self::MAX_SPECIAL_HOURS );
		usort(
			$clean,
			static function ( array $a, array $b ): int {
				return array( $a['from'], $a['to'] ) <=> array( $b['from'], $b['to'] );
			}
		);
		return $clean;
	}

	/**
	 * How many valid rows that have not ended by $today are beyond the cap,
	 * so sanitize_special_hours() leaves them out.
	 *
	 * @param mixed  $rows  Raw rows from the settings form.
	 * @param string $today Today's date (Y-m-d) in the site timezone.
	 * @return int
	 */
	public static function special_hours_over_cap( $rows, string $today ): int {
		$upcoming = 0;
		foreach ( self::valid_special_rows( $rows ) as $row ) {
			if ( $row['to'] >= $today ) {
				++$upcoming;
			}
		}
		return max( 0, $upcoming - self::MAX_SPECIAL_HOURS );
	}

	/**
	 * The valid special-hours rows, cleaned and sorted by start date, uncapped.
	 *
	 * @param mixed $rows Raw rows.
	 * @return array<int, array{from: string, to: string, closed: int, open: string, close: string}>
	 */
	private static function valid_special_rows( $rows ): array {
		if ( ! is_array( $rows ) ) {
			return array();
		}

		$clean = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$from = self::normalize_date( (string) ( $row['from'] ?? '' ) );
			if ( '' === $from ) {
				continue;
			}
			$to = self::normalize_date( (string) ( $row['to'] ?? '' ) );
			if ( '' === $to ) {
				$to = $from;
			} elseif ( $to < $from ) {
				list( $from, $to ) = array( $to, $from );
			}

			$closed = ! empty( $row['closed'] ) ? 1 : 0;
			$open   = $closed ? '' : self::normalize_time( (string) ( $row['open'] ?? '' ) );
			$close  = $closed ? '' : self::normalize_time( (string) ( $row['close'] ?? '' ) );
			if ( ! $closed && ( '' === $open || '' === $close ) ) {
				continue;
			}

			$clean[] = array(
				'from'   => $from,
				'to'     => $to,
				'closed' => $closed,
				'open'   => $open,
				'close'  => $close,
			);
		}

		usort(
			$clean,
			static function ( array $a, array $b ): int {
				return array( $a['from'], $a['to'] ) <=> array( $b['from'], $b['to'] );
			}
		);

		return $clean;
	}

	/**
	 * Build specialOpeningHoursSpecification entries for the special hours
	 * that end on or after $today. Closed days use opens and closes of 00:00.
	 *
	 * @param mixed  $rows  Stored (sanitized) special hours rows.
	 * @param string $today Today's date (Y-m-d) in the site timezone.
	 * @return array<int, array<string, string>>
	 */
	public static function special_hours_spec( $rows, string $today ): array {
		if ( ! is_array( $rows ) ) {
			return array();
		}

		$spec = array();
		foreach ( self::sanitize_special_hours( $rows, $today ) as $row ) {
			if ( $row['to'] < $today ) {
				continue;
			}
			$spec[] = array(
				'@type'        => 'OpeningHoursSpecification',
				'validFrom'    => $row['from'],
				'validThrough' => $row['to'],
				'opens'        => $row['closed'] ? '00:00' : $row['open'],
				'closes'       => $row['closed'] ? '00:00' : $row['close'],
			);
		}
		return $spec;
	}

	/**
	 * A valid Y-m-d calendar date, or '' for anything else.
	 *
	 * @param string $val Raw date.
	 * @return string
	 */
	private static function normalize_date( string $val ): string {
		$val = trim( $val );
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $val, $m ) ) {
			return '';
		}
		return checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ? $val : '';
	}

	/**
	 * A 24-hour HH:MM time, or '' for anything else.
	 *
	 * @param string $val Raw time.
	 * @return string
	 */
	private static function normalize_time( string $val ): string {
		$val = trim( $val );
		if ( '' === $val ) {
			return '';
		}
		if ( preg_match( '/^([01]?\d|2[0-3]):([0-5]\d)$/', $val, $m ) ) {
			return sprintf( '%02d:%02d', (int) $m[1], (int) $m[2] );
		}
		return '';
	}

	/**
	 * A closing time: as normalize_time(), plus 24:00 (end of the day), which
	 * is stored as 23:59.
	 *
	 * @param string $val Raw time.
	 * @return string
	 */
	private static function normalize_close_time( string $val ): string {
		return '24:00' === trim( $val ) ? '23:59' : self::normalize_time( $val );
	}

	// ---------- Schema ----------

	/**
	 * Output LocalBusiness JSON-LD on the homepage (and any page slug listed
	 * via the `swps_local_seo_schema_pages` filter — defaults to homepage only).
	 */
	public function output_schema(): void {
		$show_on_home = is_front_page() || is_home();

		/**
		 * Filter which contexts get the LocalBusiness schema.
		 *
		 * @param bool $show True to emit on this request.
		 */
		$show = (bool) apply_filters( 'swps_local_seo_emit', $show_on_home );

		if ( ! $show ) {
			return;
		}

		$schema = $this->build_schema();
		if ( empty( $schema ) ) {
			return;
		}

        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON-LD.
		echo '<script type="application/ld+json">'
			. wp_json_encode( $schema, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_HEX_TAG )
			. '</script>' . "\n";
	}

	public function build_schema(): array {
		$node = self::graph_node();
		if ( empty( $node ) ) {
			return array();
		}
		return array_merge( array( '@context' => 'https://schema.org' ), $node );
	}

	/**
	 * Build the LocalBusiness node for embedding in the main schema @graph.
	 *
	 * Carries a stable @id (#localbusiness) and a link to the site's
	 * Person/Organization entity, so the business is connected within the graph
	 * instead of floating as a disconnected node. No @context — the @graph
	 * envelope carries it. Empty array when not configured (no name set).
	 *
	 * @return array
	 */
	public static function graph_node(): array {
		$stored = get_option( self::OPTION_KEY, array() );
		$d      = wp_parse_args( is_array( $stored ) ? $stored : array(), self::defaults() );

		if ( '' === trim( (string) $d['name'] ) ) {
			return array();
		}

		$schema = array(
			'@type' => $d['business_type'] ?: 'LocalBusiness',
			'@id'   => SWPS_Schema_Graph::local_business_id(),
			'name'  => $d['name'],
			'url'   => home_url( '/' ),
		);

		// Describe the business with the site description already used for
		// llms.txt and AI context, so it is maintained in one place.
		$description = SWPS_Schema_Graph::business_description( (string) get_option( 'swps_site_description', '' ) );
		if ( '' !== $description ) {
			$schema['description'] = $description;
		}

		// Connect the business to the site entity so the node is linked in the graph.
		if ( 'Person' === get_option( 'swps_schema_entity_type', 'Organization' ) ) {
			$schema['founder'] = array( '@id' => SWPS_Schema_Graph::org_id() );
		} else {
			$schema['parentOrganization'] = array( '@id' => SWPS_Schema_Graph::org_id() );
		}

		if ( '' !== trim( $d['phone'] ) ) {
			$schema['telephone'] = SWPS_Schema_Graph::format_telephone( (string) $d['phone'], (string) $d['country'], (string) get_locale() );
		}
		if ( '' !== trim( $d['email'] ) ) {
			$schema['email'] = $d['email'];
		}
		if ( '' !== trim( $d['price_range'] ) ) {
			$schema['priceRange'] = $d['price_range'];
		}

		$address = array();
		if ( '' !== trim( $d['street'] ) ) {
			$address['streetAddress'] = $d['street']; }
		if ( '' !== trim( $d['locality'] ) ) {
			$address['addressLocality'] = $d['locality']; }
		if ( '' !== trim( $d['region'] ) ) {
			$address['addressRegion'] = $d['region']; }
		if ( '' !== trim( $d['postal_code'] ) ) {
			$address['postalCode'] = $d['postal_code']; }
		if ( '' !== trim( $d['country'] ) ) {
			$address['addressCountry'] = $d['country']; }
		if ( ! empty( $address ) ) {
			$address['@type']  = 'PostalAddress';
			$schema['address'] = $address;
		}

		$lat = SWPS_Schema_Graph::format_coordinate( $d['latitude'] );
		$lng = SWPS_Schema_Graph::format_coordinate( $d['longitude'] );
		if ( '' !== $lat && '' !== $lng ) {
			$schema['geo'] = array(
				'@type'     => 'GeoCoordinates',
				'latitude'  => $lat,
				'longitude' => $lng,
			);
		}

		// Logo / image: reuse the existing organization logo setting if present.
		$logo = get_option( 'swps_schema_logo', '' );
		if ( ! empty( $logo ) ) {
			$schema['image'] = $logo;
			$schema['logo']  = $logo;
		}

		// Hours: one entry per range, so split hours list a weekday twice.
		$opening = self::opening_hours_spec( $d['hours'] );
		if ( ! empty( $opening ) ) {
			$schema['openingHoursSpecification'] = $opening;
		}

		// Holiday and one-off hours that have not ended yet override the weekly hours.
		$special = self::special_hours_spec( $d['special_hours'], (string) wp_date( 'Y-m-d' ) );
		if ( ! empty( $special ) ) {
			$schema['specialOpeningHoursSpecification'] = $special;
		}

		// Area served.
		$area_lines = array_filter( array_map( 'trim', explode( "\n", (string) $d['area_served'] ) ) );
		if ( ! empty( $area_lines ) ) {
			$schema['areaServed'] = array_values( $area_lines );
		}

		// Same-as: reuse existing social profiles.
		$social_raw = (string) get_option( 'swps_schema_social_profiles', '' );
		if ( '' !== trim( $social_raw ) ) {
			$urls = array_filter( array_map( 'trim', explode( "\n", $social_raw ) ) );
			if ( ! empty( $urls ) ) {
				$schema['sameAs'] = array_values( $urls );
			}
		}

		// Google Place ID — optional hasMap.
		if ( '' !== trim( (string) $d['place_id'] ) ) {
			$schema['hasMap'] = 'https://www.google.com/maps/place/?q=place_id:' . rawurlencode( $d['place_id'] );
		}

		/**
		 * Filter the LocalBusiness schema before output.
		 *
		 * @param array $schema  The assembled schema array.
		 * @param array $data    Raw settings.
		 */
		return (array) apply_filters( 'swps_local_seo_schema', $schema, $d );
	}
}
