<?php
/**
 * Known vulnerabilities (CVE) of WordPress core, every installed plugin (active and inactive) and every theme.
 *
 * Source: WPVulnerability (https://www.wpvulnerability.com/, API https://www.wpvulnerability.net/) – free, no key,
 * one request per plugin/theme slug, data under CC0. It aggregates CVE/NVD, EUVD, JVN, Patchstack, WPScan and Wordfence.
 *   GET /plugin/{slug}/  /theme/{slug}/   → data.vulnerability[] with operator {min_version, min_operator,
 *                                          max_version, max_operator, unfixed, closed}, source[] (CVE ids + links), impact (CVSS)
 *   GET /core/{version}/                  → data.vulnerability[] already matched to exactly this version (no operator)
 * Operators follow PHP version_compare() (lt, le, eq, ne, gt, ge); a missing bound means "no bound";
 * unfixed = "1" means no fixed release exists (the range still applies; no bounds + unfixed = all versions).
 *
 * Storage (all autoload = no):
 *   plakette_vulns_feed   cache per component: "plugin:slug" | "theme:slug" | "core:6.8.3" => t, v, name, list[]
 *   plakette_vulns        last evaluation: time, checked, total, pending, error, found[key => component], doubt[], list[]
 *   plakette_vulns_mailed keys "component|vuln" that were already sent by e-mail
 *   plakette_vulns_history  every finding with start, end and the reason it ended (updated | removed | corrected | doubt)
 *
 * Entries without a fix are cross-checked with the official CVE record (cve.org): brand-new entries are sometimes listed as
 * "unfixed, all versions" for a few hours although the record names the fixed version. Such findings go to "doubt", not "found".
 *
 * The matcher (affects(), fix_version(), compact()) is pure PHP without WordPress – tests/vulns-matcher.php runs it via PHP-WASM.
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'PLAKETTE_VULNS_TEST' ) ) {
	exit;
}

class Plakette_Vulns {

	const API     = 'https://www.wpvulnerability.net/';
	const SITE    = 'https://www.wpvulnerability.com/';
	const SOURCE  = 'WPVulnerability';
	const OPTION  = 'plakette_vulns';
	const FEED    = 'plakette_vulns_feed';
	const MAILED  = 'plakette_vulns_mailed';
	const DISMISS = 'plakette_vulns_dismissed';
	const CRON    = 'plakette_vulns_cron';
	const NEXT    = 'plakette_vulns_next';
	const HISTORY = 'plakette_vulns_history';
	const CHECK   = 'security_vulnerabilities';
	const CVE_API = 'https://cveawg.mitre.org/api/cve/';
	const TTL     = 72000;  // 20 h: with two runs a day every component is compared at least once a day.
	const TTL_HOT = 21600;  // 6 h for components with a finding: corrections of the database arrive with the next cron run.
	const BATCH   = 30;     // components per run
	const TIMEOUT = 8;      // seconds per request
	const OPS     = array( 'lt', 'le', 'eq', 'ne', 'gt', 'ge' );

	/** true = refresh() never uses the network (keeps page loads fast, see sync()). */
	private static $offline = false;

	/* ================================================================== pure matcher (no WordPress) */

	/**
	 * Normalises a version for comparison: trims, drops a leading "v", and makes "6.0" and "6.0.0" equal by padding the
	 * shorter of two purely numeric versions with ".0" (version_compare() would call "6.0" < "6.0.0").
	 *
	 * @return string[] [a, b]
	 */
	public static function pad( $a, $b ) {
		$a = ltrim( trim( (string) $a ), 'vV' );
		$b = ltrim( trim( (string) $b ), 'vV' );
		if ( preg_match( '/^\d+(\.\d+)*$/', $a ) && preg_match( '/^\d+(\.\d+)*$/', $b ) ) {
			$na = substr_count( $a, '.' );
			$nb = substr_count( $b, '.' );
			if ( $na < $nb ) {
				$a .= str_repeat( '.0', $nb - $na );
			} elseif ( $nb < $na ) {
				$b .= str_repeat( '.0', $na - $nb );
			}
		}
		return array( $a, $b );
	}

	/** version_compare() with an operator of the feed (lt, le, eq, ne, gt, ge). */
	public static function cmp( $version, $other, $op ) {
		list( $a, $b ) = self::pad( $version, $other );
		return (bool) version_compare( $a, $b, $op );
	}

	/** @return array operator with normalised types (null for missing parts, unfixed as bool). */
	public static function operator( $op ) {
		$op  = is_array( $op ) ? $op : array();
		$get = function ( $k ) use ( $op ) {
			return isset( $op[ $k ] ) && '' !== trim( (string) $op[ $k ] ) ? trim( (string) $op[ $k ] ) : null;
		};
		$min_o = $get( 'min_operator' );
		$max_o = $get( 'max_operator' );
		return array(
			'min_version'  => $get( 'min_version' ),
			'min_operator' => null === $min_o ? null : strtolower( $min_o ),
			'max_version'  => $get( 'max_version' ),
			'max_operator' => null === $max_o ? null : strtolower( $max_o ),
			'unfixed'      => isset( $op['unfixed'] ) && '1' === (string) $op['unfixed'],
		);
	}

	/**
	 * Is $version inside the affected range? Exactly the feed's semantics; never guesses:
	 * - empty installed version or an unknown operator → false (cannot be decided)
	 * - each given bound must hold (version_compare with that operator)
	 * - no bound at all: affected only when the entry is marked unfixed (= all versions)
	 */
	public static function affects( $version, $op ) {
		if ( '' === trim( (string) $version ) ) {
			return false;
		}
		$op      = self::operator( $op );
		$has_min = null !== $op['min_version'] || null !== $op['min_operator'];
		$has_max = null !== $op['max_version'] || null !== $op['max_operator'];
		if ( ! $has_min && ! $has_max ) {
			return $op['unfixed'];
		}
		foreach ( array( 'min', 'max' ) as $side ) {
			if ( ! ( 'min' === $side ? $has_min : $has_max ) ) {
				continue;
			}
			$v = $op[ $side . '_version' ];
			$o = $op[ $side . '_operator' ];
			if ( null === $v || ! in_array( $o, self::OPS, true ) ) {
				return false; // Incomplete bound – cannot be evaluated.
			}
			if ( ! self::cmp( $version, $v, $o ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * First safe version according to the entry.
	 *
	 * @return array|null ['version' => '5.3.2', 'exact' => true]   lt  → fixed in exactly this version
	 *                    ['version' => '9.1.1.1', 'exact' => false] le/eq → fixed in a release after this one
	 *                    null                                        unfixed or no upper bound → no fix known
	 */
	public static function fix_version( $op ) {
		$op = self::operator( $op );
		if ( $op['unfixed'] || null === $op['max_version'] ) {
			return null;
		}
		if ( 'lt' === $op['max_operator'] ) {
			return array( 'version' => $op['max_version'], 'exact' => true );
		}
		if ( in_array( $op['max_operator'], array( 'le', 'eq' ), true ) ) {
			return array( 'version' => $op['max_version'], 'exact' => false );
		}
		return null;
	}

	/** Highest of several fix_version() results; null when one of them has no fix. */
	public static function needed_fix( array $ops ) {
		$best = false;
		foreach ( $ops as $op ) {
			$f = self::fix_version( $op );
			if ( null === $f ) {
				return null;
			}
			if ( false === $best || self::cmp( $f['version'], $best['version'], 'gt' ) || ( self::cmp( $f['version'], $best['version'], 'eq' ) && ! $f['exact'] ) ) {
				$best = $f;
			}
		}
		return false === $best ? null : $best;
	}

	/** CVSS score → severity key (CVSS v3/v4 bands). */
	public static function severity( $score ) {
		if ( null === $score ) {
			return '';
		}
		$score = (float) $score;
		return $score >= 9 ? 'critical' : ( $score >= 7 ? 'high' : ( $score >= 4 ? 'medium' : ( $score > 0 ? 'low' : '' ) ) );
	}

	/** One feed entry → compact array: u, title, op, cves[], ref [label, url], score, sev, kev. */
	public static function compact( array $e, $core = false ) {
		$cves  = array();
		$title = '';
		$ref   = null;
		foreach ( isset( $e['source'] ) && is_array( $e['source'] ) ? $e['source'] : array() as $s ) {
			$id   = isset( $s['id'] ) ? (string) $s['id'] : '';
			$name = isset( $s['name'] ) ? trim( html_entity_decode( (string) $s['name'], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) : '';
			if ( preg_match( '/^CVE-\d{4}-\d{4,}$/', $id ) ) {
				$cves[] = $id;
				continue;
			}
			if ( '' === $title && '' !== $name && 0 !== strpos( $name, 'CVE-' ) && $name !== $id ) {
				$title = $name;
			}
			if ( null === $ref && ! empty( $s['link'] ) && preg_match( '#^https://#', (string) $s['link'] ) ) {
				$host = (string) parse_url( (string) $s['link'], PHP_URL_HOST );
				$ref  = array( self::source_label( $host ), (string) $s['link'] );
			}
		}
		if ( '' === $title ) {
			// CVE-only entries: first sentence of the CVE description, without the "[en] " prefix.
			foreach ( isset( $e['source'] ) && is_array( $e['source'] ) ? $e['source'] : array() as $s ) {
				if ( ! empty( $s['description'] ) ) {
					$d     = preg_replace( '/^\[[a-z]{2}\]\s*/', '', trim( html_entity_decode( (string) $s['description'], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
					if ( preg_match( '/^(.{20,300}?[.!?])(\s|$)/u', $d, $m ) ) {
						$title = $m[1];
					} else {
						$title = preg_match( '/^(.{20,240})\s/us', $d, $m ) ? $m[1] . ' …' : $d; // never cut inside a word
					}
					break;
				}
			}
		}
		if ( '' === $title ) {
			$title = isset( $e['name'] ) ? trim( html_entity_decode( (string) $e['name'], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) : '';
		}
		$score = null;
		$imp   = isset( $e['impact'] ) && is_array( $e['impact'] ) ? $e['impact'] : array();
		foreach ( array( 'cvss3', 'cvss4', 'cvss', 'cvss2' ) as $k ) {
			if ( isset( $imp[ $k ]['score'] ) && is_numeric( $imp[ $k ]['score'] ) ) {
				$score = (float) $imp[ $k ]['score'];
				break;
			}
		}
		$out = array(
			'u'     => $core ? ( $cves ? $cves[0] : ( isset( $e['source'][0]['id'] ) ? (string) $e['source'][0]['id'] : md5( $title ) ) ) : ( isset( $e['uuid'] ) ? (string) $e['uuid'] : md5( serialize( $e ) ) ),
			'title' => $title,
			'cves'  => array_values( array_unique( $cves ) ),
			'ref'   => $ref,
			'score' => $score,
			'sev'   => self::severity( $score ),
			'kev'   => ! empty( $imp['kev'] ),
		);
		if ( ! $core ) {
			$out['op'] = self::operator( isset( $e['operator'] ) ? $e['operator'] : array() );
		}
		return $out;
	}

	/** Stable id of an entry: the CVE number stays when the database corrects (and re-creates) an entry. */
	public static function vuln_id( array $v ) {
		return $v['cves'] ? $v['cves'][0] : $v['u'];
	}

	/**
	 * Version that fixes a CVE according to its official record, '' when the record does not clearly say so.
	 * Only "affected … lessThan X" counts; "through X", wildcards, "n/a" or "affected by default" prove nothing.
	 * With several ranges or products the highest version is used, so a doubtful case stays an alarm.
	 */
	public static function cve_fixed( $record ) {
		$affected = $record['containers']['cna']['affected'] ?? null;
		if ( ! is_array( $affected ) || ! $affected || 'PUBLISHED' !== ( $record['cveMetadata']['state'] ?? '' ) ) {
			return '';
		}
		$best = '';
		foreach ( $affected as $product ) {
			$versions = is_array( $product ) ? ( $product['versions'] ?? null ) : null;
			if ( ! is_array( $versions ) || ! $versions || 'affected' === ( $product['defaultStatus'] ?? '' ) ) {
				return '';
			}
			$ranges = 0;
			foreach ( $versions as $v ) {
				$status = is_array( $v ) ? ( $v['status'] ?? '' ) : '';
				if ( 'unaffected' === $status ) {
					continue;
				}
				$to = is_array( $v ) && is_string( $v['lessThan'] ?? null ) ? trim( $v['lessThan'] ) : '';
				if ( 'affected' !== $status || ! preg_match( '/^v?\d+(\.\d+)*$/i', $to ) ) {
					return '';
				}
				++$ranges;
				$best = '' === $best || self::cmp( $to, $best, 'gt' ) ? ltrim( $to, 'vV' ) : $best;
			}
			if ( ! $ranges ) {
				return '';
			}
		}
		return $best;
	}

	/** The database knows no fix, but the CVE record names a fixed version and the installed one is not older. */
	public static function doubtful( $version, array $v ) {
		return ! empty( $v['cve_fixed'] ) && isset( $v['op'] ) && null === self::fix_version( $v['op'] ) && self::cmp( $version, $v['cve_fixed'], 'ge' );
	}

	public static function source_label( $host ) {
		$host = strtolower( (string) $host );
		foreach ( array( 'wordfence' => 'Wordfence', 'wpscan' => 'WPScan', 'patchstack' => 'Patchstack', 'jvn' => 'JVN', 'euvd' => 'EUVD', 'enisa' => 'EUVD', 'nvd.nist' => 'NVD' ) as $k => $label ) {
			if ( false !== strpos( $host, $k ) ) {
				return $label;
			}
		}
		return $host;
	}

	/**
	 * Decides what to do about one vulnerable component.
	 *
	 * @param array       $matched compact entries that affect the installed version
	 * @param string|null $offer   version WordPress can install right now (update offer) or null
	 * @param bool        $package the offer has a download package
	 * @return array action (update | manual | nofix), fix (needed_fix() result or null), offer_clean (bool)
	 */
	public static function decide( array $matched, $offer, $package ) {
		$ops         = array_map( fn( $v ) => isset( $v['op'] ) ? $v['op'] : array(), $matched );
		$fix         = self::needed_fix( $ops );
		$offer_clean = false;
		if ( null !== $offer && '' !== (string) $offer ) {
			$offer_clean = true;
			foreach ( $matched as $v ) {
				if ( self::affects( $offer, isset( $v['op'] ) ? $v['op'] : array() ) ) {
					$offer_clean = false;
					break;
				}
			}
		}
		if ( $offer_clean ) {
			$action = $package ? 'update' : 'manual';
		} elseif ( null !== $fix ) {
			$action = 'manual';
		} else {
			$action = 'nofix';
		}
		return array( 'action' => $action, 'fix' => $fix, 'offer_clean' => $offer_clean );
	}

	/* ================================================================== WordPress part */

	public static function boot() {
		add_action( 'plakette_daily', array( __CLASS__, 'cron' ) );
		add_action( self::CRON, array( __CLASS__, 'cron' ) );
		add_action( self::NEXT, array( __CLASS__, 'cron' ) );
		add_action( 'init', array( __CLASS__, 'schedule' ) );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'soon' ), 20, 0 );
		add_action( 'activated_plugin', array( __CLASS__, 'soon' ), 20, 0 );
		add_action( '_core_updated_successfully', array( __CLASS__, 'soon' ), 20, 0 );
		add_filter( 'plakette_settings_sections', array( __CLASS__, 'settings' ) );
	}

	public static function schedule() {
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + 10 * MINUTE_IN_SECONDS, 'twicedaily', self::CRON );
		}
	}

	public static function unschedule() {
		wp_clear_scheduled_hook( self::CRON );
		wp_clear_scheduled_hook( self::NEXT );
	}

	/** After an update or activation: evaluate again with the new versions, fetch new components in a minute. */
	public static function soon() {
		if ( ! get_option( self::OPTION ) ) {
			return; // never checked yet: the first audit or the regular cron does it
		}
		self::refresh( 0 ); // no network: just re-match the cached feed against the new versions
		if ( ! wp_next_scheduled( self::NEXT ) ) {
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::NEXT );
		}
	}

	public static function cron() {
		$state = self::refresh( 45 );
		if ( $state['pending'] > 0 && empty( $state['error'] ) && ! wp_next_scheduled( self::NEXT ) ) {
			wp_schedule_single_event( time() + 5 * MINUTE_IN_SECONDS, self::NEXT );
		}
		self::sync();
	}

	/**
	 * Keeps the stored audit report in step with the last comparison, so report, dashboard and tab show the same.
	 * The check stores the signature it was built from. $offline = without any request (page loads).
	 *
	 * @return array|null updated report, null when nothing had to change
	 */
	public static function sync( $offline = false ) {
		$report = get_option( 'plakette_report' );
		if ( ! self::state() || ! is_array( $report ) || empty( $report['checks'] ) || ! class_exists( 'Plakette_Auditor' ) ) {
			return null;
		}
		foreach ( $report['checks'] as $c ) {
			if ( self::CHECK === ( $c['id'] ?? '' ) ) {
				if ( ( $c['signature'] ?? null ) === self::signature( true ) ) {
					return null;
				}
				self::$offline = $offline;
				try {
					return Plakette_Auditor::refresh( self::CHECK );
				} finally {
					self::$offline = false;
				}
			}
		}
		return null;
	}

	/** Loads the admin include files (cron and REST requests do not load them). */
	public static function admin_includes() {
		foreach ( array( 'file', 'misc', 'plugin', 'theme', 'update', 'class-wp-upgrader' ) as $file ) {
			require_once ABSPATH . 'wp-admin/includes/' . $file . '.php';
		}
	}

	/** Is the plugin/theme the one from wordpress.org? (Same rule as WordPress' own update check.) */
	private static function from_wporg( $update_uri ) {
		$update_uri = trim( (string) $update_uri );
		if ( '' === $update_uri ) {
			return true;
		}
		$host = strtolower( (string) wp_parse_url( $update_uri, PHP_URL_HOST ) );
		return in_array( $host, array( 'wordpress.org', 'w.org' ), true );
	}

	/**
	 * Everything installed: key => type, slug, file, name, version, active, offer, package.
	 * Plugins/themes with an "Update URI" outside wordpress.org are listed in 'external' (same slug ≠ same software).
	 */
	public static function components( $refresh_offers = false, $since = 0 ) {
		global $wp_version;
		self::admin_includes();
		if ( $refresh_offers && $since ) {
			// Manual scan: WordPress would answer from its 12-hour cache. Mark the offers as old, but keep them if the request fails.
			foreach ( array( 'update_plugins', 'update_themes' ) as $name ) {
				$t = get_site_transient( $name );
				if ( is_object( $t ) && (int) ( $t->last_checked ?? 0 ) < $since ) {
					$t->last_checked = 0;
					set_site_transient( $name, $t );
				}
			}
		}
		if ( $refresh_offers ) {
			$stale = fn( $t ) => ! is_object( $t ) || empty( $t->last_checked ) || time() - (int) $t->last_checked > 12 * HOUR_IN_SECONDS;
			if ( $stale( get_site_transient( 'update_plugins' ) ) ) {
				wp_update_plugins();
			}
			if ( $stale( get_site_transient( 'update_themes' ) ) ) {
				wp_update_themes();
			}
			if ( $stale( get_site_transient( 'update_core' ) ) ) {
				wp_version_check();
			}
		}
		$pt    = get_site_transient( 'update_plugins' );
		$tt    = get_site_transient( 'update_themes' );
		$list  = array();
		$ext   = array();
		$list['core'] = array(
			'type'    => 'core',
			'slug'    => 'wordpress',
			'file'    => '',
			'name'    => 'WordPress',
			'version' => (string) $wp_version,
			'active'  => true,
			'offer'   => null,
			'package' => false,
			'offers'  => self::core_offers(),
		);
		foreach ( get_plugins() as $file => $data ) {
			$slug = '.' === dirname( $file ) ? basename( $file, '.php' ) : dirname( $file );
			$name = wp_strip_all_tags( (string) $data['Name'] );
			if ( ! self::from_wporg( isset( $data['UpdateURI'] ) ? $data['UpdateURI'] : '' ) ) {
				$ext[] = $name;
				continue;
			}
			$r     = is_object( $pt ) && isset( $pt->response[ $file ] ) && is_object( $pt->response[ $file ] ) ? $pt->response[ $file ] : null;
			$offer = $r && ! empty( $r->new_version ) && self::cmp( $r->new_version, $data['Version'], 'gt' ) ? (string) $r->new_version : null;
			$list[ 'plugin:' . $file ] = array(
				'type'    => 'plugin',
				'slug'    => sanitize_title( $slug ),
				'file'    => $file,
				'name'    => $name,
				'version' => (string) $data['Version'],
				'active'  => is_plugin_active( $file ),
				'network' => is_multisite() && is_plugin_active_for_network( $file ),
				'offer'   => $offer,
				'package' => $offer && ! empty( $r->package ),
			);
		}
		foreach ( wp_get_themes() as $slug => $theme ) {
			$name = wp_strip_all_tags( (string) $theme->get( 'Name' ) );
			if ( ! self::from_wporg( $theme->get( 'UpdateURI' ) ) ) {
				$ext[] = $name;
				continue;
			}
			$r     = is_object( $tt ) && isset( $tt->response[ $slug ] ) ? (array) $tt->response[ $slug ] : null;
			$offer = $r && ! empty( $r['new_version'] ) && self::cmp( $r['new_version'], $theme->get( 'Version' ), 'gt' ) ? (string) $r['new_version'] : null;
			$list[ 'theme:' . $slug ] = array(
				'type'    => 'theme',
				'slug'    => (string) $slug,
				'file'    => (string) $slug,
				'name'    => $name,
				'version' => (string) $theme->get( 'Version' ),
				'active'  => get_stylesheet() === $slug || get_template() === $slug,
				'offer'   => $offer,
				'package' => $offer && ! empty( $r['package'] ),
			);
		}
		return array( $list, $ext );
	}

	/** Core versions WordPress offers right now (newest last), only newer than the installed one. */
	private static function core_offers() {
		global $wp_version;
		$out = array();
		$t   = get_site_transient( 'update_core' );
		if ( ! is_object( $t ) || empty( $t->updates ) ) {
			return $out;
		}
		foreach ( (array) $t->updates as $u ) {
			if ( is_object( $u ) && ! empty( $u->current ) && in_array( $u->response ?? '', array( 'upgrade', 'autoupdate' ), true ) && self::cmp( $u->current, $wp_version, 'gt' ) && ! empty( $u->packages ) ) {
				$out[ (string) $u->current ] = (string) $u->current;
			}
		}
		uksort( $out, fn( $a, $b ) => version_compare( $a, $b ) );
		return array_values( $out );
	}

	/** Feed cache key of a component. */
	private static function feed_key( array $c, $version = null ) {
		return 'core' === $c['type'] ? 'core:' . ( null === $version ? $c['version'] : $version ) : $c['type'] . ':' . $c['slug'];
	}

	/** Does this cache entry need a new request? */
	private static function stale( $entry, array $c, $hot = false, $since = 0 ) {
		if ( ! is_array( $entry ) || empty( $entry['t'] ) ) {
			return true;
		}
		if ( (int) $entry['t'] < $since || time() - (int) $entry['t'] > ( $hot ? self::TTL_HOT : self::TTL ) ) {
			return true;
		}
		// Entries older than the then installed version were dropped – a downgrade needs the full list again.
		return 'core' !== $c['type'] && isset( $entry['v'] ) && '' !== $entry['v'] && self::cmp( $c['version'], $entry['v'], 'lt' );
	}

	/** @return array|WP_Error ['name' => …, 'list' => compact entries] */
	public static function fetch( $type, $slug ) {
		$url = self::API . $type . '/' . rawurlencode( (string) $slug ) . '/';
		$res = wp_remote_get(
			$url,
			array(
				'timeout'    => self::TIMEOUT,
				'user-agent' => 'Plakette/' . ( defined( 'PLAKETTE_VERSION' ) ? PLAKETTE_VERSION : '1' ) . ' (WordPress plugin)', // no site address
				'headers'    => array( 'Accept' => 'application/json' ),
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( 200 !== $code || ! is_array( $body ) || ! array_key_exists( 'data', $body ) || ! empty( $body['error'] ) ) {
			return new WP_Error( 'plakette_vulns', sprintf( 'HTTP %d%s', $code, is_array( $body ) && ! empty( $body['message'] ) ? ' – ' . $body['message'] : '' ) );
		}
		$data = is_array( $body['data'] ) ? $body['data'] : array();
		$list = array();
		foreach ( isset( $data['vulnerability'] ) && is_array( $data['vulnerability'] ) ? $data['vulnerability'] : array() as $e ) {
			if ( is_array( $e ) ) {
				$list[] = self::compact( $e, 'core' === $type );
			}
		}
		if ( 'core' === $type ) {
			// One entry per source record: a CVE and its Wordfence/Patchstack copy are separate entries – keep each id once.
			$seen = array();
			$list = array_values( array_filter( $list, function ( $v ) use ( &$seen ) {
				if ( isset( $seen[ $v['u'] ] ) ) {
					return false;
				}
				return $seen[ $v['u'] ] = true;
			} ) );
		}
		return array(
			'name'   => isset( $data['name'] ) ? html_entity_decode( (string) $data['name'], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) : '',
			'closed' => ! empty( $data['closed'] ),
			'list'   => $list,
		);
	}

	/** Fixed version from the official CVE record ('' = the record does not say, or it could not be read). */
	private static function fetch_cve_fixed( $cve ) {
		$res = wp_remote_get(
			self::CVE_API . rawurlencode( $cve ),
			array(
				'timeout'    => self::TIMEOUT,
				'user-agent' => 'Plakette/' . ( defined( 'PLAKETTE_VERSION' ) ? PLAKETTE_VERSION : '1' ) . ' (WordPress plugin)',
				'headers'    => array( 'Accept' => 'application/json' ),
			)
		);
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			return ''; // cannot be checked: the finding stays an alarm
		}
		$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		return is_array( $body ) ? self::cve_fixed( $body ) : '';
	}

	/** Cross-checks entries that hit the installed version and have no fix (few – at most 5 requests per component). */
	private static function cross_check( array $list, $version ) {
		$left = 5;
		foreach ( $list as $i => $v ) {
			if ( $left > 0 && $v['cves'] && null === self::fix_version( $v['op'] ) && self::affects( $version, $v['op'] ) ) {
				--$left;
				$fixed = self::fetch_cve_fixed( $v['cves'][0] );
				if ( '' !== $fixed ) {
					$list[ $i ]['cve_fixed'] = $fixed;
				}
			}
		}
		return $list;
	}

	/**
	 * Fetches stale components (≤ BATCH, within $budget seconds; 0 = no network) and evaluates everything.
	 * $since (manual scan): fetch everything that is older than this time again.
	 *
	 * @return array state (see option plakette_vulns)
	 */
	public static function refresh( $budget = 30, $max = self::BATCH, $since = 0 ) {
		$budget = self::$offline ? 0 : $budget;
		if ( function_exists( 'set_time_limit' ) && $budget > 20 ) {
			@set_time_limit( 60 + (int) $budget ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
		list( $comps, $ext ) = self::components( $budget > 0, $since );
		$feed  = get_option( self::FEED, array() );
		$feed  = is_array( $feed ) ? $feed : array();
		$prev  = self::state();
		$error = '';
		$todo  = array();
		foreach ( $comps as $key => $c ) {
			$fk  = self::feed_key( $c );
			$hot = isset( $prev['found'][ $key ] ) || isset( $prev['doubt'][ $key ] );
			if ( self::stale( isset( $feed[ $fk ] ) ? $feed[ $fk ] : null, $c, $hot, $since ) ) {
				$todo[ $fk ] = array( $c, $c['version'], $key );
			}
			// Core: also the offered versions, to know which update fixes what.
			foreach ( 'core' === $c['type'] ? $c['offers'] : array() as $ov ) {
				$ok = self::feed_key( $c, $ov );
				if ( self::stale( isset( $feed[ $ok ] ) ? $feed[ $ok ] : null, $c, false, $since ) ) {
					$todo[ $ok ] = array( $c, $ov, '' );
				}
			}
		}
		// Never fetched first, then the oldest.
		uksort( $todo, fn( $a, $b ) => ( isset( $feed[ $a ]['t'] ) ? $feed[ $a ]['t'] : 0 ) <=> ( isset( $feed[ $b ]['t'] ) ? $feed[ $b ]['t'] : 0 ) );
		$start = microtime( true );
		$done  = 0;
		$fails = 0;
		if ( $budget > 0 ) {
			foreach ( $todo as $fk => $job ) {
				if ( $done >= $max || microtime( true ) - $start > $budget || $fails >= 2 ) {
					break;
				}
				list( $c, $version, $key ) = $job;
				$res = self::fetch( $c['type'], 'core' === $c['type'] ? $version : $c['slug'] );
				if ( is_wp_error( $res ) ) {
					++$fails;
					$error = $res->get_error_message();
					continue;
				}
				$fails = 0;
				++$done;
				$known = $prev['found'][ $key ]['vulns'] ?? array();
				if ( $known && ! $res['list'] && empty( $feed[ $fk ]['empty'] ) && isset( $feed[ $fk ]['list'] ) ) {
					// Everything gone at once looks like a hiccup of the database: believe it only the second time.
					$feed[ $fk ]['empty'] = true;
					$feed[ $fk ]['t']     = time();
					unset( $todo[ $fk ] );
					continue;
				}
				if ( 'core' !== $c['type'] ) {
					// Remember the corrected fix version of entries that no longer apply (for the history).
					$known = array_map( array( __CLASS__, 'vuln_id' ), $known );
					foreach ( $known ? $res['list'] : array() as $v ) {
						$fix = self::fix_version( $v['op'] );
						if ( $fix && $fix['exact'] && in_array( self::vuln_id( $v ), $known, true ) && ! self::affects( $version, $v['op'] ) ) {
							$res['fixed'][ self::vuln_id( $v ) ] = $fix['version'];
						}
					}
					// Only entries that can affect the installed or a newer version are kept (keeps the option small).
					$res['list'] = array_values( array_filter( $res['list'], fn( $v ) => null === $v['op']['max_version'] || ! self::cmp( $c['version'], $v['op']['max_version'], 'gt' ) ) );
					$res['list'] = self::cross_check( $res['list'], $version );
				}
				$feed[ $fk ] = array( 't' => time(), 'v' => $version ) + $res;
				unset( $todo[ $fk ] );
			}
			if ( $done || $error ) {
				// Drop cache entries of removed components.
				$keep = array();
				foreach ( $comps as $c ) {
					$keep[ self::feed_key( $c ) ] = true;
					foreach ( 'core' === $c['type'] ? $c['offers'] : array() as $ov ) {
						$keep[ self::feed_key( $c, $ov ) ] = true;
					}
				}
				$feed = array_intersect_key( $feed, $keep );
				update_option( self::FEED, $feed, false );
			}
		}
		$state = self::evaluate( $comps, $feed );
		$state['external'] = $ext;
		$state['left']     = count( $todo );
		$state['time']     = $error && $prev ? (int) $prev['time'] : time();
		$state['error']    = $error;
		$state['error_at'] = $error ? time() : 0;
		$state['ok_at']    = $done ? time() : ( $prev && ! empty( $prev['ok_at'] ) ? (int) $prev['ok_at'] : 0 );
		update_option( self::OPTION, $state, false );
		$cleared = self::remember( $state, $feed, $comps );
		self::mail( $state );
		self::mail_cleared( $cleared );
		return $state;
	}

	/** Matches all components against the cached feed. */
	public static function evaluate( array $comps, array $feed ) {
		$found   = array();
		$doubt   = array();
		$all     = array();
		$checked = 0;
		$pending = 0;
		$oldest  = 0;
		foreach ( $comps as $key => $c ) {
			$entry = isset( $feed[ self::feed_key( $c ) ] ) ? $feed[ self::feed_key( $c ) ] : null;
			if ( ! is_array( $entry ) || ! isset( $entry['list'] ) || ( 'core' !== $c['type'] && isset( $entry['v'] ) && self::cmp( $c['version'], $entry['v'], 'lt' ) ) ) {
				++$pending;
				$all[ $key ] = array( $c['name'], $c['version'], $c['type'], $c['active'], 'pending', 0 );
				continue;
			}
			$all[ $key ] = array( $c['name'], $c['version'], $c['type'], $c['active'], 'ok', (int) $entry['t'] );
			++$checked;
			$oldest = $oldest ? min( $oldest, (int) $entry['t'] ) : (int) $entry['t'];
			if ( 'core' === $c['type'] ) {
				$matched = $entry['list'];
				$res     = self::decide_core( $matched, $c, $feed );
			} else {
				$matched = array_values( array_filter( $entry['list'], fn( $v ) => self::affects( $c['version'], $v['op'] ) ) );
				$unsure  = array_values( array_filter( $matched, fn( $v ) => self::doubtful( $c['version'], $v ) ) );
				if ( $unsure ) {
					$doubt[ $key ]  = array( 'name' => $c['name'], 'version' => $c['version'], 'vulns' => $unsure );
					$all[ $key ][4] = 'doubt';
					$matched        = array_values( array_filter( $matched, fn( $v ) => ! self::doubtful( $c['version'], $v ) ) );
				}
				$res = $matched ? self::decide( $matched, $c['offer'], $c['package'] ) : null;
			}
			if ( ! $matched ) {
				continue;
			}
			$all[ $key ][4] = 'found';
			usort( $matched, fn( $a, $b ) => ( $b['score'] ?? -1 ) <=> ( $a['score'] ?? -1 ) );
			$found[ $key ] = array(
				'key'     => $key,
				'type'    => $c['type'],
				'slug'    => $c['slug'],
				'file'    => $c['file'],
				'name'    => $c['name'],
				'version' => $c['version'],
				'active'  => $c['active'],
				'network' => ! empty( $c['network'] ),
				'offer'   => $res['offer'] ?? $c['offer'],
				'action'  => $res['action'],
				'fix'     => $res['fix'],
				'closed'  => ! empty( $entry['closed'] ),
				'score'   => $matched[0]['score'],
				'sev'     => $matched[0]['sev'],
				'vulns'   => $matched,
			);
		}
		uasort( $found, fn( $a, $b ) => ( $b['score'] ?? -1 ) <=> ( $a['score'] ?? -1 ) );
		return array(
			'source'  => self::SOURCE,
			'total'   => count( $comps ),
			'checked' => $checked,
			'pending' => $pending,
			'oldest'  => $oldest,
			'found'   => $found,
			'doubt'   => $doubt,
			'list'    => $all,
		);
	}

	/** Core: the feed lists what affects exactly this version; an offered version is clean when its list has none of these ids. */
	private static function decide_core( array $matched, array $c, array $feed ) {
		if ( ! $matched ) {
			return null;
		}
		$ids = array_column( $matched, 'u' );
		foreach ( $c['offers'] as $ov ) { // oldest first: the smallest update that fixes everything
			$e = isset( $feed[ 'core:' . $ov ] ) ? $feed[ 'core:' . $ov ] : null;
			if ( is_array( $e ) && isset( $e['list'] ) && ! array_intersect( $ids, array_column( $e['list'], 'u' ) ) ) {
				return array( 'action' => 'update', 'fix' => array( 'version' => $ov, 'exact' => true ), 'offer' => $ov );
			}
		}
		$last = $c['offers'] ? end( $c['offers'] ) : null;
		return array( 'action' => $last ? 'manual' : 'nofix', 'fix' => null, 'offer' => $last );
	}

	/** Last stored state or null. */
	public static function state() {
		$s = get_option( self::OPTION );
		return is_array( $s ) && isset( $s['found'] ) ? $s : null;
	}

	/** Vulnerable components right now. */
	public static function found() {
		$s = self::state();
		return $s ? (array) $s['found'] : array();
	}

	/** Changes whenever the set of (component, version, vulnerability) changes. */
	public static function signature( $with_doubt = false ) {
		$parts = array();
		foreach ( self::found() as $key => $f ) {
			$parts[] = $key . '@' . $f['version'] . ':' . implode( ',', array_column( $f['vulns'], 'u' ) );
		}
		if ( $with_doubt ) {
			foreach ( (array) ( self::state()['doubt'] ?? array() ) as $key => $f ) {
				$parts[] = 'doubt:' . $key . '@' . $f['version'] . ':' . implode( ',', array_column( $f['vulns'], 'u' ) );
			}
		}
		sort( $parts );
		return $parts ? md5( implode( '|', $parts ) ) : '';
	}

	/* ================================================================== history */

	/** @return array[] id => key, name, version, ids, title, url, sev, start, end (0 = open), reason, fixed, mailed */
	public static function history() {
		$h = get_option( self::HISTORY, array() );
		return is_array( $h ) ? $h : array();
	}

	/**
	 * Updates the history from a new state. A finding never just disappears: it ends with a reason.
	 *
	 * @return array[] entries that ended now although the same version is still installed (database corrected)
	 */
	private static function remember( array $state, array $feed, array $comps ) {
		$old     = self::history();
		$h       = $old;
		$mailed  = (array) get_option( self::MAILED, array() );
		$open    = array();
		$cleared = array();
		foreach ( $state['found'] as $key => $f ) {
			foreach ( $f['vulns'] as $v ) {
				$id          = $key . '@' . $f['version'] . '|' . self::vuln_id( $v );
				$open[ $id ] = true;
				if ( ! isset( $h[ $id ] ) || $h[ $id ]['end'] ) {
					$h[ $id ] = array(
						'key'     => $key,
						'name'    => $f['name'],
						'version' => $f['version'],
						'ids'     => self::vuln_ids( $v ),
						'title'   => $v['title'],
						'url'     => self::vuln_url( $v ),
						'start'   => time(),
						'end'     => 0,
						'reason'  => '',
						'fixed'   => '',
						// Found by a version before 1.14 that already sent the e-mail.
						'mailed'  => isset( $mailed[ $key . '@' . $f['version'] . '|' . $v['u'] ] ),
					);
				}
			}
		}
		foreach ( $h as $id => $e ) {
			if ( $e['end'] || isset( $open[ $id ] ) ) {
				continue;
			}
			$key = $e['key'];
			if ( ! isset( $comps[ $key ] ) ) {
				$e['reason'] = 'removed';
			} elseif ( $comps[ $key ]['version'] !== $e['version'] ) {
				$e['reason'] = 'updated';
				$e['fixed']  = $comps[ $key ]['version'];
			} elseif ( 'pending' === ( $state['list'][ $key ][4] ?? 'pending' ) ) {
				continue; // no data right now – says nothing about the finding
			} else {
				$vid         = substr( $id, strrpos( $id, '|' ) + 1 );
				$e['reason'] = 'corrected';
				$e['fixed']  = $feed[ self::feed_key( $comps[ $key ] ) ]['fixed'][ $vid ] ?? '';
				foreach ( $state['doubt'][ $key ]['vulns'] ?? array() as $v ) {
					if ( self::vuln_id( $v ) === $vid ) {
						$e['reason'] = 'doubt';
						$e['fixed']  = $v['cve_fixed'];
					}
				}
				$cleared[] = $e;
			}
			$e['end'] = time();
			$h[ $id ] = $e;
		}
		if ( count( $h ) > 60 ) { // open ones first, then the latest
			uasort( $h, fn( $a, $b ) => ( $b['end'] ? $b['end'] : PHP_INT_MAX ) <=> ( $a['end'] ? $a['end'] : PHP_INT_MAX ) );
			$h = array_slice( $h, 0, max( 60, count( $open ) ), true );
		}
		if ( $h !== $old ) {
			update_option( self::HISTORY, $h, false );
		}
		return $cleared;
	}

	/** Why a finding ended, in one sentence. */
	public static function end_text( array $e ) {
		switch ( $e['reason'] ) {
			case 'updated':
				return sprintf( __( 'Version gewechselt: Installiert ist jetzt %s, die Lücke betrifft dich nicht mehr.', 'plakette' ), $e['fixed'] );
			case 'removed':
				return __( 'Nicht mehr installiert.', 'plakette' );
			case 'doubt':
				return sprintf( __( 'Entwarnung: Laut offiziellem CVE-Eintrag ist die Lücke seit Version %1$s geschlossen. Du hast %2$s.', 'plakette' ), $e['fixed'], $e['version'] );
			default:
				return '' !== $e['fixed']
					? sprintf( __( 'Entwarnung: Die Datenbank hat ihren Eintrag korrigiert. Die Lücke ist seit Version %1$s geschlossen, du hast %2$s.', 'plakette' ), $e['fixed'], $e['version'] )
					: sprintf( __( 'Entwarnung: Die Datenbank führt die Lücke nicht mehr für deine Version %s.', 'plakette' ), $e['version'] );
		}
	}

	/** Everything the tab „Sicherheitslücken“ shows (texts ready to print, escaped in admin.js). */
	public static function ui() {
		$s = self::state();
		if ( ! $s ) {
			return null;
		}
		$vuln  = fn( $v ) => array(
			'ids'   => self::vuln_ids( $v ),
			'url'   => self::vuln_url( $v ),
			'title' => $v['title'],
			'line'  => self::vuln_line( $v, false ),
			'fixed' => $v['cve_fixed'] ?? '',
		);
		$found = array();
		foreach ( $s['found'] as $key => $f ) {
			$found[] = array(
				'id'      => $key,
				'name'    => $f['name'],
				'version' => $f['version'],
				'type'    => self::type_label( $f ),
				'sev'     => $f['sev'],
				'sevText' => self::sev_label( $f['sev'] ),
				'advice'  => self::advice( $f ),
				'vulns'   => array_map( $vuln, $f['vulns'] ),
			);
		}
		$doubt = array();
		foreach ( (array) ( $s['doubt'] ?? array() ) as $f ) {
			$doubt[] = array( 'name' => $f['name'], 'version' => $f['version'], 'vulns' => array_map( $vuln, $f['vulns'] ) );
		}
		$list = array();
		foreach ( (array) ( $s['list'] ?? array() ) as $c ) {
			$list[] = array(
				'name'    => $c[0],
				'version' => $c[1],
				'type'    => self::type_label( array( 'type' => $c[2], 'active' => $c[3] ) ),
				'status'  => $c[4],
				'time'    => $c[5],
			);
		}
		$rank = array( 'found' => 0, 'doubt' => 1, 'pending' => 2, 'ok' => 3 );
		usort( $list, fn( $a, $b ) => array( $rank[ $a['status'] ], strtolower( $a['name'] ) ) <=> array( $rank[ $b['status'] ], strtolower( $b['name'] ) ) );
		$ended = array_filter( self::history(), fn( $e ) => (bool) $e['end'] );
		usort( $ended, fn( $a, $b ) => $b['end'] <=> $a['end'] );
		return array(
			'time'     => (int) ( $s['oldest'] ? $s['oldest'] : $s['time'] ),
			'checked'  => (int) $s['checked'],
			'total'    => (int) $s['total'],
			'pending'  => (int) $s['pending'],
			'error'    => (string) $s['error'],
			'external' => array_values( (array) ( $s['external'] ?? array() ) ),
			'found'    => $found,
			'doubt'    => $doubt,
			'list'     => $list,
			'history'  => array_map(
				fn( $e ) => array(
					'name'    => $e['name'] . ' ' . $e['version'],
					'ids'     => $e['ids'],
					'url'     => $e['url'],
					'start'   => (int) $e['start'],
					'end'     => (int) $e['end'],
					'text'    => self::end_text( $e ),
				),
				array_slice( $ended, 0, 20 )
			),
		);
	}

	/* ================================================================== texts */

	public static function sev_label( $sev ) {
		$labels = array(
			'critical' => __( 'kritisch', 'plakette' ),
			'high'     => __( 'hoch', 'plakette' ),
			'medium'   => __( 'mittel', 'plakette' ),
			'low'      => __( 'niedrig', 'plakette' ),
		);
		return isset( $labels[ $sev ] ) ? $labels[ $sev ] : __( 'Schwere unbekannt', 'plakette' );
	}

	public static function type_label( array $f ) {
		if ( 'core' === $f['type'] ) {
			return __( 'WordPress selbst', 'plakette' );
		}
		if ( 'plugin' === $f['type'] ) {
			return $f['active'] ? __( 'Plugin, aktiv', 'plakette' ) : __( 'Plugin, deaktiviert', 'plakette' );
		}
		return $f['active'] ? __( 'Theme, in Benutzung', 'plakette' ) : __( 'Theme, nicht in Benutzung', 'plakette' );
	}

	/** "CVE-2020-35489" or "ohne CVE-Nummer (Wordfence)". */
	public static function vuln_ids( array $v ) {
		if ( $v['cves'] ) {
			return implode( ', ', $v['cves'] );
		}
		return $v['ref'] ? sprintf( __( 'ohne CVE-Nummer (%s)', 'plakette' ), $v['ref'][0] ) : __( 'ohne CVE-Nummer', 'plakette' );
	}

	public static function cve_url( $cve ) {
		return 'https://www.cve.org/CVERecord?id=' . rawurlencode( $cve );
	}

	/** Best link of an entry: the official CVE record, else the source record. */
	public static function vuln_url( array $v ) {
		return $v['cves'] ? self::cve_url( $v['cves'][0] ) : ( $v['ref'] ? $v['ref'][1] : self::SITE );
	}

	/** One line about a vulnerability: "CVE-… (kritisch, CVSS 9.8): Titel – behoben in 5.3.2". */
	public static function vuln_line( array $v, $with_id = true ) {
		$sev = $v['score'] !== null ? sprintf( '%s, CVSS %s', self::sev_label( $v['sev'] ), number_format_i18n( (float) $v['score'], 1 ) ) : self::sev_label( '' );
		$fix = isset( $v['op'] ) ? self::fix_version( $v['op'] ) : null;
		$fix = isset( $v['op'] ) ? ( null === $fix ? __( 'noch kein Update', 'plakette' ) : ( $fix['exact'] ? sprintf( __( 'behoben in %s', 'plakette' ), $fix['version'] ) : sprintf( __( 'behoben nach %s', 'plakette' ), $fix['version'] ) ) ) : '';
		return sprintf( $with_id ? '%1$s (%2$s)%3$s: %4$s%5$s' : '%2$s%3$s: %4$s%5$s', self::vuln_ids( $v ), $sev, ! empty( $v['kev'] ) ? ' – ' . __( 'wird nachweislich ausgenutzt', 'plakette' ) : '', $v['title'], $fix ? ' – ' . $fix : '' );
	}

	/** What the owner should do, in one sentence. */
	public static function advice( array $f ) {
		$fix = $f['fix'] ? ( $f['fix']['exact'] ? $f['fix']['version'] : sprintf( __( 'einer Version nach %s', 'plakette' ), $f['fix']['version'] ) ) : '';
		switch ( $f['action'] ) {
			case 'update':
				return sprintf( __( 'Lösung: Update auf %s – Plakette spielt es ein.', 'plakette' ), $f['offer'] );
			case 'manual':
				if ( 'core' === $f['type'] ) {
					return __( 'Ein Update ist verfügbar, behebt aber nicht alle Lücken. Spiele es trotzdem ein und prüfe bald wieder.', 'plakette' );
				}
				return sprintf( __( 'Lösung: Update auf %s – WordPress bietet es hier nicht an (z. B. Bezahl-Plugin). Hol es beim Anbieter oder deaktiviere es bis dahin.', 'plakette' ), $fix );
			default:
				if ( 'core' === $f['type'] ) {
					return __( 'Noch kein Update. WordPress liefert Sicherheits-Updates meist schnell nach – lass die automatischen Updates eingeschaltet.', 'plakette' );
				}
				if ( 'theme' === $f['type'] ) {
					return $f['active'] ? __( 'Noch kein Update. Wechsle möglichst auf ein anderes Theme.', 'plakette' ) : __( 'Noch kein Update. Lösche das Theme unter Design › Themes.', 'plakette' );
				}
				if ( ! $f['active'] ) {
					return __( 'Noch kein Update. Das Plugin ist schon deaktiviert – lösche es unter Plugins, dann ist die Lücke weg.', 'plakette' );
				}
				return $f['closed'] ? __( 'Kein Update – das Plugin wurde auf wordpress.org geschlossen. Deaktiviere es und such dir einen Ersatz.', 'plakette' ) : __( 'Noch kein Update. Deaktiviere das Plugin, bis der Hersteller die Lücke schließt.', 'plakette' );
		}
	}

	/** Age of the data in words ("vor 3 Stunden"). */
	public static function age( $time ) {
		return $time ? sprintf( __( 'vor %s', 'plakette' ), human_time_diff( (int) $time, time() ) ) : __( 'noch nie', 'plakette' );
	}

	/* ================================================================== e-mail */

	/** Sends one plain-text e-mail about vulnerabilities that were not reported before. */
	private static function mail( array $state ) {
		$mailed = get_option( self::MAILED, null );
		$now    = array();
		$new    = array();
		foreach ( $state['found'] as $key => $f ) {
			foreach ( $f['vulns'] as $v ) {
				$id         = $key . '@' . $f['version'] . '|' . self::vuln_id( $v );
				$old        = $key . '@' . $f['version'] . '|' . $v['u']; // before 1.14
				$now[ $id ] = true;
				if ( ! is_array( $mailed ) || ! ( isset( $mailed[ $id ] ) || isset( $mailed[ $old ] ) ) ) {
					$new[ $key ] = $f;
				}
			}
		}
		if ( is_array( $mailed ) && array_keys( $mailed ) === array_keys( $now ) ) {
			return;
		}
		update_option( self::MAILED, $now, false );
		if ( ! $new || ! class_exists( 'Plakette_Settings' ) || ! Plakette_Settings::get( 'vulns', 'mail' ) ) {
			return;
		}
		$to = get_option( 'admin_email' );
		if ( ! is_email( $to ) ) {
			return;
		}
		$site  = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$lines = array();
		$nofix = false;
		foreach ( $new as $f ) {
			$nofix = $nofix || 'nofix' === $f['action'];
			$lines[] = sprintf( '• %1$s %2$s (%3$s)', $f['name'], $f['version'], self::type_label( $f ) );
			foreach ( array_slice( $f['vulns'], 0, 5 ) as $v ) {
				$lines[] = '  – ' . self::vuln_line( $v );
				if ( $v['cves'] ) {
					$lines[] = '    ' . self::cve_url( $v['cves'][0] );
				}
			}
			if ( count( $f['vulns'] ) > 5 ) {
				$lines[] = '  – ' . sprintf( __( 'und %d weitere', 'plakette' ), count( $f['vulns'] ) - 5 );
			}
			$lines[] = '  ' . self::advice( $f );
			$lines[] = '';
		}
		if ( $nofix ) {
			$lines[] = __( 'Ganz neue Meldungen ohne Update werden manchmal noch korrigiert. Plakette gleicht weiter ab und schreibt dir, falls es Entwarnung gibt.', 'plakette' );
			$lines[] = '';
		}
		$subject = sprintf( __( '[%s] Sicherheitslücke in deiner Website gefunden', 'plakette' ), $site );
		$body    = sprintf( __( "Hallo,\n\nPlakette hat auf %1\$s (%2\$s) Software mit einer öffentlich bekannten Sicherheitslücke gefunden:\n\n%3\$s\nSo gehst du vor: Öffne in Plakette den Reiter „Sicherheitslücken“:\n%4\$s\n\nAngreifer suchen gezielt nach Websites mit solchen Lücken. Kümmere dich bitte heute darum.\n\nDie Daten stammen aus der freien Datenbank WPVulnerability (wpvulnerability.com), die CVE, Wordfence, WPScan und Patchstack zusammenführt.\nDiese E-Mail kommt nur, wenn eine neue Lücke bekannt wird. Abschalten kannst du sie in Plakette › Einstellungen › Sicherheitslücken.\n\nPlakette", 'plakette' ), $site, home_url( '/' ), implode( "\n", $lines ), self::tab_url() );
		if ( wp_mail( $to, $subject, $body ) ) {
			$h = self::history();
			foreach ( array_keys( $now ) as $id ) {
				if ( isset( $h[ $id ] ) && isset( $new[ $h[ $id ]['key'] ] ) ) {
					$h[ $id ]['mailed'] = true;
				}
			}
			update_option( self::HISTORY, $h, false );
		}
	}

	/** All-clear for findings that were reported by e-mail and turned out not to apply (nothing was changed on the site). */
	private static function mail_cleared( array $cleared ) {
		$cleared = array_filter( $cleared, fn( $e ) => ! empty( $e['mailed'] ) );
		$to      = get_option( 'admin_email' );
		if ( ! $cleared || ! class_exists( 'Plakette_Settings' ) || ! Plakette_Settings::get( 'vulns', 'mail' ) || ! is_email( $to ) ) {
			return;
		}
		$site  = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$lines = array();
		foreach ( $cleared as $e ) {
			$lines[] = sprintf( '• %1$s %2$s, %3$s', $e['name'], $e['version'], $e['ids'] );
			$lines[] = '  ' . self::end_text( $e );
			$lines[] = '  ' . $e['url'];
			$lines[] = '';
		}
		wp_mail(
			$to,
			sprintf( __( '[%s] Entwarnung: gemeldete Sicherheitslücke betrifft dich nicht', 'plakette' ), $site ),
			sprintf( __( "Hallo,\n\nPlakette hatte dir für %1\$s (%2\$s) eine Sicherheitslücke gemeldet. Nach neuem Stand betrifft sie deine installierte Version nicht:\n\n%3\$s\nDu musst nichts tun. Hast du das Plugin wegen der Warnung abgeschaltet, kannst du es wieder aktivieren.\n\nDen Verlauf findest du in Plakette im Reiter „Sicherheitslücken“:\n%4\$s\n\nPlakette", 'plakette' ), $site, home_url( '/' ), implode( "\n", $lines ), self::tab_url() )
		);
	}

	public static function tab_url() {
		return admin_url( 'admin.php?page=plakette#luecken' );
	}

	/* ================================================================== settings */

	public static function settings( $sections ) {
		$s    = self::state();
		$info = $s
			? sprintf(
				/* translators: 1: time, 2: source, 3: checked, 4: total, 5: found */
				__( 'Zuletzt abgeglichen: %1$s mit %2$s – %3$d von %4$d Komponenten, %5$s.', 'plakette' ),
				esc_html( wp_date( get_option( 'date_format' ) . ' H:i', (int) ( $s['oldest'] ? $s['oldest'] : $s['time'] ) ) ),
				'<a href="' . esc_url( self::SITE ) . '" target="_blank" rel="noopener">' . esc_html( self::SOURCE ) . '</a>',
				(int) $s['checked'],
				(int) $s['total'],
				$s['found'] ? '<strong>' . esc_html( sprintf( _n( '%d mit bekannter Lücke', '%d mit bekannten Lücken', count( $s['found'] ), 'plakette' ), count( $s['found'] ) ) ) . '</strong>' : esc_html__( 'keine bekannten Lücken', 'plakette' )
			) . ( ! empty( $s['error'] ) ? ' ' . esc_html( sprintf( __( 'Letzter Abruf fehlgeschlagen (%s) – angezeigt wird der letzte bekannte Stand.', 'plakette' ), $s['error'] ) ) : '' )
			: esc_html__( 'Noch nicht abgeglichen. Das passiert bei der nächsten Prüfung oder automatisch zweimal am Tag.', 'plakette' );
		$sections['vulns'] = array(
			'title'  => __( 'Sicherheitslücken', 'plakette' ),
			'desc'   => __( 'Plakette gleicht zweimal am Tag WordPress, alle Plugins und Themes mit der freien Datenbank WPVulnerability ab (sie sammelt CVE, Wordfence, WPScan und Patchstack). Dabei wird nur der Name jedes Plugins bzw. Themes und die WordPress-Version abgefragt – nicht die Adresse deiner Website. Gibt es für eine Lücke noch kein Update, liest Plakette zusätzlich den offiziellen Eintrag bei cve.org.', 'plakette' ),
			'fields' => array(
				array(
					'key'     => 'mail',
					'label'   => __( 'Bei neuer Lücke eine E-Mail schicken', 'plakette' ),
					'type'    => 'toggle',
					'default' => true,
					'help'    => sprintf( __( 'Geht einmal pro neu bekannter Lücke (und bei Entwarnung) an die Adresse aus Einstellungen › Allgemein (%s).', 'plakette' ), get_option( 'admin_email' ) ),
				),
				array(
					'key'   => 'status',
					'label' => __( 'Stand', 'plakette' ),
					'type'  => 'info',
					'html'  => $info,
				),
			),
		);
		return $sections;
	}
}
