<?php
/**
 * Plugin Name:       Anahtar Kelime Yoğunluğu
 * Description:       Makale metnindeki tek kelime ile 2, 3 ve 4 kelimelik öbeklerin adet ve yüzde dağılımını gösterir: düzenleme ekranında yazarken canlı (yayınlamadan), Araçlar > Anahtar Kelime Yoğunluğu sayfasında ise ana sayfa gibi temadan gelen sayfalar ve başka sitelerin sayfaları dahil yayındaki her sayfa için. İsteğe bağlı Türkçe kök birleştirme (işyerinde, işyerlerinde → işyeri). Klasik editör ve blok editörüyle çalışır.
 * Version:           1.5.0
 * Requires at least: 5.0
 * Requires PHP:      7.0
 * Author:            Oğuz Öztürk
 * License:           GPL-2.0-or-later
 * Text Domain:       anahtar-kelime-yogunlugu
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'AKY_SURUM', '1.5.0' );

/* Kutunun gösterileceği içerik türleri: yönetim ekranı olan ve içerik
   editörü kullanan tüm türler (yazı, sayfa ve varsa özel türler). */
function aky_icerik_turleri() {
    $haric  = array( 'attachment', 'wp_block', 'wp_template', 'wp_template_part', 'wp_navigation' );
    $turler = array();
    foreach ( get_post_types( array( 'show_ui' => true ), 'names' ) as $tur ) {
        if ( post_type_supports( $tur, 'editor' ) && ! in_array( $tur, $haric, true ) ) {
            $turler[] = $tur;
        }
    }
    return apply_filters( 'aky_icerik_turleri', $turler );
}

/* Araçlar sayfasında bir adresi analiz eden bağlantı. */
function aky_analiz_baglantisi( $url ) {
    return admin_url( 'tools.php?page=aky-analiz&url=' . rawurlencode( $url ) );
}

// ═══════════════════════════════════════════════════════════
// 1. Düzenleme ekranı: editördeki metni canlı sayan kutu
// ═══════════════════════════════════════════════════════════
function aky_kutu_ekle() {
    add_meta_box(
        'aky_kutu',
        'Anahtar Kelime Yoğunluğu',
        'aky_kutu_html',
        aky_icerik_turleri(),
        'normal',
        'high'
    );
}
add_action( 'add_meta_boxes', 'aky_kutu_ekle' );

/* Kutunun içi aky.js tarafından doldurulur; sayım tamamen tarayıcıda,
   editördeki güncel metin üzerinden yapılır (kaydetmek gerekmez). */
function aky_kutu_html( $post ) {
    $yayinda = $post->post_status === 'publish';
    $link    = $yayinda ? aky_analiz_baglantisi( get_permalink( $post ) ) : '';

    echo '<p id="aky-bos-not" class="aky-not" hidden>Editör boş. Bu sayfanın metni temadan (şablondan) geliyorsa ';
    echo $yayinda
        ? '<a href="' . esc_url( $link ) . '">yayındaki hâlini analiz edin →</a>'
        : 'yayınladıktan sonra Araçlar &gt; Anahtar Kelime Yoğunluğu sayfasından analiz edebilirsiniz.';
    echo '</p>';
    echo '<div id="aky-uygulama"><p class="aky-bilgi">Hesaplanıyor…</p></div>';
    if ( $yayinda ) {
        echo '<p class="aky-alt-baglanti"><a href="' . esc_url( $link ) . '">Bu sayfanın yayındaki hâlini analiz et →</a></p>';
    }
    echo '<noscript><p>Bu kutunun çalışması için tarayıcıda JavaScript açık olmalıdır.</p></noscript>';
}

// ═══════════════════════════════════════════════════════════
// 2. Araçlar > Anahtar Kelime Yoğunluğu: yayındaki sayfayı analiz
// ═══════════════════════════════════════════════════════════
function aky_menu_ekle() {
    add_management_page( 'Anahtar Kelime Yoğunluğu', 'Anahtar Kelime Yoğunluğu', 'edit_posts', 'aky-analiz', 'aky_analiz_sayfasi' );
}
add_action( 'admin_menu', 'aky_menu_ekle' );

/* Açılır listedeki sayfalar: ana sayfa, sayfalar (hiyerarşik), yazılar ve
   varsa diğer içerik türleri — yalnızca yayındakiler. */
function aky_secenekler_html() {
    $html  = '<option value="">— Sayfa seçin —</option>';
    $html .= '<optgroup label="Genel"><option value="' . esc_attr( home_url( '/' ) ) . '">Ana sayfa</option>';
    $blog  = (int) get_option( 'page_for_posts' );
    if ( $blog ) {
        $html .= '<option value="' . esc_attr( get_permalink( $blog ) ) . '">' . esc_html( get_the_title( $blog ) ) . ' (yazılar sayfası)</option>';
    }
    $html .= '</optgroup>';

    foreach ( aky_icerik_turleri() as $tur ) {
        $nesne = get_post_type_object( $tur );
        if ( ! $nesne || ! $nesne->public ) {
            continue;
        }
        $ogeler = $tur === 'page'
            ? get_pages( array( 'post_status' => 'publish', 'sort_column' => 'menu_order,post_title' ) )
            : get_posts( array( 'post_type' => $tur, 'post_status' => 'publish', 'posts_per_page' => 500, 'orderby' => 'date', 'order' => 'DESC', 'no_found_rows' => true ) );
        if ( ! $ogeler ) {
            continue;
        }
        $html .= '<optgroup label="' . esc_attr( $nesne->labels->name ) . '">';
        foreach ( $ogeler as $p ) {
            $girinti = $tur === 'page' ? str_repeat( '— ', count( get_post_ancestors( $p ) ) ) : '';
            $baslik  = trim( wp_strip_all_tags( get_the_title( $p ) ) );
            $html   .= '<option value="' . esc_attr( get_permalink( $p ) ) . '">' . esc_html( $girinti . ( $baslik !== '' ? $baslik : '(başlıksız #' . $p->ID . ')' ) ) . '</option>';
        }
        $html .= '</optgroup>';
    }
    return $html;
}

function aky_analiz_sayfasi() {
    if ( ! current_user_can( 'edit_posts' ) ) {
        return;
    }
    $url = isset( $_GET['url'] ) ? esc_url( wp_unslash( $_GET['url'] ) ) : '';
    ?>
    <div class="wrap aky-analiz">
        <h1>Anahtar Kelime Yoğunluğu</h1>
        <p>Yayındaki bir sayfayı ziyaretçinin gördüğü hâliyle sayar; ana sayfa gibi metni temadan (şablondan) gelen sayfalar da dahildir. <strong>Başka bir sitenin sayfa adresini de yazabilirsiniz</strong> (ör. rakip sayfa). Menü, üst bant, breadcrumb, içindekiler kutusu, tarih/yazar satırı, sidebar ve footer gibi ortak alanlar sayılmaz. Makale yazarken canlı sayım için düzenleme ekranındaki kutuyu kullanın.</p>
        <form id="aky-analiz-form" class="aky-form">
            <p>
                <label for="aky-secim"><strong>Sayfa:</strong></label>
                <select id="aky-secim"><?php echo aky_secenekler_html(); // her değer esc_attr/esc_html ile kaçırıldı ?></select>
            </p>
            <p>
                <label for="aky-adres"><strong>veya adres:</strong></label>
                <input type="url" id="aky-adres" class="regular-text" placeholder="https://… (bu site veya başka bir site)" value="<?php echo esc_attr( $url ); ?>">
                <button type="submit" class="button button-primary">Analiz et</button>
            </p>
            <details class="aky-gelismis">
                <summary>Gelişmiş: sayılacak alanı elle belirt</summary>
                <p>
                    <input type="text" id="aky-alan" class="regular-text" placeholder="ör. .entry-content veya main">
                    <span class="description">Boş bırakılırsa otomatik bulunur. Bazı temalarda menü veya footer metni karışırsa sayfanın ana içerik kapsayıcısının CSS seçicisini yazın.</span>
                </p>
            </details>
        </form>
        <p id="aky-durum" class="aky-durum"></p>
        <details id="aky-metin-kutu" class="aky-metin-kutu" hidden>
            <summary>Sayılan metni göster</summary>
            <textarea id="aky-metin" readonly rows="12"></textarea>
        </details>
        <div id="aky-analiz-sonuc"></div>
    </div>
    <?php
}

/* Yalnızca bu sitenin adresleri (www farkı yok sayılır). */
function aky_site_adresi_mi( $url ) {
    $a = wp_parse_url( $url );
    $s = wp_parse_url( home_url() );
    if ( empty( $a['host'] ) || empty( $s['host'] ) || ! in_array( isset( $a['scheme'] ) ? $a['scheme'] : '', array( 'http', 'https' ), true ) ) {
        return false;
    }
    $temiz = function ( $h ) { return strtolower( preg_replace( '/^www\./i', '', $h ) ); };
    return $temiz( $a['host'] ) === $temiz( $s['host'] );
}

/* Gelen HTML'i UTF-8'e çevirir (ör. windows-1254 / iso-8859-9 Türkçe siteler). */
function aky_utf8( $govde, $icerik_turu ) {
    $karakter = '';
    if ( preg_match( '/charset=["\']?([\w-]+)/i', (string) $icerik_turu, $m ) ) {
        $karakter = $m[1];
    } elseif ( preg_match( '/<meta[^>]+charset=["\']?([\w-]+)/i', substr( $govde, 0, 4096 ), $m ) ) {
        $karakter = $m[1];
    }
    if ( $karakter && strcasecmp( $karakter, 'utf-8' ) !== 0 && function_exists( 'mb_convert_encoding' ) ) {
        $cevrilen = @mb_convert_encoding( $govde, 'UTF-8', $karakter );
        if ( is_string( $cevrilen ) && $cevrilen !== '' ) {
            return $cevrilen;
        }
    }
    return wp_check_invalid_utf8( $govde, true );
}

/* Sayfayı sunucu üzerinden getirir: başka sitelerin sayfaları (tarayıcı
   güvenlik gereği onları doğrudan okuyamaz) ve tarayıcının alamadığı kendi
   sayfalarımız. Başka siteler için wp_safe_remote_get kullanılır: yalnızca
   http/https, yerel ağ/sunucunun kendisi (127.0.0.1, 192.168.x.x…) gibi
   adreslere istek atılamaz; yönlendirmeler de aynı denetimden geçer. */
function aky_sayfa_getir_ajax() {
    check_ajax_referer( 'aky_analiz', 'nonce' );
    if ( ! current_user_can( 'edit_posts' ) ) {
        wp_send_json_error( 'Bu işlem için yetkiniz yok.', 403 );
    }
    $url   = isset( $_POST['url'] ) ? esc_url_raw( trim( wp_unslash( $_POST['url'] ) ), array( 'http', 'https' ) ) : '';
    $parca = wp_parse_url( $url );
    if ( ! $url || empty( $parca['host'] ) ) {
        wp_send_json_error( 'Geçerli bir http/https adresi yazın.' );
    }

    $istek = array(
        'timeout'             => 20,
        'redirection'         => 3,
        'limit_response_size' => 3 * MB_IN_BYTES,
        'user-agent'          => 'Mozilla/5.0 (compatible; AnahtarKelimeYogunlugu/' . AKY_SURUM . '; +' . home_url( '/' ) . ')',
        'headers'             => array( 'Accept' => 'text/html,application/xhtml+xml', 'Accept-Language' => 'tr-TR,tr;q=0.9,en;q=0.5' ),
    );
    $kendi = aky_site_adresi_mi( $url );
    if ( ! $kendi && ! wp_http_validate_url( $url ) ) {
        wp_send_json_error( 'Bu adrese istek gönderilemez (yerel/iç ağ adresi, izin verilmeyen port veya geçersiz adres).' );
    }
    $yanit = $kendi ? wp_remote_get( $url, $istek ) : wp_safe_remote_get( $url, $istek );

    if ( is_wp_error( $yanit ) ) {
        wp_send_json_error( 'Sayfa alınamadı: ' . $yanit->get_error_message() );
    }
    $kod = (int) wp_remote_retrieve_response_code( $yanit );
    if ( $kod !== 200 ) {
        wp_send_json_error( 'Sayfa açılamadı (HTTP ' . $kod . ').' . ( in_array( $kod, array( 401, 403, 429, 503 ), true ) ? ' Site, sunuculardan gelen istekleri engelliyor olabilir.' : '' ) );
    }
    $tur = (string) wp_remote_retrieve_header( $yanit, 'content-type' );
    if ( $tur && stripos( $tur, 'html' ) === false ) {
        wp_send_json_error( 'Bu adres bir HTML sayfası değil (' . esc_html( strtok( $tur, ';' ) ) . ').' );
    }
    wp_send_json_success( array( 'html' => aky_utf8( wp_remote_retrieve_body( $yanit ), $tur ) ) );
}
add_action( 'wp_ajax_aky_sayfa_getir', 'aky_sayfa_getir_ajax' );

// Yazı/sayfa listelerinde "Yoğunluk" bağlantısı (yalnızca yayındakiler)
function aky_satir_baglantisi( $eylemler, $post ) {
    if ( $post->post_status === 'publish' && in_array( $post->post_type, aky_icerik_turleri(), true ) && current_user_can( 'edit_posts' ) ) {
        $eylemler['aky'] = '<a href="' . esc_url( aky_analiz_baglantisi( get_permalink( $post ) ) ) . '">Yoğunluk</a>';
    }
    return $eylemler;
}
add_filter( 'post_row_actions', 'aky_satir_baglantisi', 10, 2 );
add_filter( 'page_row_actions', 'aky_satir_baglantisi', 10, 2 );

// ═══════════════════════════════════════════════════════════
// 3. Dosyalar
// ═══════════════════════════════════════════════════════════
/* Ortak dosyalar: tablolar + sayım (aky.js), Türkçe kök gruplama (aky-kok.js). */
function aky_ortak_dosyalar() {
    wp_enqueue_style( 'aky', plugins_url( 'assets/aky.css', __FILE__ ), array(), AKY_SURUM );
    wp_enqueue_script( 'aky-kok', plugins_url( 'assets/aky-kok.js', __FILE__ ), array(), AKY_SURUM, true );
    wp_enqueue_script( 'aky', plugins_url( 'assets/aky.js', __FILE__ ), array( 'aky-kok' ), AKY_SURUM, true );
}

function aky_dosyalari_yukle( $hook ) {
    if ( $hook === 'tools_page_aky-analiz' ) {
        aky_ortak_dosyalar();
        wp_enqueue_script( 'aky-analiz', plugins_url( 'assets/aky-analiz.js', __FILE__ ), array( 'aky' ), AKY_SURUM, true );
        wp_localize_script( 'aky-analiz', 'AKY_ANALIZ', array(
            'ajax'  => admin_url( 'admin-ajax.php' ),
            'nonce' => wp_create_nonce( 'aky_analiz' ),
            'site'  => home_url( '/' ),
        ) );
        return;
    }
    if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
        return;
    }
    $ekran = get_current_screen();
    if ( ! $ekran || ! in_array( $ekran->post_type, aky_icerik_turleri(), true ) ) {
        return;
    }
    aky_ortak_dosyalar();
}
add_action( 'admin_enqueue_scripts', 'aky_dosyalari_yukle' );
