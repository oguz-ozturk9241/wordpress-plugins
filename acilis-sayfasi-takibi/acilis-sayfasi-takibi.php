<?php
/**
 * Plugin Name:       Açılış Sayfası Takibi
 * Description:       Ziyaretçilerin siteye hangi sayfadan girdiğini gün gün izler. Google organik, Google Ads, doğrudan ve diğer ziyaretleri ayrı gösterir. Çerez kullanmaz, IP adresi kaydetmez, dış servise bağlanmaz.
 * Version:           1.0.0
 * Requires at least: 5.7
 * Requires PHP:      7.2
 * Author:            Oğuz Öztürk
 * License:           GPL-2.0-or-later
 * Text Domain:       acilis-sayfasi-takibi
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'AST_SURUM', '1.0.0' );
define( 'AST_DOSYA', __FILE__ );
define( 'AST_SAKLAMA_AY', 24 );

// Kaynak numaraları veritabanına yazılır, sonradan değiştirilmemeli.
define( 'AST_ORGANIK', 1 );
define( 'AST_ADS', 2 );
define( 'AST_DOGRUDAN', 3 );
define( 'AST_DIGER', 4 );

function ast_tablo() {
	global $wpdb;
	return $wpdb->prefix . 'acilis_takip';
}

// ═══════════════════════════════════════════════════════════
// 1. Kurulum ve eski kayıtların temizliği
// ═══════════════════════════════════════════════════════════
function ast_kur() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';

	$tablo   = ast_tablo();
	$karakter = $wpdb->get_charset_collate();

	// Her gün + sayfa + kaynak için tek satır. Ziyaret başına satır açılmaz.
	dbDelta(
		"CREATE TABLE $tablo (
  gun date NOT NULL,
  yol_ozet char(32) NOT NULL,
  kaynak tinyint(3) unsigned NOT NULL,
  yol varchar(500) NOT NULL,
  yazi_id bigint(20) unsigned NOT NULL DEFAULT 0,
  ziyaret int(10) unsigned NOT NULL DEFAULT 0,
  goruntuleme int(10) unsigned NOT NULL DEFAULT 0,
  coklu int(10) unsigned NOT NULL DEFAULT 0,
  sure bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (gun,yol_ozet,kaynak),
  KEY yol_gun (yol_ozet,gun),
  KEY yazi_gun (yazi_id,gun)
) $karakter;"
	);

	add_option( 'ast_anahtar', wp_generate_password( 64, false ) );
	add_option( 'ast_baslangic', wp_date( 'Y-m-d' ) );

	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $tablo ) ) ) === $tablo ) {
		update_option( 'ast_surum', AST_SURUM );
	}

	if ( ! wp_next_scheduled( 'ast_temizlik' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'ast_temizlik' );
	}
}
register_activation_hook( __FILE__, 'ast_kur' );

// ZIP ile güncelleme ve çoklu site kurulumlarında etkinleştirme adımı çalışmayabilir.
add_action(
	'admin_init',
	function () {
		if ( ! wp_doing_ajax() && get_option( 'ast_surum' ) !== AST_SURUM && current_user_can( 'manage_options' ) ) {
			ast_kur();
		}
	}
);

// Kayıtlar bilerek silinmez, eklenti yeniden açılınca geçmiş kaldığı yerden sürer.
register_deactivation_hook(
	__FILE__,
	function () {
		wp_clear_scheduled_hook( 'ast_temizlik' );
	}
);

add_action(
	'ast_temizlik',
	function () {
		global $wpdb;
		$sinir = ( new DateTimeImmutable( 'now', wp_timezone() ) )->modify( '-' . AST_SAKLAMA_AY . ' months' )->format( 'Y-m-d' );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . ast_tablo() . ' WHERE gun < %s', $sinir ) ); // phpcs:ignore WordPress.DB
	}
);

// ═══════════════════════════════════════════════════════════
// 2. Ortak yardımcılar
// ═══════════════════════════════════════════════════════════

// Sayfa adresi sunucuda imzalanır. İmzasız veya uydurma adresler kaydedilmez.
function ast_imza( $yol, $yazi_id ) {
	return substr( hash_hmac( 'sha256', $yazi_id . '|' . $yol, (string) get_option( 'ast_anahtar' ) ), 0, 32 );
}

function ast_yol_ozeti( $yol ) {
	return md5( '/' . trim( $yol, '/' ) );
}

function ast_bot_deseni() {
	return 'bot|crawl|spider|slurp|mediapartners|google-inspectiontool|googleother|google-extended|apis-google|feedfetcher|lighthouse|pagespeed|gtmetrix|pingdom|headless|phantomjs|facebookexternalhit|bingpreview|curl|wget|python|httpclient|scrapy|uptime|monitor';
}

function ast_bot_mu( $ua ) {
	// CUBOT bir telefon markasıdır, bot sayılmamalı.
	$ua = str_ireplace( 'cubot', '', $ua );
	return '' === trim( $ua ) || 1 === preg_match( '/' . ast_bot_deseni() . '/i', $ua );
}

// Yazar, editör ve yöneticiler sayılmaz.
function ast_ekip_mi() {
	return is_user_logged_in() && current_user_can( 'edit_posts' );
}

// İstenen sayfanın soru işaretinden önceki adresi. Kişisel bilgi taşıyabilen
// ekler kaydedilmez. Sade bağlantı yapısında yalnızca yazı numarası eklenir.
function ast_gecerli_yol( $yazi_id ) {
	$istek = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security
	$yol   = rawurldecode( explode( '?', $istek, 2 )[0] );
	$yol   = preg_replace( '/[\x00-\x1F\x7F<>"\']/', '', wp_check_invalid_utf8( $yol ) );
	if ( ! $yol ) {
		return ''; // Bozuk adres ana sayfa sayılmasın.
	}
	$yol = '/' . ltrim( $yol, '/' );

	if ( $yazi_id && ! get_option( 'permalink_structure' ) && ! is_front_page() ) {
		$yol .= '?p=' . $yazi_id;
	}
	return $yol;
}

// ═══════════════════════════════════════════════════════════
// 3. Sitedeki takip kodu: sayfanın sonunda, görünmez ve dosyasız
// ═══════════════════════════════════════════════════════════
add_action( 'wp_footer', 'ast_takip_kodu', 99 );

function ast_takip_kodu() {
	if ( is_404() || is_search() || is_feed() || is_embed() || is_preview() || is_customize_preview() || ast_ekip_mi() ) {
		return;
	}
	if ( get_option( 'ast_surum' ) === false ) {
		return;
	}

	$yazi_id = is_singular() ? (int) get_queried_object_id() : 0;
	$yol     = ast_gecerli_yol( $yazi_id );
	if ( '' === $yol || strlen( $yol ) > 500 ) {
		return;
	}

	$ayar = array(
		// Göreli adres: www'li ve www'siz açılışlarda da aynı siteye gider.
		'u' => wp_make_link_relative( admin_url( 'admin-ajax.php' ) ) . '?action=ast_kayit',
		'y' => $yol,
		'p' => $yazi_id,
		'i' => ast_imza( $yol, $yazi_id ),
		// Kısa ve genel liste. Ayrıntılı bot kontrolü sunucuda yapılır.
		'r' => 'bot|crawl|spider|slurp|mediapartners|inspectiontool|lighthouse|headless',
	);

	$kod = str_replace(
		'__AYAR__',
		wp_json_encode( $ayar, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE ),
		require __DIR__ . '/includes/takip-kodu.php'
	);

	// Bu işaretler önbellek eklentilerinin kodu geciktirmesini önler.
	wp_print_inline_script_tag(
		$kod,
		array(
			'id'               => 'ast-takip',
			'data-cfasync'     => 'false',
			'data-no-optimize' => '1',
			'data-no-defer'    => '1',
			'data-no-minify'   => '1',
			'nowprocket'       => true,
		)
	);
}

add_filter(
	'rocket_delay_js_exclusions',
	function ( $liste ) {
		$liste   = (array) $liste;
		$liste[] = 'ast-takip';
		return $liste;
	}
);

// ═══════════════════════════════════════════════════════════
// 4. Kaydı alan adres. Her durumda boş yanıt (204) döner.
// ═══════════════════════════════════════════════════════════
add_action( 'wp_ajax_ast_kayit', 'ast_kayit_al' );
add_action( 'wp_ajax_nopriv_ast_kayit', 'ast_kayit_al' );

function ast_kayit_al() {
	ast_kaydet();
	status_header( 204 );
	exit;
}

function ast_sayi( $ad, $en_cok ) {
	$deger = isset( $_POST[ $ad ] ) && is_scalar( $_POST[ $ad ] ) ? (int) $_POST[ $ad ] : 0; // phpcs:ignore WordPress.Security
	return max( 0, min( $en_cok, $deger ) );
}

function ast_kaydet() {
	global $wpdb;

	// Herkese açık, önbellekli sayfalarda nonce kullanılamaz. Yerine adres imzası var.
	// phpcs:disable WordPress.Security
	if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== $_SERVER['REQUEST_METHOD'] || ast_ekip_mi() ) {
		return;
	}
	if ( ast_bot_mu( isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) $_SERVER['HTTP_USER_AGENT'] : '' ) ) {
		return;
	}
	if ( ! isset( $_POST['y'], $_POST['i'] ) || ! is_string( $_POST['y'] ) || ! is_string( $_POST['i'] ) ) {
		return;
	}

	$yol     = wp_unslash( $_POST['y'] );
	$imza    = wp_unslash( $_POST['i'] );
	// phpcs:enable
	$yazi_id = ast_sayi( 'p', PHP_INT_MAX );
	$kaynak  = ast_sayi( 'k', 99 );

	if ( strlen( $yol ) > 500 || $kaynak < AST_ORGANIK || $kaynak > AST_DIGER || ! get_option( 'ast_anahtar' ) ) {
		return;
	}
	if ( ! hash_equals( ast_imza( $yol, $yazi_id ), $imza ) ) {
		return;
	}

	$yeni  = ast_sayi( 'b', 1 );
	$sayfa = ast_sayi( 'g', 1 );
	$coklu = ast_sayi( 'c', 1 );
	$sure  = ast_sayi( 's', 1800 );
	// Gece yarısını aşan ziyaret, başladığı günün satırında kalır.
	$gun  = wp_date( 'Y-m-d', time() - ( $yeni ? 0 : ast_sayi( 'a', 43200 ) ) );
	$ozet = ast_yol_ozeti( $yol );
	$tablo = ast_tablo();

	$wpdb->suppress_errors( true );
	// phpcs:disable WordPress.DB
	if ( $yeni ) {
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO $tablo (gun, yol_ozet, kaynak, yol, yazi_id, ziyaret, goruntuleme, coklu, sure)
				VALUES (%s, %s, %d, %s, %d, 1, 1, 0, 0)
				ON DUPLICATE KEY UPDATE ziyaret = ziyaret + 1, goruntuleme = goruntuleme + 1",
				$gun,
				$ozet,
				$kaynak,
				$yol,
				$yazi_id
			)
		);
	} elseif ( $sayfa || $sure ) {
		// Sürdürme bildirimi yeni satır açamaz, yalnızca var olan satırı günceller.
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE $tablo SET goruntuleme = goruntuleme + %d, coklu = coklu + %d, sure = sure + %d
				WHERE gun = %s AND yol_ozet = %s AND kaynak = %d",
				$sayfa,
				$sayfa ? $coklu : 0,
				$sure,
				$gun,
				$ozet,
				$kaynak
			)
		);
	}
	// phpcs:enable
}

if ( is_admin() ) {
	require_once __DIR__ . '/includes/panel.php';
}
