<?php
/**
 * Tab „Aktive Funktionen“: everything Plakette does permanently on this website – with its real state (working, paused
 * because another plugin does it, broken), since when, and how to switch it off.
 *
 * Every module key needs an entry in catalogue(); tests/overview.php compares it with the source code.
 */

defined( 'ABSPATH' ) || exit;

class Plakette_Overview {

	/** Meta tags that Plakette leaves to an active SEO plugin (see Plakette_Modules::boot()). */
	const SEO_PLUGIN_KEYS = array( 'home_title', 'home_description', 'seo_titles', 'meta_desc', 'og', 'schema', 'canonical' );

	/**
	 * module key => [ area, title, what it does, check id, settings section ]. Keys in one entry separated by "|" are one feature.
	 */
	public static function catalogue() {
		return array(
			'page_cache'       => array( 'speed', __( 'Seiten-Cache', 'plakette' ), __( 'Speichert fertige Seiten und liefert sie Besuchern sofort aus. Ersetzt Plugins wie WP Super Cache.', 'plakette' ), 'speed_page_cache', '' ),
			'html_gzip'        => array( 'speed', __( 'Komprimierung', 'plakette' ), __( 'Überträgt Seiten gepackt, wenn der Server das nicht selbst macht.', 'plakette' ), 'speed_compression', '' ),
			'modern_images|webp_uploads|lcp_webp' => array( 'speed', __( 'Moderne Bildformate (AVIF/WebP)', 'plakette' ), __( 'Legt kleinere Kopien deiner Bilder an, auch bei neuen Uploads, und liefert sie aus. Ersetzt Plugins wie EWWW oder Converter for Media.', 'plakette' ), 'speed_webp', 'performance' ),
			'lcp|lcp_auto'     => array( 'speed', __( 'Wichtigstes Bild zuerst', 'plakette' ), __( 'Das größte sichtbare Bild lädt mit Vorrang.', 'plakette' ), 'speed_lcp', '' ),
			'img_dims'         => array( 'speed', __( 'Feste Bildmaße', 'plakette' ), __( 'Ergänzt fehlende Breite und Höhe, damit beim Laden nichts verrutscht.', 'plakette' ), 'speed_image_dims', '' ),
			'defer_js'         => array( 'speed', __( 'Skripte verzögert laden', 'plakette' ), __( 'Skripte halten die Anzeige der Seite nicht mehr auf. Ersetzt z. B. Autoptimize.', 'plakette' ), 'speed_render_blocking', '' ),
			'no_emoji'         => array( 'speed', __( 'Kein Emoji-Skript', 'plakette' ), __( 'Lässt das Emoji-Skript von WordPress weg.', 'plakette' ), 'speed_emoji', '' ),
			'no_migrate'       => array( 'speed', __( 'Kein jQuery Migrate', 'plakette' ), __( 'Lässt die Hilfsdatei für sehr alte Skripte weg.', 'plakette' ), 'speed_jquery_migrate', '' ),
			'no_dashicons'     => array( 'speed', __( 'Keine Admin-Symbole für Besucher', 'plakette' ), __( 'Lädt die Symbolschrift des Admin-Bereichs nur für Angemeldete.', 'plakette' ), 'speed_dashicons', '' ),
			'revisions_limit'  => array( 'speed', __( 'Weniger alte Fassungen', 'plakette' ), __( 'WordPress hebt je Beitrag nur noch die letzten 10 Fassungen auf.', 'plakette' ), 'speed_database', '' ),

			'consent'          => array( 'legal', __( 'Cookie-Banner', 'plakette' ), __( 'Hält Dienste zurück, die eine Einwilligung brauchen, und fragt die Besucher. Ersetzt Plugins wie Complianz oder Borlabs Cookie.', 'plakette' ), 'privacy_consent', 'consent' ),
			'embeds'           => array( 'legal', __( 'Videos und Karten erst nach Klick', 'plakette' ), __( 'YouTube, Google Maps und andere laden erst, wenn der Besucher zustimmt.', 'plakette' ), 'privacy_embeds', '' ),
			'stats'            => array( 'legal', __( 'Besucherstatistik', 'plakette' ), __( 'Zählt Seitenaufrufe ohne Cookies und ohne IP-Adressen. Ersetzt z. B. Google Analytics.', 'plakette' ), 'privacy_consent', 'stats' ),
			'remove_services'  => array( 'legal', __( 'Entfernte Dienste', 'plakette' ), __( 'Nimmt fremde Dienste aus der Seite, die du nicht mehr möchtest.', 'plakette' ), 'privacy_consent', '' ),
			'local_fonts'      => array( 'legal', __( 'Lokale Google-Schriften', 'plakette' ), __( 'Schriften kommen von deinem Server statt von Google. Ersetzt z. B. OMGF.', 'plakette' ), 'privacy_google_fonts', 'performance' ),
			'cdn_local'        => array( 'legal', __( 'Lokale Skripte und Stylesheets', 'plakette' ), __( 'Dateien von fremden CDNs kommen von deinem Server.', 'plakette' ), 'privacy_cdn', 'performance' ),
			'local_avatars'    => array( 'legal', __( 'Profilbilder ohne Gravatar', 'plakette' ), __( 'Besucher bekommen keine Bilder von Gravatar-Servern.', 'plakette' ), 'privacy_gravatar', '' ),
			'comment_ip'       => array( 'legal', __( 'Gekürzte IP-Adressen', 'plakette' ), __( 'Neue Kommentare speichern nur einen Teil der IP-Adresse.', 'plakette' ), 'privacy_comment_ip', '' ),
			'comment_note'     => array( 'legal', __( 'Datenschutzhinweis am Kommentarformular', 'plakette' ), __( 'Zeigt den Hinweis unter jedem Kommentarformular.', 'plakette' ), 'privacy_comment_consent', '' ),
			'legal_links'      => array( 'legal', __( 'Links zu Impressum und Datenschutz', 'plakette' ), __( 'Ergänzt die Links am Ende jeder Seite, auf der sie fehlen.', 'plakette' ), 'legal_links', '' ),
			'shop_button'      => array( 'legal', __( 'Text des Bestellknopfs', 'plakette' ), __( 'Der Knopf heißt „Zahlungspflichtig bestellen“.', 'plakette' ), 'legal_shop_button', '' ),
			'a11y_lang'        => array( 'legal', __( 'Sprache der Seiten', 'plakette' ), __( 'Gibt die Sprache für Vorleseprogramme an.', 'plakette' ), 'a11y_lang', '' ),
			'a11y_zoom'        => array( 'legal', __( 'Vergrößern erlaubt', 'plakette' ), __( 'Hebt eine Zoom-Sperre des Themes auf.', 'plakette' ), 'a11y_zoom', '' ),
			'a11y_form_labels' => array( 'legal', __( 'Beschriftete Formularfelder', 'plakette' ), __( 'Ergänzt fehlende Beschriftungen für Vorleseprogramme.', 'plakette' ), 'a11y_form_labels', '' ),
			'a11y_anim'        => array( 'legal', __( 'Animationen für alle lesbar', 'plakette' ), __( 'Eingeblendete Inhalte bleiben auch ohne Animation sichtbar.', 'plakette' ), 'a11y_animations', '' ),
			'link_names'       => array( 'legal', __( 'Beschriftete Links', 'plakette' ), __( 'Ergänzt Namen für Links, die nur aus einem Symbol oder Bild bestehen.', 'plakette' ), 'a11y_link_names', '' ),
			'img_alts'         => array( 'legal', __( 'Ergänzte Alternativtexte', 'plakette' ), __( 'Setzt deine Bildbeschreibungen dort ein, wo sie im Seitencode fehlen.', 'plakette' ), 'a11y_img_alt', '' ),

			'force_https'      => array( 'security', __( 'Weiterleitung auf HTTPS', 'plakette' ), __( 'Leitet unverschlüsselte Aufrufe um. Ersetzt z. B. Really Simple SSL.', 'plakette' ), 'security_https', '' ),
			'mixed_content'    => array( 'security', __( 'Alle Inhalte verschlüsselt', 'plakette' ), __( 'Ändert alte http-Adressen in den Seiten auf https.', 'plakette' ), 'security_mixed_content', '' ),
			'login_limit'      => array( 'security', __( 'Schutz gegen Passwort-Raten', 'plakette' ), __( 'Sperrt die Anmeldung nach mehreren Fehlversuchen für eine Weile. Ersetzt z. B. Limit Login Attempts.', 'plakette' ), 'security_login_limit', '' ),
			'sec_headers'      => array( 'security', __( 'Sicherheits-Header', 'plakette' ), __( 'Schickt Browsern Schutzregeln mit jeder Seite.', 'plakette' ), 'security_headers', '' ),
			'no_xmlrpc'        => array( 'security', __( 'XML-RPC aus', 'plakette' ), __( 'Schaltet die alte Fernsteuerung von WordPress ab.', 'plakette' ), 'security_xmlrpc', '' ),
			'no_user_enum'     => array( 'security', __( 'Anmeldenamen verborgen', 'plakette' ), __( 'Fremde können die Namen der Benutzer nicht mehr abfragen.', 'plakette' ), 'security_user_enum', '' ),
			'hide_errors'      => array( 'security', __( 'Fehlermeldungen verborgen', 'plakette' ), __( 'Besucher sehen keine technischen Fehler.', 'plakette' ), 'security_debug', '' ),
			'no_generator'     => array( 'security', __( 'WordPress-Version verborgen', 'plakette' ), __( 'Entfernt die Versionsangabe aus dem Seitenkopf.', 'plakette' ), 'security_version_leak', '' ),

			'sitemap'          => array( 'seo', __( 'XML-Sitemap', 'plakette' ), __( 'Hält das Inhaltsverzeichnis für Suchmaschinen eingeschaltet.', 'plakette' ), 'seo_sitemap', '' ),
			'robots_sitemap'   => array( 'seo', __( 'Sitemap in der robots.txt', 'plakette' ), __( 'Nennt Suchmaschinen die Adresse der Sitemap.', 'plakette' ), 'seo_robots', '' ),
			'image_sitemap'    => array( 'seo', __( 'Bilder in der Sitemap', 'plakette' ), __( 'Meldet Google auch die Bilder deiner Seiten.', 'plakette' ), 'seo_image_sitemap', '' ),
			'title_tag'        => array( 'seo', __( 'Seitentitel ausgeben', 'plakette' ), __( 'Gibt den Titel aus, wenn das Theme es nicht tut.', 'plakette' ), 'seo_home_title', '' ),
			'home_title'       => array( 'seo', __( 'Titel der Startseite', 'plakette' ), __( 'Dein eigener Titel für Google und den Browser-Tab.', 'plakette' ), 'seo_home_title', '' ),
			'home_description' => array( 'seo', __( 'Beschreibung der Startseite', 'plakette' ), __( 'Dein Text für das Suchergebnis der Startseite.', 'plakette' ), 'seo_home_description', '' ),
			'seo_titles'       => array( 'seo', __( 'Eigene Seitentitel für Google', 'plakette' ), __( 'Gibt die Titel aus, die du für einzelne Seiten eingetragen hast.', 'plakette' ), 'content_titles', '' ),
			'meta_desc'        => array( 'seo', __( 'Beschreibungen für Google', 'plakette' ), __( 'Jede Seite bekommt eine Beschreibung, neue Beiträge automatisch.', 'plakette' ), 'content_descriptions', '' ),
			'og'               => array( 'seo', __( 'Vorschau beim Teilen', 'plakette' ), __( 'Titel, Text und Bild für WhatsApp, Facebook und andere.', 'plakette' ), 'seo_social', '' ),
			'schema'           => array( 'seo', __( 'Strukturierte Daten', 'plakette' ), __( 'Beschreibt deine Inhalte in einer Form, die Google versteht.', 'plakette' ), 'seo_schema', '' ),
			'canonical'        => array( 'seo', __( 'Eindeutige Adressen (Canonical)', 'plakette' ), __( 'Nennt Google die richtige Adresse von Start- und Übersichtsseiten.', 'plakette' ), 'seo_canonical', '' ),
			'company_schema'   => array( 'seo', __( 'Firmenprofil für Google', 'plakette' ), __( 'Gibt Adresse, Öffnungszeiten und Profile als strukturierte Daten aus.', 'plakette' ), 'seo_company_schema', 'company' ),
			'noindex_search'   => array( 'seo', __( 'Suchergebnisse nicht bei Google', 'plakette' ), __( 'Interne Such- und Fehlerseiten bleiben aus Google heraus.', 'plakette' ), '', '' ),
		);
	}

	/** Everything the tab needs. */
	public static function state() {
		$cat    = self::catalogue();
		$known  = array();
		$items  = array();
		$origin = self::origins();
		foreach ( $cat as $keys => $c ) {
			$keys  = explode( '|', $keys );
			$known = array_merge( $known, $keys );
			$on    = array_values( array_filter( $keys, array( 'Plakette_Modules', 'on' ) ) );
			if ( ! $on && ! ( 'stats' === $keys[0] && Plakette_Stats::active() ) ) {
				continue;
			}
			list( $state, $note ) = self::status( $keys[0] );
			$item = array(
				'id'       => $keys[0],
				'area'     => $c[0],
				'title'    => $c[1],
				'text'     => $c[2],
				'check'    => $c[3],
				'settings' => $c[4],
				'state'    => $state,
				'note'     => $note,
			);
			// One entry in the protocol switches the whole feature off – only then offer it here.
			$from = array_values( array_unique( array_map( fn( $k ) => $origin[ $k ]['run'] ?? '', $on ) ) );
			if ( $on && isset( $origin[ $on[0] ] ) ) {
				$item['since'] = $origin[ $on[0] ]['since'];
				if ( 1 === count( $from ) && $origin[ $on[0] ]['off'] ) {
					$item['run']      = $from[0];
					$item['runCheck'] = $origin[ $on[0] ]['check'];
				}
			}
			$items[] = $item;
		}
		foreach ( array_diff( array_keys( array_filter( Plakette_Modules::all() ) ), $known ) as $key ) {
			$items[] = array( 'id' => $key, 'area' => 'more', 'title' => $key, 'text' => '', 'check' => '', 'settings' => '', 'state' => 'on', 'note' => '' );
		}
		return array(
			'items'  => array_merge( $items, self::background() ),
			'others' => self::others(),
			'files'  => self::files(),
			'cache'  => self::cache(),
		);
	}

	/** Does the feature really work right now? [ on | paused | broken, note ] */
	private static function status( $key ) {
		$seo = Plakette_Env::seo_plugin();
		if ( $seo && in_array( $key, self::SEO_PLUGIN_KEYS, true ) ) {
			/* translators: %s: plugin name */
			return array( 'paused', sprintf( __( '%s gibt diese Angaben aus. Plakette hält sich zurück, damit nichts doppelt erscheint.', 'plakette' ), $seo ) );
		}
		if ( class_exists( 'Plakette_Legacy' ) && Plakette_Legacy::handles( $key ) ) {
			return array( 'paused', __( 'Das erledigt gerade noch ein älteres Plugin von i-make.media.', 'plakette' ) );
		}
		switch ( $key ) {
			case 'page_cache':
				if ( ! Plakette_Page_Cache::enabled() ) {
					$other = Plakette_Env::cache_plugin();
					return array(
						'broken',
						$other
							/* translators: %s: plugin name */
							? sprintf( __( 'Eingeschaltet, arbeitet aber nicht: Den Cache übernimmt %s.', 'plakette' ), $other )
							: __( 'Eingeschaltet, arbeitet aber nicht: Die Datei advanced-cache.php oder die Zeile WP_CACHE in der wp-config.php fehlt. Schalte Plakette unter „Plugins“ einmal aus und wieder ein.', 'plakette' ),
					);
				}
				break;
			case 'consent':
				$st = Plakette_Consent::status();
				if ( 'both' === $st['state'] ) {
					/* translators: %s: other consent tool */
					return array( 'broken', sprintf( __( 'Zwei Banner sind gleichzeitig aktiv. Schalte eines ab: Plakette oder %s.', 'plakette' ), $st['foreign'] ) );
				}
				return array( 'on', __( 'Erscheint nur auf Seiten, die etwas enthalten, das eine Einwilligung braucht.', 'plakette' ) );
			case 'modern_images':
				$foreign = Plakette_Image_Delivery::foreign();
				if ( $foreign ) {
					/* translators: %s: plugin names */
					return array( 'paused', sprintf( __( 'Moderne Formate liefert laut letzter Prüfung schon %s.', 'plakette' ), implode( ', ', array_keys( $foreign ) ) ) );
				}
				break;
			case 'mixed_content':
				if ( ! str_starts_with( home_url(), 'https://' ) ) {
					return array( 'paused', __( 'Wirkt erst, wenn deine Website über https läuft.', 'plakette' ) );
				}
				break;
		}
		return array( 'on', '' );
	}

	/** Protocol: which entry switched a module on? [ key => [ run, check, since, off (undo switches it off) ] ] */
	private static function origins() {
		global $wpdb;
		$table = Plakette_Log::table();
		$rows  = $wpdb->get_results( "SELECT run_id, check_id, undo_ops, created FROM {$table} WHERE undone = 0 AND undo_ops LIKE '%[\"module\",%' ORDER BY id DESC LIMIT 500", ARRAY_A ); // phpcs:ignore WordPress.DB
		$out   = array();
		foreach ( (array) $rows as $row ) {
			foreach ( array_reverse( (array) json_decode( $row['undo_ops'], true ) ) as $op ) {
				if ( ! is_array( $op ) || 'module' !== ( $op[0] ?? '' ) ) {
					continue;
				}
				$key = (string) $op[1];
				$off = empty( $op[2] );
				if ( ! isset( $out[ $key ] ) ) {
					$out[ $key ] = array( 'run' => $row['run_id'], 'check' => $row['check_id'], 'since' => $row['created'], 'off' => $off, 'open' => ! $off );
				} elseif ( $out[ $key ]['open'] ) {
					// Changed again later (e.g. more headers): "since" is when it was switched on; an undo only goes one step back.
					$out[ $key ]['since'] = $row['created'];
					$out[ $key ]['open']  = ! $off;
				}
			}
		}
		return $out;
	}

	/** Tasks that run by a setting, not by a module. */
	private static function background() {
		$out  = array();
		$rows = array(
			array( 'vulns', 'watch', __( 'Wächter für Sicherheitslücken', 'plakette' ), __( 'Vergleicht WordPress, Plugins und Themes zweimal am Tag mit einer Datenbank bekannter Lücken.', 'plakette' ), true ),
			array( 'vulns', 'mail', __( 'E-Mail bei neuer Sicherheitslücke', 'plakette' ), __( 'Schreibt dir, sobald eine Lücke deine Website betrifft.', 'plakette' ), null ),
			array( 'dashboard', 'auto_audit', __( 'Wöchentliche Prüfung', 'plakette' ), __( 'Prüft die Website im Hintergrund und ändert dabei nichts.', 'plakette' ), null ),
			array( 'general', 'auto_update', __( 'Automatische Updates von Plakette', 'plakette' ), __( 'Neue Versionen von Plakette installieren sich selbst.', 'plakette' ), null ),
		);
		if ( isset( Plakette_Settings::sections()['breakdance'] ) ) {
			$rows[] = array( 'breakdance', 'seo_bridge', __( 'Breakdance-Texte für SEO-Plugins', 'plakette' ), __( 'Gibt Yoast SEO, Rank Math und Worthy den Text deiner Breakdance-Seiten.', 'plakette' ), null );
		}
		foreach ( $rows as list( $section, $key, $title, $text, $on ) ) {
			if ( $on ?? Plakette_Settings::get( $section, $key ) ) {
				$out[] = array( 'id' => $section . '_' . $key, 'area' => 'background', 'title' => $title, 'text' => $text, 'check' => '', 'settings' => true === $on ? '' : $section, 'state' => 'on', 'note' => '' );
			}
		}
		return $out;
	}

	/** Big jobs Plakette could do but does not: who does them? [ [ title, text, check, settings ] ] */
	private static function others() {
		$out  = array();
		$none = __( 'Aus, auch kein anderes bekanntes Plugin erledigt das.', 'plakette' );
		/* translators: %s: plugin name */
		$by = fn( $name ) => sprintf( __( 'Aus. Das übernimmt %s.', 'plakette' ), $name );
		if ( ! Plakette_Modules::on( 'page_cache' ) ) {
			$name  = Plakette_Env::cache_plugin();
			$out[] = array( 'title' => __( 'Seiten-Cache', 'plakette' ), 'text' => $name ? $by( $name ) : $none, 'check' => 'speed_page_cache', 'settings' => '' );
		}
		if ( ! Plakette_Modules::on( 'consent' ) ) {
			$name  = Plakette_Consent::status()['foreign'];
			$out[] = array( 'title' => __( 'Cookie-Banner', 'plakette' ), 'text' => $name ? $by( $name ) : __( 'Aus. Ob deine Website einen braucht, zeigt der Prüfpunkt.', 'plakette' ), 'check' => 'privacy_consent', 'settings' => '' );
		}
		if ( ! Plakette_Modern_Images::active() ) {
			$name  = implode( ', ', array_keys( Plakette_Image_Delivery::foreign() ) );
			$out[] = array( 'title' => __( 'Moderne Bildformate (AVIF/WebP)', 'plakette' ), 'text' => $name ? sprintf( __( 'Aus. Moderne Formate liefert laut letzter Prüfung schon %s.', 'plakette' ), $name ) : $none, 'check' => 'speed_webp', 'settings' => '' );
		}
		if ( ! Plakette_Stats::active() ) {
			$out[] = array( 'title' => __( 'Besucherstatistik', 'plakette' ), 'text' => __( 'Aus.', 'plakette' ), 'check' => '', 'settings' => 'stats' );
		}
		return $out;
	}

	/** Lines Plakette added to server files: [ [ file, text ] ]. */
	private static function files() {
		$out  = array();
		$path = Plakette_Env::htaccess_path();
		$text = is_readable( $path ) ? (string) file_get_contents( $path ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( preg_match_all( '/^# BEGIN Plakette ([^\r\n]+)\R(.*?)^# END Plakette \1/ms', $text, $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $block ) {
				// A removed block leaves its two comment lines behind.
				if ( '' !== trim( (string) preg_replace( '/^#.*$/m', '', $block[2] ) ) ) {
					$out[] = array( 'file' => '.htaccess', 'text' => trim( $block[1] ) );
				}
			}
		}
		$path = Plakette_Env::wpconfig_path();
		$text = $path && is_readable( $path ) ? (string) file_get_contents( $path ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( preg_match_all( "/^define\( '(\w+)', true \); \/\/ Added by Plakette/m", $text, $m ) ) {
			$what = array(
				'WP_CACHE'                      => __( 'schaltet den Seiten-Cache ein', 'plakette' ),
				'DISALLOW_FILE_EDIT'            => __( 'Datei-Editor im Admin-Bereich ist aus', 'plakette' ),
				'CORE_UPGRADE_SKIP_NEW_BUNDLED' => __( 'keine neuen Standard-Themes bei Updates', 'plakette' ),
			);
			foreach ( $m[1] as $name ) {
				$out[] = array( 'file' => 'wp-config.php', 'text' => $name . ( isset( $what[ $name ] ) ? ' (' . $what[ $name ] . ')' : '' ) );
			}
		}
		return $out;
	}

	/** Box „Cache“: own pages or the plugin that caches instead. */
	private static function cache() {
		return array( 'on' => Plakette_Page_Cache::enabled(), 'broken' => Plakette_Modules::on( 'page_cache' ) && ! Plakette_Page_Cache::enabled(), 'other' => Plakette_Env::cache_plugin() ) + Plakette_Page_Cache::stats();
	}
}
