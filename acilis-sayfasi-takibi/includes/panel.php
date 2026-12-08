<?php
/**
 * wp-admin ekranı: özet kutuları, günlük grafik, ilk 30 sayfa, günlük döküm, son eklenenler.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function ast_yetki() {
	return apply_filters( 'ast_panel_yetkisi', 'manage_options' );
}

// Renk kaynağa bağlıdır, filtre değişince aynı kalır.
function ast_kaynaklar() {
	return array(
		AST_ORGANIK  => array( 'ad' => 'Google organik', 'renk' => '#2a78d6' ),
		AST_ADS      => array( 'ad' => 'Google Ads', 'renk' => '#eb6834' ),
		AST_DOGRUDAN => array( 'ad' => 'Doğrudan', 'renk' => '#1baf7a' ),
		AST_DIGER    => array( 'ad' => 'Diğer', 'renk' => '#787671' ),
	);
}

add_action(
	'admin_menu',
	function () {
		$kanca = add_menu_page( 'Açılış Sayfaları', 'Açılış Sayfaları', ast_yetki(), 'ast-panel', 'ast_panel', 'dashicons-chart-line', 26 );
		add_action(
			'admin_enqueue_scripts',
			function ( $sayfa ) use ( $kanca ) {
				if ( $sayfa === $kanca ) {
					wp_enqueue_style( 'ast-panel', plugins_url( 'assets/panel.css', AST_DOSYA ), array(), AST_SURUM );
					wp_enqueue_script( 'ast-panel', plugins_url( 'assets/panel.js', AST_DOSYA ), array(), AST_SURUM, true );
				}
			}
		);
	}
);

// ═══════════════════════════════════════════════════════════
// Filtreler
// ═══════════════════════════════════════════════════════════
function ast_get( $ad ) {
	return isset( $_GET[ $ad ] ) && is_string( $_GET[ $ad ] ) ? sanitize_text_field( wp_unslash( $_GET[ $ad ] ) ) : ''; // phpcs:ignore WordPress.Security
}

function ast_tarih( $metin ) {
	$t = DateTimeImmutable::createFromFormat( '!Y-m-d', $metin, wp_timezone() );
	return $t && $t->format( 'Y-m-d' ) === $metin ? $t : null;
}

function ast_filtre() {
	$bugun    = new DateTimeImmutable( 'today', wp_timezone() );
	$araliklar = array(
		'bugun' => array( $bugun, $bugun ),
		'dun'   => array( $bugun->modify( '-1 day' ), $bugun->modify( '-1 day' ) ),
		'7'     => array( $bugun->modify( '-6 days' ), $bugun ),
		'30'    => array( $bugun->modify( '-29 days' ), $bugun ),
		'90'    => array( $bugun->modify( '-89 days' ), $bugun ),
	);

	$aralik = ast_get( 'aralik' );
	if ( 'ozel' === $aralik ) {
		$bas = ast_tarih( ast_get( 'bas' ) );
		$bit = ast_tarih( ast_get( 'bit' ) );
		if ( $bas && $bit ) {
			if ( $bas > $bit ) {
				list( $bas, $bit ) = array( $bit, $bas );
			}
			$bit     = min( $bit, $bugun );
			$bas     = min( $bas, $bit );
			$en_eski = $bugun->modify( '-' . AST_SAKLAMA_AY . ' months' );
			$bas     = max( $bas, $en_eski );
			$bit     = max( $bit, $bas );
		} else {
			$aralik = '30';
		}
	}
	if ( 'ozel' !== $aralik ) {
		if ( ! isset( $araliklar[ $aralik ] ) ) {
			$aralik = '30';
		}
		list( $bas, $bit ) = $araliklar[ $aralik ];
	}

	$gun     = (int) $bas->diff( $bit )->days + 1;
	$kaynak  = (int) ast_get( 'kaynak' );
	$sayfa   = ast_get( 'sayfa' );
	$onc_bas = $bas->modify( '-' . $gun . ' days' );

	return array(
		'aralik'  => (string) $aralik,
		'bas'     => $bas->format( 'Y-m-d' ),
		'bit'     => $bit->format( 'Y-m-d' ),
		'gun'     => $gun,
		'onc_bas' => $onc_bas->format( 'Y-m-d' ),
		'onc_bit' => $bas->modify( '-1 day' )->format( 'Y-m-d' ),
		// Kurulum günü yarım gün olduğu için karşılaştırmaya katılmaz.
		'karsilastir' => $onc_bas->format( 'Y-m-d' ) > (string) get_option( 'ast_baslangic', '9999-12-31' ),
		'bugunlu' => $bit->format( 'Y-m-d' ) === $bugun->format( 'Y-m-d' ),
		'kaynak'  => array_key_exists( $kaynak, ast_kaynaklar() ) ? $kaynak : 0,
		'sayfa'   => preg_match( '/^[a-f0-9]{32}$/', $sayfa ) ? $sayfa : '',
	);
}

function ast_link( $f, $degisen = array() ) {
	$arg = array_merge(
		array(
			'page'   => 'ast-panel',
			'aralik' => $f['aralik'],
			'bas'    => 'ozel' === $f['aralik'] ? $f['bas'] : '',
			'bit'    => 'ozel' === $f['aralik'] ? $f['bit'] : '',
			'kaynak' => $f['kaynak'],
			'sayfa'  => $f['sayfa'],
		),
		$degisen
	);
	return add_query_arg( array_filter( $arg ), admin_url( 'admin.php' ) );
}

// ═══════════════════════════════════════════════════════════
// Sorgular
// ═══════════════════════════════════════════════════════════
function ast_kosul( $bas, $bit, $kaynak, $sayfa = '' ) {
	global $wpdb;
	$sql = $wpdb->prepare( 'gun BETWEEN %s AND %s', $bas, $bit );
	if ( $kaynak ) {
		$sql .= $wpdb->prepare( ' AND kaynak = %d', $kaynak );
	}
	if ( $sayfa ) {
		$sql .= $wpdb->prepare( ' AND yol_ozet = %s', $sayfa );
	}
	return $sql;
}

// phpcs:disable WordPress.DB
function ast_ozet( $kosul ) {
	global $wpdb;
	$satir = $wpdb->get_row( 'SELECT SUM(ziyaret) AS ziyaret, SUM(goruntuleme) AS goruntuleme, SUM(coklu) AS coklu, SUM(sure) AS sure FROM ' . ast_tablo() . " WHERE $kosul", ARRAY_A );
	return array_map( 'intval', $satir ? $satir : array( 'ziyaret' => 0, 'goruntuleme' => 0, 'coklu' => 0, 'sure' => 0 ) );
}

function ast_gunluk( $f ) {
	global $wpdb;
	$bos  = array_fill_keys( array_keys( ast_kaynaklar() ), 0 );
	$veri = array();
	$gun  = ast_tarih( $f['bas'] );
	for ( $i = 0; $i < $f['gun']; $i++ ) {
		$veri[ $gun->modify( "+$i days" )->format( 'Y-m-d' ) ] = $bos;
	}
	$kosul = ast_kosul( $f['bas'], $f['bit'], $f['kaynak'], $f['sayfa'] );
	foreach ( $wpdb->get_results( 'SELECT gun, kaynak, SUM(ziyaret) AS ziyaret FROM ' . ast_tablo() . " WHERE $kosul GROUP BY gun, kaynak" ) as $s ) {
		if ( isset( $veri[ $s->gun ][ (int) $s->kaynak ] ) ) {
			$veri[ $s->gun ][ (int) $s->kaynak ] = (int) $s->ziyaret;
		}
	}
	return $veri;
}

function ast_ilk_sayfalar( $f ) {
	global $wpdb;
	$kosul = ast_kosul( $f['bas'], $f['bit'], $f['kaynak'] );
	$liste = $wpdb->get_results(
		'SELECT yol_ozet, MAX(yol) AS yol, MAX(yazi_id) AS yazi_id,
			SUM(ziyaret) AS ziyaret, SUM(goruntuleme) AS goruntuleme, SUM(coklu) AS coklu, SUM(sure) AS sure,
			SUM(CASE WHEN kaynak = 1 THEN ziyaret ELSE 0 END) AS k1,
			SUM(CASE WHEN kaynak = 2 THEN ziyaret ELSE 0 END) AS k2,
			SUM(CASE WHEN kaynak = 3 THEN ziyaret ELSE 0 END) AS k3,
			SUM(CASE WHEN kaynak = 4 THEN ziyaret ELSE 0 END) AS k4
		FROM ' . ast_tablo() . " WHERE $kosul
		GROUP BY yol_ozet ORDER BY ziyaret DESC, sure DESC LIMIT 30",
		ARRAY_A
	);

	$onceki = array();
	if ( $liste && $f['karsilastir'] ) {
		$ozetler = "'" . implode( "','", array_map( 'esc_sql', wp_list_pluck( $liste, 'yol_ozet' ) ) ) . "'";
		$kosul   = ast_kosul( $f['onc_bas'], $f['onc_bit'], $f['kaynak'] );
		foreach ( $wpdb->get_results( 'SELECT yol_ozet, SUM(ziyaret) AS ziyaret FROM ' . ast_tablo() . " WHERE $kosul AND yol_ozet IN ($ozetler) GROUP BY yol_ozet" ) as $s ) {
			$onceki[ $s->yol_ozet ] = (int) $s->ziyaret;
		}
	}
	foreach ( $liste as $i => $s ) {
		$liste[ $i ]['onceki'] = isset( $onceki[ $s['yol_ozet'] ] ) ? $onceki[ $s['yol_ozet'] ] : 0;
	}
	return $liste;
}

function ast_son_eklenenler( $f ) {
	global $wpdb;
	$turler = array_values( array_diff( array_keys( array_filter( get_post_types( array( 'public' => true ), 'names' ), 'is_post_type_viewable' ) ), array( 'attachment' ) ) );
	$yazilar = get_posts(
		array(
			'post_type'        => $turler,
			'post_status'      => 'publish',
			'posts_per_page'   => 10,
			'orderby'          => 'date',
			'order'            => 'DESC',
			'suppress_filters' => true,
		)
	);
	$ziyaret = array();
	if ( $yazilar ) {
		$idler = implode( ',', array_map( 'intval', wp_list_pluck( $yazilar, 'ID' ) ) );
		$kosul = ast_kosul( $f['bas'], $f['bit'], $f['kaynak'] );
		foreach ( $wpdb->get_results( 'SELECT yazi_id, MAX(yol_ozet) AS ozet, SUM(ziyaret) AS ziyaret FROM ' . ast_tablo() . " WHERE $kosul AND yazi_id IN ($idler) GROUP BY yazi_id" ) as $s ) {
			$ziyaret[ (int) $s->yazi_id ] = $s;
		}
	}
	return array( $yazilar, $ziyaret );
}
// phpcs:enable

// ═══════════════════════════════════════════════════════════
// Biçimlendirme
// ═══════════════════════════════════════════════════════════
function ast_rakam( $sayi, $ondalik = 0 ) {
	return number_format( $sayi, $ondalik, ',', '.' );
}

function ast_sure_yaz( $saniye, $ziyaret ) {
	if ( ! $ziyaret ) {
		return '—';
	}
	$ort = (int) round( $saniye / $ziyaret );
	return $ort >= 60 ? floor( $ort / 60 ) . ' dk ' . ( $ort % 60 ) . ' sn' : $ort . ' sn';
}

function ast_derinlik( $s ) {
	return $s['ziyaret'] ? ast_rakam( $s['goruntuleme'] / $s['ziyaret'], 1 ) : '—';
}

function ast_tek_sayfa( $s ) {
	return $s['ziyaret'] ? '%' . round( 100 * max( 0, $s['ziyaret'] - $s['coklu'] ) / $s['ziyaret'] ) : '—';
}

// Az ziyarette yüzde tek başına yanıltır, bu yüzden önce fark yazılır.
function ast_degisim( $simdi, $once, $f ) {
	if ( ! $f['karsilastir'] ) {
		return '<span class="ast-sonuk">—</span>';
	}
	$fark = $simdi - $once;
	if ( 0 === $fark ) {
		return '<span class="ast-sonuk">= aynı</span>';
	}
	$yuzde = $once ? ' (%' . ast_rakam( abs( $fark ) * 100 / $once ) . ')' : '';
	return sprintf(
		'<span class="%s">%s %s%s</span>',
		$fark > 0 ? 'ast-artis' : 'ast-azalis',
		$fark > 0 ? '▲' : '▼',
		esc_html( ast_rakam( abs( $fark ) ) ),
		esc_html( $yuzde )
	);
}

function ast_baslik( $yol, $yazi_id ) {
	$baslik = $yazi_id ? wp_strip_all_tags( get_the_title( $yazi_id ) ) : '';
	if ( '' !== $baslik ) {
		return html_entity_decode( $baslik, ENT_QUOTES, 'UTF-8' );
	}
	$ana = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
	return trim( $yol, '/' ) === trim( $ana, '/' ) ? 'Ana sayfa' : $yol;
}

// Alt klasördeki kurulumlarda klasör adı $yol içinde zaten vardır.
function ast_tam_adres( $yol ) {
	$p    = wp_parse_url( home_url() );
	$kok  = $p['scheme'] . '://' . $p['host'] . ( isset( $p['port'] ) ? ':' . $p['port'] : '' );
	$bol  = explode( '?', $yol, 2 );
	$adres = implode( '/', array_map( 'rawurlencode', explode( '/', $bol[0] ) ) );
	return $kok . $adres . ( isset( $bol[1] ) ? '?' . $bol[1] : '' );
}

function ast_gun_adi( $gun, $bicim = 'j F Y' ) {
	return wp_date( $bicim, ast_tarih( $gun )->getTimestamp() );
}

// ═══════════════════════════════════════════════════════════
// Ekran
// ═══════════════════════════════════════════════════════════
function ast_panel() {
	if ( ! current_user_can( ast_yetki() ) ) {
		return;
	}
	global $wpdb;

	$f         = ast_filtre();
	$kaynaklar = ast_kaynaklar();
	$gosterilen = $f['kaynak'] ? array( $f['kaynak'] => $kaynaklar[ $f['kaynak'] ] ) : $kaynaklar;
	$gunluk    = ast_gunluk( $f );
	$ozet      = ast_ozet( ast_kosul( $f['bas'], $f['bit'], $f['kaynak'], $f['sayfa'] ) );
	$onceki    = $f['karsilastir'] ? ast_ozet( ast_kosul( $f['onc_bas'], $f['onc_bit'], $f['kaynak'], $f['sayfa'] ) ) : array( 'ziyaret' => 0 );
	$liste     = ast_ilk_sayfalar( $f );
	list( $yazilar, $yazi_ziyaret ) = ast_son_eklenenler( $f );

	$toplamlar = array();
	foreach ( $gosterilen as $no => $k ) {
		$toplamlar[ $no ] = array_sum( array_column( $gunluk, $no ) );
	}

	$secili = '';
	if ( $f['sayfa'] ) {
		$s      = $wpdb->get_row( $wpdb->prepare( 'SELECT yol, yazi_id FROM ' . ast_tablo() . ' WHERE yol_ozet = %s ORDER BY gun DESC LIMIT 1', $f['sayfa'] ) ); // phpcs:ignore WordPress.DB
		$secili = $s ? ast_baslik( $s->yol, (int) $s->yazi_id ) : 'Kayıt bulunamadı';
	}

	$araliklar = array( 'bugun' => 'Bugün', 'dun' => 'Dün', '7' => 'Son 7 gün', '30' => 'Son 30 gün', '90' => 'Son 90 gün' );
	$donem     = 1 === $f['gun'] ? ast_gun_adi( $f['bas'] ) : ast_gun_adi( $f['bas'] ) . ' – ' . ast_gun_adi( $f['bit'] );
	?>
	<div class="wrap ast">
		<h1>Açılış Sayfaları</h1>
		<p class="ast-aciklama">
			Ziyaretçinin siteye ilk girdiği sayfalar. <strong><?php echo esc_html( $donem ); ?></strong>
			<?php if ( $f['karsilastir'] ) : ?>
				· Önceki dönem: <?php echo esc_html( ast_gun_adi( $f['onc_bas'] ) . ( $f['gun'] > 1 ? ' – ' . ast_gun_adi( $f['onc_bit'] ) : '' ) ); ?>
				<?php echo $f['bugunlu'] ? '· Bugün henüz bitmediği için karşılaştırma eksik kalır.' : ''; ?>
			<?php else : ?>
				· Karşılaştırma için yeterli geçmiş yok (kayıt başlangıcı: <?php echo esc_html( ast_gun_adi( (string) get_option( 'ast_baslangic', wp_date( 'Y-m-d' ) ) ) ); ?>).
			<?php endif; ?>
		</p>

		<div class="ast-filtreler">
			<nav class="ast-dugmeler" aria-label="Tarih aralığı">
				<?php foreach ( $araliklar as $deger => $ad ) : ?>
					<a class="button <?php echo (string) $deger === $f['aralik'] ? 'button-primary' : ''; ?>" <?php echo (string) $deger === $f['aralik'] ? 'aria-current="true"' : ''; ?> href="<?php echo esc_url( ast_link( $f, array( 'aralik' => $deger, 'bas' => '', 'bit' => '' ) ) ); ?>"><?php echo esc_html( $ad ); ?></a>
				<?php endforeach; ?>
			</nav>
			<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="ast-ozel">
				<input type="hidden" name="page" value="ast-panel">
				<input type="hidden" name="aralik" value="ozel">
				<?php if ( $f['kaynak'] ) : ?>
					<input type="hidden" name="kaynak" value="<?php echo esc_attr( $f['kaynak'] ); ?>">
				<?php endif; ?>
				<?php if ( $f['sayfa'] ) : ?>
					<input type="hidden" name="sayfa" value="<?php echo esc_attr( $f['sayfa'] ); ?>">
				<?php endif; ?>
				<label>Başlangıç <input type="date" name="bas" required value="<?php echo esc_attr( $f['bas'] ); ?>" max="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>"></label>
				<label>Bitiş <input type="date" name="bit" required value="<?php echo esc_attr( $f['bit'] ); ?>" max="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>"></label>
				<button class="button <?php echo 'ozel' === $f['aralik'] ? 'button-primary' : ''; ?>">Uygula</button>
			</form>
			<nav class="ast-dugmeler" aria-label="Ziyaret kaynağı">
				<a class="button <?php echo $f['kaynak'] ? '' : 'button-primary'; ?>" href="<?php echo esc_url( ast_link( $f, array( 'kaynak' => 0 ) ) ); ?>">Tüm kaynaklar</a>
				<?php foreach ( $kaynaklar as $no => $k ) : ?>
					<a class="button <?php echo $no === $f['kaynak'] ? 'button-primary' : ''; ?>" href="<?php echo esc_url( ast_link( $f, array( 'kaynak' => $no ) ) ); ?>"><?php echo esc_html( $k['ad'] ); ?></a>
				<?php endforeach; ?>
			</nav>
		</div>

		<?php if ( $f['sayfa'] ) : ?>
			<div class="ast-secili">
				<span>Seçili sayfa: <strong><?php echo esc_html( $secili ); ?></strong></span>
				<a class="button" href="<?php echo esc_url( ast_link( $f, array( 'sayfa' => '' ) ) ); ?>">Tüm sayfalara dön</a>
			</div>
		<?php endif; ?>

		<div class="ast-kutular">
			<div class="ast-kutu">
				<span class="ast-etiket">Ziyaret</span>
				<strong><?php echo esc_html( ast_rakam( $ozet['ziyaret'] ) ); ?></strong>
				<span class="ast-alt"><?php echo ast_degisim( $ozet['ziyaret'], $onceki['ziyaret'], $f ); // phpcs:ignore WordPress.Security ?></span>
			</div>
			<?php foreach ( $gosterilen as $no => $k ) : ?>
				<div class="ast-kutu">
					<span class="ast-etiket"><i style="background:<?php echo esc_attr( $k['renk'] ); ?>"></i><?php echo esc_html( $k['ad'] ); ?></span>
					<strong><?php echo esc_html( ast_rakam( $toplamlar[ $no ] ) ); ?></strong>
					<span class="ast-alt"><?php echo $ozet['ziyaret'] ? 'Payı %' . esc_html( round( 100 * $toplamlar[ $no ] / $ozet['ziyaret'] ) ) : '—'; ?></span>
				</div>
			<?php endforeach; ?>
			<div class="ast-kutu">
				<span class="ast-etiket">Ortalama süre</span>
				<strong><?php echo esc_html( ast_sure_yaz( $ozet['sure'], $ozet['ziyaret'] ) ); ?></strong>
				<span class="ast-alt">Ziyaret başına</span>
			</div>
			<div class="ast-kutu">
				<span class="ast-etiket">Sayfa / ziyaret</span>
				<strong><?php echo esc_html( ast_derinlik( $ozet ) ); ?></strong>
				<span class="ast-alt">Tek sayfada kalan <?php echo esc_html( ast_tek_sayfa( $ozet ) ); ?></span>
			</div>
		</div>

		<section class="ast-kart">
			<h2><?php echo 1 === $f['gun'] ? 'Kaynaklara göre ziyaretler' : 'Günlük ziyaretler'; ?><?php echo $f['sayfa'] ? ': ' . esc_html( $secili ) : ''; ?></h2>
			<?php if ( ! $ozet['ziyaret'] ) : ?>
				<p class="ast-bos">Bu seçim için henüz ziyaret kaydı yok.</p>
			<?php elseif ( 1 === $f['gun'] ) : ?>
				<?php $en_cok = max( 1, max( $toplamlar ) ); ?>
				<div class="ast-cubuklar">
					<?php foreach ( $gosterilen as $no => $k ) : ?>
						<span><?php echo esc_html( $k['ad'] ); ?></span>
						<div><i style="width:<?php echo esc_attr( round( 100 * $toplamlar[ $no ] / $en_cok, 2 ) ); ?>%;background:<?php echo esc_attr( $k['renk'] ); ?>"></i><b><?php echo esc_html( ast_rakam( $toplamlar[ $no ] ) ); ?></b></div>
					<?php endforeach; ?>
				</div>
			<?php else : ?>
				<?php
				$seriler = array();
				foreach ( $gosterilen as $no => $k ) {
					$seriler[] = array( 'ad' => $k['ad'], 'renk' => $k['renk'], 'veri' => array_column( $gunluk, $no ) );
				}
				$etiketler = array();
				foreach ( array_keys( $gunluk ) as $gun ) {
					$etiketler[] = array( ast_gun_adi( $gun, 'j M' ), ast_gun_adi( $gun, 'j F Y, l' ) );
				}
				if ( count( $gosterilen ) > 1 ) :
					?>
					<ul class="ast-lejant">
						<?php foreach ( $gosterilen as $k ) : ?>
							<li><i style="background:<?php echo esc_attr( $k['renk'] ); ?>"></i><?php echo esc_html( $k['ad'] ); ?></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
				<div id="ast-grafik" data-veri="<?php echo esc_attr( wp_json_encode( array( 'gunler' => $etiketler, 'seriler' => $seriler ) ) ); ?>"></div>
			<?php endif; ?>
		</section>

		<section class="ast-kart">
			<h2>En çok giriş alan ilk 30 sayfa<?php echo $f['kaynak'] ? ': ' . esc_html( $kaynaklar[ $f['kaynak'] ]['ad'] ) : ''; ?></h2>
			<p class="ast-aciklama">Günlük grafiğini görmek için sayfanın adına tıkla.</p>
			<?php if ( ! $liste ) : ?>
				<p class="ast-bos">Henüz kayıt yok. Denemek için siteyi gizli pencerede aç, çünkü giriş yapmış yönetici ve editörler sayılmaz.</p>
			<?php else : ?>
				<div class="ast-kaydir" tabindex="0" role="region" aria-label="İlk 30 sayfa tablosu">
					<table class="widefat striped ast-tablo">
						<thead>
							<tr>
								<th scope="col" class="ast-sol">#</th>
								<th scope="col" class="ast-sol">Sayfa</th>
								<th scope="col">Ziyaret</th>
								<?php foreach ( $gosterilen as $k ) : ?>
									<th scope="col"><i style="background:<?php echo esc_attr( $k['renk'] ); ?>"></i><?php echo esc_html( $k['ad'] ); ?></th>
								<?php endforeach; ?>
								<th scope="col">Ort. süre</th>
								<th scope="col">Sayfa / ziyaret</th>
								<th scope="col">Tek sayfada kalan</th>
								<th scope="col">Önceki döneme göre</th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $liste as $sira => $s ) : ?>
								<?php
								$yazi = (int) $s['yazi_id'] ? get_post( (int) $s['yazi_id'] ) : null;
								$yeni = $yazi && 'publish' === $yazi->post_status && get_post_timestamp( $yazi ) > time() - 30 * DAY_IN_SECONDS;
								?>
								<tr class="<?php echo $s['yol_ozet'] === $f['sayfa'] ? 'ast-aktif' : ''; ?>">
									<td class="ast-sol"><?php echo (int) $sira + 1; ?></td>
									<td class="ast-sol ast-sayfa">
										<a href="<?php echo esc_url( ast_link( $f, array( 'sayfa' => $s['yol_ozet'] ) ) ); ?>"><?php echo esc_html( ast_baslik( $s['yol'], (int) $s['yazi_id'] ) ); ?></a>
										<?php echo $yeni ? '<span class="ast-yeni">Yeni</span>' : ''; ?>
										<a class="ast-yol" href="<?php echo esc_url( ast_tam_adres( $s['yol'] ) ); ?>" target="_blank" rel="noopener"><?php echo esc_html( ast_baslik( $s['yol'], (int) $s['yazi_id'] ) === $s['yol'] ? 'Sayfayı aç' : $s['yol'] ); ?> ↗</a>
									</td>
									<td><strong><?php echo esc_html( ast_rakam( (int) $s['ziyaret'] ) ); ?></strong></td>
									<?php foreach ( $gosterilen as $no => $k ) : ?>
										<td><?php echo esc_html( ast_rakam( (int) $s[ 'k' . $no ] ) ); ?></td>
									<?php endforeach; ?>
									<td><?php echo esc_html( ast_sure_yaz( (int) $s['sure'], (int) $s['ziyaret'] ) ); ?></td>
									<td><?php echo esc_html( ast_derinlik( $s ) ); ?></td>
									<td><?php echo esc_html( ast_tek_sayfa( $s ) ); ?></td>
									<td><?php echo ast_degisim( (int) $s['ziyaret'], $s['onceki'], $f ); // phpcs:ignore WordPress.Security ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
		</section>

		<div class="ast-ikili">
			<section class="ast-kart">
				<h2>Gün gün ziyaretler<?php echo $f['sayfa'] ? ': ' . esc_html( $secili ) : ''; ?></h2>
				<div class="ast-kaydir ast-uzun" tabindex="0" role="region" aria-label="Günlük ziyaret tablosu">
					<table class="widefat striped ast-tablo">
						<thead>
							<tr>
								<th scope="col" class="ast-sol">Gün</th>
								<th scope="col">Ziyaret</th>
								<?php foreach ( $gosterilen as $k ) : ?>
									<th scope="col"><?php echo esc_html( $k['ad'] ); ?></th>
								<?php endforeach; ?>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( array_reverse( $gunluk, true ) as $gun => $degerler ) : ?>
								<tr>
									<td class="ast-sol"><?php echo esc_html( ast_gun_adi( $gun, 'j F Y, D' ) ); ?></td>
									<td><strong><?php echo esc_html( ast_rakam( array_sum( $degerler ) ) ); ?></strong></td>
									<?php foreach ( $gosterilen as $no => $k ) : ?>
										<td><?php echo esc_html( ast_rakam( $degerler[ $no ] ) ); ?></td>
									<?php endforeach; ?>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			</section>

			<section class="ast-kart">
				<h2>Son eklenen sayfa ve yazılar</h2>
				<p class="ast-aciklama">Yayınlanan son 10 içerik otomatik gelir. Sayılar seçili tarih ve kaynağa göredir.</p>
				<div class="ast-kaydir" tabindex="0" role="region" aria-label="Son eklenen içerikler tablosu">
					<table class="widefat striped ast-tablo">
						<thead><tr><th scope="col" class="ast-sol">İçerik</th><th scope="col">Yayın tarihi</th><th scope="col">Giriş</th></tr></thead>
						<tbody>
							<?php foreach ( $yazilar as $yazi ) : ?>
								<?php $z = isset( $yazi_ziyaret[ $yazi->ID ] ) ? $yazi_ziyaret[ $yazi->ID ] : null; ?>
								<tr>
									<td class="ast-sol ast-sayfa">
										<a href="<?php echo esc_url( $z ? ast_link( $f, array( 'sayfa' => $z->ozet ) ) : get_permalink( $yazi ) ); ?>" <?php echo $z ? '' : 'target="_blank" rel="noopener"'; ?>><?php echo esc_html( ast_baslik( (string) wp_parse_url( get_permalink( $yazi ), PHP_URL_PATH ), $yazi->ID ) ); ?></a>
									</td>
									<td><?php echo esc_html( get_the_date( 'j M Y', $yazi ) ); ?></td>
									<td><?php echo $z ? '<strong>' . esc_html( ast_rakam( (int) $z->ziyaret ) ) . '</strong>' : '<span class="ast-sonuk">Henüz yok</span>'; ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			</section>
		</div>

		<details class="ast-kart ast-notlar">
			<summary>Rakamlar nasıl okunur?</summary>
			<ul>
				<li><strong>Ziyaret:</strong> Siteye giriş sayısıdır, tekil kişi sayısı değildir. 30 dakikadan uzun aradan sonra siteye dışarıdan dönen biri yeni ziyaret sayılır. Google'dan yeniden gelmek de yeni ziyarettir. Site içi tıklama yeni ziyaret başlatmaz.</li>
				<li><strong>Google organik:</strong> Google aramasından ve Google uygulamasından gelenler. Aranan kelimeyi Google iletmez, Search Console'dan bakılır.</li>
				<li><strong>Google Ads:</strong> Adresinde Google reklam etiketi (gclid, gbraid, wbraid, gad_source) veya Google reklamı olduğunu belirten UTM bulunanlar. Etiket silinmişse ziyaret organik görünebilir.</li>
				<li><strong>Doğrudan:</strong> Adresi yazanlar ve nereden geldiği görünmeyenler. Bazı WhatsApp ve uygulama tıklamaları da buraya düşer.</li>
				<li><strong>Diğer:</strong> Sosyal medya, başka siteler, diğer arama motorları ve yapay zekâ araçları.</li>
				<li><strong>Süre:</strong> Ziyaret boyunca sekmenin ekranda açık kaldığı süredir. Ziyaret başına en fazla 30 dakika sayılır.</li>
				<li><strong>Sayılmayanlar:</strong> Bilinen botlar, giriş yapmış yazar, editör ve yöneticiler, 404 ve site içi arama sayfaları.</li>
				<li><strong>Saklama:</strong> Kayıtlar <?php echo (int) AST_SAKLAMA_AY; ?> ay tutulur, daha eskiler otomatik silinir.</li>
			</ul>
		</details>
	</div>
	<?php
}
