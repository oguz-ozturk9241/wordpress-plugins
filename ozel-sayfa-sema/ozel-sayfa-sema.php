<?php
/**
 * Plugin Name: Özel Sayfa Şema Ekleyici
 * Description: Her yazı ve sayfaya özel Meta Açıklama ve JSON-LD Schema kodu eklemenizi sağlar.
 * Version: 1.2
 * Author: Oğuz Öztürk
 * License: GPL-2.0-or-later
 * Text Domain: ozel-sayfa-sema
 */

// Güvenlik: Dosyaya doğrudan erişimi engelle
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// ═══════════════════════════════════════════════════════════
// 0. Bilinen bir SEO eklentisi (Yoast/Rank Math/AIOSEO) aktifse
//    onunla çift <meta name="description"> oluşmasını önlemek
//    için kullanılan yardımcı fonksiyon.
// ═══════════════════════════════════════════════════════════
function oss_bilinen_seo_eklentisi_aktif_mi() {
    return defined( 'WPSEO_VERSION' )                 // Yoast SEO
        || class_exists( 'RankMath' )                 // Rank Math
        || defined( 'AIOSEO_VERSION' )                // All in One SEO (yeni)
        || class_exists( 'All_in_One_SEO_Pack' );      // All in One SEO (eski)
}

// ═══════════════════════════════════════════════════════════
// 1. Yazı ve Sayfa düzenleme ekranına kutuları ekleyelim
//    (Meta Açıklama kutusu, Schema kutusunun HEMEN ÜSTÜNDE görünsün
//    diye önce o kaydediliyor.)
// ═══════════════════════════════════════════════════════════
function oss_schema_metabox_ekle() {
    add_meta_box(
        'oss_meta_aciklama_alani',
        '📝 Meta Açıklama (Google Arama Sonucu)',
        'oss_meta_aciklama_metabox_arayuz',
        array('post', 'page'),
        'normal',
        'high'
    );
    add_meta_box(
        'oss_ozel_schema_alani',
        'Bu Sayfaya Özel Schema (JSON-LD)',
        'oss_schema_metabox_arayuz',
        array('post', 'page'),
        'normal',
        'high'
    );
}
add_action('add_meta_boxes', 'oss_schema_metabox_ekle');

// ── Meta Açıklama kutusunun arayüzü ──
function oss_meta_aciklama_metabox_arayuz($post) {
    wp_nonce_field('oss_meta_aciklama_kaydet_aksiyonu', 'oss_meta_aciklama_nonce');

    $deger = get_post_meta($post->ID, '_oss_meta_description', true);
    echo '<p>Google arama sonuçlarında bu yazı/sayfa için gösterilecek kısa açıklama (150-160 karakter önerilir):</p>';
    echo '<textarea name="oss_meta_aciklama_data" rows="3" maxlength="170" style="width:100%;" placeholder="Örn: Bu sayfanın içeriğini 150-160 karakterde özetleyin...">' . esc_textarea($deger) . '</textarea>';
    if ( oss_bilinen_seo_eklentisi_aktif_mi() ) {
        echo '<p style="color:#a94442;">Not: Sitede aktif bir SEO eklentisi (Yoast/Rank Math/AIOSEO) tespit edildi. Çift meta açıklama oluşmaması için bu alan sayfa kaynağına basılmıyor; Google\'a giden açıklamayı o eklentiden yönetin.</p>';
    }
}

// ── Meta Açıklama kutusunun kaydı ──
function oss_meta_aciklama_kaydet($post_id) {
    if (!isset($_POST['oss_meta_aciklama_nonce']) || !wp_verify_nonce($_POST['oss_meta_aciklama_nonce'], 'oss_meta_aciklama_kaydet_aksiyonu')) {
        return;
    }
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
        return;
    }
    if (!current_user_can('edit_post', $post_id)) {
        return;
    }
    if (isset($_POST['oss_meta_aciklama_data'])) {
        $deger = sanitize_textarea_field( wp_unslash( $_POST['oss_meta_aciklama_data'] ) );
        $deger = mb_substr( $deger, 0, 170 );
        update_post_meta($post_id, '_oss_meta_description', $deger);
    }
}
add_action('save_post', 'oss_meta_aciklama_kaydet');

// ── Meta Açıklamayı <head> içine basalım ──
function oss_meta_aciklama_head_bas() {
    if ( oss_bilinen_seo_eklentisi_aktif_mi() ) {
        return; // Çakışmayı önle: başka bir SEO eklentisi zaten kendi açıklamasını basıyor
    }

    $deger = '';

    if ( ! is_singular() ) {
        return; // Arşiv, arama vb. sayfalarda basmıyoruz
    }

    global $post;
    if ( ! $post ) {
        return;
    }

    $deger = get_post_meta($post->ID, '_oss_meta_description', true);
    if ( ! $deger ) {
        $deger = wp_strip_all_tags( get_the_excerpt( $post ) );
    }
    if ( ! $deger ) {
        // Son çare: hiçbir açıklama/özet yoksa (ör. eski yazılarda), en
        // azından başlık + site adını basıyoruz — hiçbir sayfa meta
        // açıklamasız kalmasın diye.
        $deger = get_the_title( $post ) . ' | ' . get_bloginfo( 'name' );
    }

    if ( ! $deger ) {
        return;
    }

    $deger = wp_trim_words( $deger, 35, '…' );
    echo '<meta name="description" content="' . esc_attr( $deger ) . '">' . "\n";
}
add_action('wp_head', 'oss_meta_aciklama_head_bas', 5); // Schema'dan (20) önce basılsın diye 5

// 2. Schema kutusunun içindeki arayüz (DEĞİŞTİRİLMEDİ)
function oss_schema_metabox_arayuz($post) {
    // Güvenlik için nonce alanı
    wp_nonce_field('oss_schema_kaydet_aksiyonu', 'oss_schema_nonce');

    $schema_kodu = get_post_meta($post->ID, '_oss_ozel_schema', true);
    echo '<p>Lütfen <code>&lt;script type="application/ld+json"&gt;</code> etiketleri dahil tüm kodu buraya yapıştırın:</p>';
    echo '<textarea name="oss_schema_data" rows="12" style="width:100%; font-family:monospace; background:#f9f9f9; border:1px solid #ccc;">' . esc_textarea($schema_kodu) . '</textarea>';
}

// 3. Schema verisini kaydedelim (DEĞİŞTİRİLMEDİ — eski veriler bu meta key ile korunuyor)
function oss_schema_kaydet($post_id) {
    // Nonce kontrolü (Güvenlik için)
    if (!isset($_POST['oss_schema_nonce']) || !wp_verify_nonce($_POST['oss_schema_nonce'], 'oss_schema_kaydet_aksiyonu')) {
        return;
    }

    // Otomatik kayıt (autosave) sırasında işlem yapma
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
        return;
    }

    // Yetki kontrolü
    if (!current_user_can('edit_post', $post_id)) {
        return;
    }

    if (isset($_POST['oss_schema_data'])) {
        // Not: Şema kodu HTML/Script içerdiği için kısıtlı temizleme yapıyoruz
        update_post_meta($post_id, '_oss_ozel_schema', $_POST['oss_schema_data']);
    }
}
add_action('save_post', 'oss_schema_kaydet');

// 4. Schema kodunu sayfaya basalım (DEĞİŞTİRİLMEDİ)
function oss_schema_head_bas() {
    if (is_singular()) {
        global $post;
        $schema_kodu = get_post_meta($post->ID, '_oss_ozel_schema', true);
        if (!empty($schema_kodu)) {
            echo "\n\n";
            echo $schema_kodu . "\n";
            echo "\n";
        }
    }
}
add_action('wp_head', 'oss_schema_head_bas', 20); // 20 önceliği ile diğer SEO eklentilerinin altına basar
