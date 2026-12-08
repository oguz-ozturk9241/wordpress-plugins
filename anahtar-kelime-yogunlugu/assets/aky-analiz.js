/**
 * Anahtar Kelime Yoğunluğu — Araçlar > Anahtar Kelime Yoğunluğu sayfası
 *
 * Seçilen sayfayı ziyaretçinin gördüğü hâliyle (oturum bilgisi gönderilmeden)
 * indirir, ana içerik alanını bulur, menü/üst bant/breadcrumb/içindekiler/
 * sidebar/footer gibi ortak alanları ayıklar ve kalan metni sayar. Tarayıcı
 * sayfayı doğrudan alamazsa sunucu üzerinden (admin-ajax) dener.
 */
(function () {
    'use strict';

    var form = document.getElementById('aky-analiz-form');
    if (!form || !window.AKY) {
        return;
    }
    var ayar = window.AKY_ANALIZ || {};
    var secim = document.getElementById('aky-secim');
    var adres = document.getElementById('aky-adres');
    var alan = document.getElementById('aky-alan');
    var durumEl = document.getElementById('aky-durum');
    var metinKutu = document.getElementById('aky-metin-kutu');
    var metin = document.getElementById('aky-metin');
    var sonucKok = document.getElementById('aky-analiz-sonuc');
    var tablolar = null;

    /* Makale gövdesi için bilinen alanlar (öncelik sırasıyla); hiçbiri yoksa
       main, o da yoksa sayfanın tamamı (ortak alanlar ayıklanarak) sayılır. */
    var ICERIK_ALANLARI = [
        '.entry-content', '.article-content', '.post-content', '.page-content',
        '[itemprop="articleBody"]', '.elementor-widget-theme-post-content',
        'main', '[role="main"]', '#main', '#primary', '#content', 'article'
    ];
    var GURULTU = [
        'script', 'style', 'noscript', 'template', 'svg', 'iframe', 'canvas', 'video', 'audio', 'object',
        'nav', 'aside', 'form', 'button', 'select', 'textarea', 'input', 'footer',
        '[role="navigation"]', '[role="banner"]', '[role="contentinfo"]', '[role="complementary"]', '[role="search"]',
        '[hidden]', '[aria-hidden="true"]', '#wpadminbar'
    ].join(',');
    // Sınıf/kimlik adı bu kalıplardan biriyle bitiyorsa ortak alan sayılır
    // (ör. "site-header", "main-navbar", "ez-toc-container", "article-meta").
    var ORTAK_AD = /^(?:[\w]+[-_])*(?:topbar|top-bar|navbar|nav-menu|main-menu|menu|breadcrumbs?|sidebar|widget-area|site-header|masthead|site-footer|footer[-\w]*|copyright[-\w]*|cookie[-\w]*|popup|modal|sharing|share-buttons|social-links|social-share|social-icons|related-posts|comments-area|comments|comment-respond|screen-reader-text|ez-toc[-\w]*|toc|table-of-contents|float-stack|floating[-\w]*|whatsapp[-\w]*|back-to-top|post-meta|entry-meta|article-meta|byline|article-tags|post-tags|tags-links|tag-pill|pagination|nav-links|author-box|post-navigation|edit-link|post-edit-link|editsection|jump-link|navbox|catlinks|printfooter)$/i;

    function ortakMi(el) {
        if (el.id && ORTAK_AD.test(el.id)) {
            return true;
        }
        var siniflar = (el.getAttribute('class') || '').split(/\s+/);
        for (var i = 0; i < siniflar.length; i++) {
            if (siniflar[i] && ORTAK_AD.test(siniflar[i])) {
                return true;
            }
        }
        return /display\s*:\s*none/i.test(el.getAttribute('style') || '');
    }

    function tanim(el) {
        var s = el.tagName.toLowerCase();
        if (el.id) { s += '#' + el.id; }
        var c = (el.getAttribute('class') || '').trim().split(/\s+/)[0];
        if (c) { s += '.' + c; }
        return s;
    }

    /* İndirilen HTML'den sayılacak içeriği çıkarır: { html, alan } */
    function icerikCikar(html, secici) {
        var doc = new DOMParser().parseFromString(html, 'text/html');
        var kok = null;
        if (secici) {
            try {
                kok = doc.querySelector(secici);
            } catch (e) {
                throw new Error('Geçersiz içerik alanı seçicisi: ' + secici);
            }
            if (!kok) {
                throw new Error('Sayfada "' + secici + '" alanı bulunamadı.');
            }
        } else {
            for (var i = 0; i < ICERIK_ALANLARI.length && !kok; i++) {
                var aday = doc.querySelector(ICERIK_ALANLARI[i]);
                if (aday && aday.textContent.replace(/\s+/g, '').length > 100) {
                    kok = aday;
                }
            }
            kok = kok || doc.body;
        }
        kok.querySelectorAll(GURULTU).forEach(function (el) { el.remove(); });
        // Site başlığı (header): içinde menü varsa ya da H1 yoksa ortak alandır
        kok.querySelectorAll('header').forEach(function (el) {
            if (el.querySelector('nav, [class*="menu"]') || !el.querySelector('h1')) { el.remove(); }
        });
        Array.prototype.slice.call(kok.querySelectorAll('[id], [class], [style]')).forEach(function (el) {
            if (el.isConnected && ortakMi(el)) { el.remove(); }
        });
        return { html: kok.innerHTML, alan: kok === doc.body ? 'sayfanın tamamı (ortak alanlar ayıklandı)' : tanim(kok) };
    }

    /* Adres bu sitenin mi? (www farkı yok sayılır) */
    function kendiSitemiz(url) {
        try {
            var h = function (u) { return new URL(u, location.href).hostname.replace(/^www\./i, '').toLowerCase(); };
            return h(url) === h(ayar.site || location.href);
        } catch (e) {
            return false;
        }
    }

    function sunucudanGetir(url) {
        var fd = new FormData();
        fd.append('action', 'aky_sayfa_getir');
        fd.append('nonce', ayar.nonce || '');
        fd.append('url', url);
        return fetch(ayar.ajax, { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(function (r) {
                return r.json().catch(function () { throw new Error('Sunucudan beklenmeyen yanıt (HTTP ' + r.status + ').'); });
            })
            .then(function (j) {
                if (!j || !j.success) { throw new Error((j && j.data) || 'Sayfa alınamadı.'); }
                return j.data.html;
            });
    }

    function sayfaGetir(url) {
        // Başka sitelerin sayfalarını tarayıcı güvenlik gereği (CORS) okuyamaz:
        // doğrudan sunucu üzerinden getir.
        if (!kendiSitemiz(url)) {
            return sunucudanGetir(url);
        }
        var u = url + (url.indexOf('?') === -1 ? '?' : '&') + 'aky_nc=' + Date.now();
        return fetch(u, { credentials: 'omit', cache: 'no-store' }).then(function (r) {
            if (!r.ok) {
                var hata = new Error('Sayfa açılamadı (HTTP ' + r.status + ').');
                hata.yanitVar = true; // sayfaya ulaşıldı ama hata döndü: sunucudan denemenin anlamı yok
                throw hata;
            }
            return r.text();
        }).catch(function (e) {
            if (e.yanitVar) {
                throw e;
            }
            return sunucudanGetir(url); // tarayıcı sayfaya hiç ulaşamadıysa sunucu üzerinden dene
        });
    }

    function durum(mesaj, hata) {
        durumEl.innerHTML = mesaj;
        durumEl.className = hata ? 'aky-durum aky-hata' : 'aky-durum';
    }

    function kacis(s) {
        return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function analizEt() {
        var url = adres.value.trim();
        if (!url) {
            durum('Bir sayfa seçin veya adres yazın.', true);
            return;
        }
        var secici = alan.value.trim();
        try { localStorage.setItem('aky_alan', secici); } catch (e) { /* önemsiz */ }
        durum(kendiSitemiz(url) ? 'Sayfa alınıyor…' : 'Sayfa sunucu üzerinden alınıyor (başka site)…');
        // Önceki sayfanın sonuçları yeni sonuç gelene kadar (veya hata olursa) görünmesin
        sonucKok.hidden = true;
        metinKutu.hidden = true;
        sayfaGetir(url).then(function (html) {
            var icerik = icerikCikar(html, secici);
            if (!tablolar) {
                tablolar = window.AKY.arayuzKur(sonucKok);
            }
            tablolar.metin(icerik.html); // seçenekler (sayılar, kökler) tablolarda değiştirilince yeniden sayılır
            metin.value = window.AKY.duzMetin(icerik.html);
            sonucKok.hidden = false;
            metinKutu.hidden = false;
            durum('Sayfa: <a href="' + kacis(url) + '" target="_blank" rel="noopener">' + kacis(url) + '</a> · Sayılan alan: <code>' + kacis(icerik.alan) + '</code>');
        }).catch(function (e) {
            durum('Analiz yapılamadı: ' + kacis(e.message), true);
        });
    }

    try { alan.value = localStorage.getItem('aky_alan') || ''; } catch (e) { /* önemsiz */ }
    secim.addEventListener('change', function () {
        if (secim.value) {
            adres.value = secim.value;
            analizEt();
        }
    });
    form.addEventListener('submit', function (e) {
        e.preventDefault();
        analizEt();
    });
    // Yazı listesinden veya düzenleme ekranından ?url= ile gelindiyse hemen analiz et
    if (adres.value) {
        analizEt();
    }

    window.AKY.icerikCikar = icerikCikar; // test için
})();
