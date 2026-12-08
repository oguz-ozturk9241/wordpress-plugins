/**
 * Anahtar Kelime Yoğunluğu — sayım çekirdeği + tablolar
 *
 * window.AKY.hesapla(html, secenek) : tek kelime ile 2, 3 ve 4 kelimelik
 *     öbeklerin adetleri (yüzde = adet ÷ toplam kelime).
 *     secenek.sayilar: 3+ haneli sayılar (9001, 27001…) kelime gibi sayılır
 *     secenek.kok:     kelimeler Türkçe köklerine göre birleştirilir (aky-kok.js)
 * window.AKY.duzMetin(html)  : sayılan düz metin.
 * window.AKY.arayuzKur(kok, ayar) : kok içine 2 + 2 tabloyu kurar; dönen
 *     nesnenin metin(html) metoduyla verilen HTML sayılıp gösterilir.
 *
 * Düzenleme ekranında (#aky-uygulama) yazmayı bıraktıktan kısa süre sonra
 * editördeki metni sayar (kaydetmek/yayınlamak gerekmez); kutu kapalıyken
 * veya sekme arka plandayken sayım yapmaz.
 */
(function () {
    'use strict';

    /* "Bağlaç/edatları gizle" seçeneği işaretliyken listelerden çıkarılan
       kelimeler (toplam kelime sayısına yine dahildir). */
    var BAGLACLAR = (
        've veya ya yahut ile ama fakat ancak lakin çünkü zira için gibi kadar göre üzere dolayı ' +
        'karşı rağmen doğru beri önce sonra bir bu şu o bunu şunu onu bunun şunun onun bunlar şunlar ' +
        'onlar bunları onları buna şuna ona da de ki mi mı mu mü ne ise yani hem hiç bile diye eğer ' +
        'belki hep zaten sadece yalnızca yalnız ayrıca aynı diğer başka bazı birçok birkaç her tüm ' +
        'bütün çok az daha en pek gayet olan olarak olur olması olduğu olduğunu olup oldu değil var ' +
        'yok ben sen biz siz kendi bizim sizin benim senin nasıl neden niçin nerede hangi kim şey ' +
        'kez ayrı tarafından içinde arasında üzerinde altında ilgili'
    ).split(/\s+/);
    var baglacMi = {};
    BAGLACLAR.forEach(function (k) { baglacMi[k] = true; });

    var SATIR_SINIRI = 200; // tabloda ilk çizilen satır sayısı ("Tümünü göster" ile hepsi)

    // Paragraf, başlık, liste maddesi, tablo hücresi gibi blok sınırları:
    // öbekler bu sınırların ötesine taşmaz.
    var BLOK = /<\/?(?:p|div|h[1-6]|li|ul|ol|dl|dt|dd|table|thead|tbody|tfoot|tr|td|th|caption|blockquote|pre|section|article|aside|header|footer|main|nav|figure|figcaption|hr|br|details|summary|button|label)\b[^>]*>/gi;
    var KELIME = /[\p{L}\p{M}\p{N}]+(?:['’][\p{L}\p{M}\p{N}]+)*(?:-[\p{L}\p{M}\p{N}]+)*/gu;
    var ARAYA_GIREN = /[^\s\p{L}\p{M}\p{N}'’-]/u; // noktalama: öbeği böler

    var tr = function (s) { return s.toLocaleLowerCase('tr-TR'); };

    /* HTML → düz metin. Kısa kodlar ([shortcode]), yorumlar, script/style
       atılır; blok etiketleri satır sonuna çevrilir. */
    function duzMetin(html) {
        html = String(html || '')
            .replace(/<(script|style|noscript|template)\b[\s\S]*?<\/\1>/gi, ' ')
            .replace(/<!--[\s\S]*?-->/g, ' ')
            .replace(/\[\/?[A-Za-z][\w-]*(?:\s[^\]]*)?\]/g, ' ')
            .replace(BLOK, '\n')
            .replace(/<[^>]*>/g, ' ');
        var t = document.createElement('textarea');
        t.innerHTML = html; // karakter kodlarını (&amp; &nbsp; …) çözer, kod çalıştırmaz
        return t.value.replace(/ /g, ' ').replace(/[ \t]+/g, ' ').replace(/ *\n[\s]*/g, '\n').trim();
    }

    /* Metni kelime dizilerine böler. Noktalama ve (sayılmayan) sayılar öbekler
       için ayraç görevi görür (null). sayilar açıksa 3+ haneli sayılar kelime
       gibi alınır; ekli hâli ("9001'in") sayının kendisine indirgenir. */
    function parcala(metin, sayilar) {
        var diziler = [];
        metin.split(/\n+/).forEach(function (satir) {
            var dizi = [];
            var son = 0;
            var m;
            KELIME.lastIndex = 0;
            while ((m = KELIME.exec(satir)) !== null) {
                if (ARAYA_GIREN.test(satir.slice(son, m.index))) {
                    dizi.push(null);
                }
                son = m.index + m[0].length;
                var k = m[0].replace(/’/g, "'");
                if (/^\p{N}/u.test(k) || !/\p{L}/u.test(k)) {
                    var sayi = k.split("'")[0];
                    dizi.push(sayilar && /^\d{3,}$/.test(sayi) ? sayi : null);
                } else {
                    dizi.push(k);
                }
            }
            diziler.push(dizi);
        });
        return diziler;
    }

    /* Türkçe küçültme ("İSO" → "iso", "IŞIK" → "ışık"). Latin büyük "I"
       içeren kısaltmalar (ISO, IAF, IEC…) ile küçük yazılmış hâli ("iso")
       aynı kelime sayılsın diye: kelimedeki tüm "ı"lar büyük "I"dan
       geliyorsa ve metinde "i"li hâli de varsa ya da kelime kısa bir
       büyük harf kısaltmasıysa "i"li hâle birleştirilir. */
    function anahtarHaritasi(diziler) {
        var bilgi = {};
        diziler.forEach(function (dizi) {
            dizi.forEach(function (k) {
                if (!k) { return; }
                var a = tr(k);
                var b = bilgi[a] || (bilgi[a] = { gercekI: false, kisaltma: false });
                if (k.indexOf('ı') !== -1) { b.gercekI = true; }
                if (k.length <= 5 && k === k.toLocaleUpperCase('tr-TR') && k.indexOf('I') !== -1) { b.kisaltma = true; }
            });
        });
        var harita = {};
        Object.keys(bilgi).forEach(function (a) {
            harita[a] = a;
            if (a.indexOf('ı') !== -1 && !bilgi[a].gercekI) {
                var i = a.replace(/ı/g, 'i');
                if (bilgi[i] || bilgi[a].kisaltma) {
                    harita[a] = i;
                }
            }
        });
        return harita;
    }

    /* Tek kelime (n1) ve 2, 3, 4 kelimelik öbekler (n2…n4). Öbekler
       noktalama ve paragraf/başlık sınırını aşmaz. secenek.kok açıksa
       anahtarlar kök etiketidir; sonuc.varyant[tablo][etiket] = { hâl: adet }. */
    function hesapla(html, secenek) {
        secenek = secenek || {};
        var diziler = parcala(duzMetin(html), secenek.sayilar);
        var harita = anahtarHaritasi(diziler);
        var kokHarita = null;
        if (secenek.kok && window.AKY_KOK) {
            var tumu = {};
            diziler.forEach(function (dizi) {
                dizi.forEach(function (k) { if (k) { tumu[harita[tr(k)]] = true; } });
            });
            kokHarita = window.AKY_KOK.grupla(Object.keys(tumu), baglacMi);
        }

        var sonuc = { toplam: 0, kok: !!kokHarita, n1: {}, n2: {}, n3: {}, n4: {}, varyant: { n1: {}, n2: {}, n3: {}, n4: {} } };
        diziler.forEach(function (dizi) {
            var pencere = [], etiketler = []; // son 4 kelime
            dizi.forEach(function (k) {
                if (!k) { pencere = []; etiketler = []; return; }
                var a = harita[tr(k)];
                sonuc.toplam++;
                pencere.push(a);
                etiketler.push(kokHarita ? kokHarita[a] : a);
                if (pencere.length > 4) { pencere.shift(); etiketler.shift(); }
                for (var n = 1; n <= pencere.length; n++) {
                    var ad = 'n' + n;
                    var anahtar = etiketler.slice(-n).join(' ');
                    sonuc[ad][anahtar] = (sonuc[ad][anahtar] || 0) + 1;
                    if (kokHarita) {
                        var hal = pencere.slice(-n).join(' ');
                        var v = sonuc.varyant[ad][anahtar] || (sonuc.varyant[ad][anahtar] = {});
                        v[hal] = (v[hal] || 0) + 1;
                    }
                }
            });
        });
        return sonuc;
    }

    function kacis(s) {
        return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    // ── Tablolar: üstte tek + iki kelimelik, altta üç + dört kelimelik ──
    // ayar.canli: düzenleme ekranı için "Canlı sayım" ve "Şimdi say" denetimleri
    function arayuzKur(kok, ayar) {
        ayar = ayar || {};
        var durum = { gizle: false, kok: false, sayilar: true, tablolar: {} };
        var sonHtml = '';
        var sonuc = hesapla('', durum);
        var TABLOLAR = ['n1', 'n2', 'n3', 'n4'];

        function tabloIskeleti(ad, baslik) {
            durum.tablolar[ad] = { alan: 'adet', yon: -1, ara: '', tumu: false };
            return '<div class="aky-tablo" data-tablo="' + ad + '">' +
                '<div class="aky-tablo-ust"><strong>' + baslik + '</strong> <span class="aky-sayi"></span>' +
                '<input type="search" class="aky-ara" placeholder="Ara…"></div>' +
                '<div class="aky-kaydir"><table><thead><tr>' +
                '<th data-alan="sira">#</th><th data-alan="kelime">Kelime</th>' +
                '<th data-alan="adet" class="aky-sayisal">Adet</th><th data-alan="yuzde" class="aky-sayisal">%</th>' +
                '</tr></thead><tbody></tbody></table>' +
                '<button type="button" class="button-link aky-tumu" hidden></button></div></div>';
        }

        kok.classList.add('aky-kok');
        kok.innerHTML =
            (ayar.canli
                ? '<div class="aky-canli"><label><input type="checkbox" class="aky-canli-sec" checked> Canlı sayım (yazmayı bırakınca sayar)</label> ' +
                  '<button type="button" class="button button-small aky-simdi">Şimdi say</button> <span class="aky-canli-durum"></span></div>'
                : '') +
            '<div class="aky-ozet"></div>' +
            '<div class="aky-secenekler">' +
            '<label class="aky-secenek"><input type="checkbox" class="aky-sayilar-sec" checked> Sayıları da say (9001, 27001…)</label>' +
            '<label class="aky-secenek"><input type="checkbox" class="aky-kok-sec"> <strong>Kökleri birleştir</strong> (işyerinde, işyerlerinde, işyerinizde → işyeri)</label>' +
            '<label class="aky-secenek"><input type="checkbox" class="aky-gizle"> Bağlaç/edatları listelerde gizle (ve, bir, için, ile…; öbeklerde bağlaçla başlayan/biten öbekler)</label>' +
            '</div>' +
            '<div class="aky-izgara">' +
            tabloIskeleti('n1', 'Tek kelime') +
            tabloIskeleti('n2', 'İki kelimelik öbekler') +
            tabloIskeleti('n3', 'Üç kelimelik öbekler') +
            tabloIskeleti('n4', 'Dört kelimelik öbekler') +
            '</div>';

        function tabloyuCiz(ad) {
            var kutu = kok.querySelector('[data-tablo="' + ad + '"]');
            var t = durum.tablolar[ad];
            var sayim = sonuc[ad];
            var varyant = sonuc.kok ? sonuc.varyant[ad] : null;
            var satirlar = [];
            Object.keys(sayim).forEach(function (k) {
                if (durum.gizle) {
                    // Tek kelimede bağlacın kendisi, öbeklerde bağlaçla başlayan/biten öbekler gizlenir
                    var parca = k.split(' ');
                    if (baglacMi[parca[0]] || baglacMi[parca[parca.length - 1]]) { return; }
                }
                satirlar.push({ kelime: k, adet: sayim[k] });
            });
            // Sıra numarası her zaman adede göre (çoktan aza) verilir
            satirlar.sort(function (a, b) { return b.adet - a.adet || a.kelime.localeCompare(b.kelime, 'tr'); });
            satirlar.forEach(function (s, i) { s.sira = i + 1; s.yuzde = sonuc.toplam ? s.adet / sonuc.toplam * 100 : 0; });

            // Kök modunda: satırda birleşen hâller, çoktan aza (aramada da kullanılır)
            var haller = function (s) {
                if (!varyant || !varyant[s.kelime]) { return []; }
                var v = varyant[s.kelime];
                var liste = Object.keys(v);
                return liste.length > 1 ? liste.sort(function (a, b) { return v[b] - v[a]; }).map(function (h) { return [h, v[h]]; }) : [];
            };

            // İlk tıklamada: adet/yüzde çoktan aza, kelime A→Z, sıra 1→N
            var yon = (t.alan === 'kelime' || t.alan === 'sira') ? -t.yon : t.yon;
            var ara = tr(t.ara.trim());
            var gorunen = ara ? satirlar.filter(function (s) {
                return s.kelime.indexOf(ara) !== -1 || haller(s).some(function (h) { return h[0].indexOf(ara) !== -1; });
            }) : satirlar;
            if (t.alan !== 'sira' || yon < 0) {
                gorunen = gorunen.slice().sort(function (a, b) {
                    var x = a[t.alan], y = b[t.alan];
                    var fark = t.alan === 'kelime' ? x.localeCompare(y, 'tr') : x - y;
                    return fark ? fark * yon : a.sira - b.sira; // eşitlikte sıra numarası artan
                });
            }

            kutu.querySelector('.aky-sayi').textContent = '(' + satirlar.length.toLocaleString('tr-TR') + ')';
            kutu.querySelectorAll('th').forEach(function (th) {
                th.classList.toggle('aky-sirali', th.getAttribute('data-alan') === t.alan);
                th.setAttribute('data-yon', yon > 0 ? 'artan' : 'azalan');
            });

            // Çok satırlı tablolarda yalnızca ilk SATIR_SINIRI satır çizilir
            var cizilecek = t.tumu ? gorunen : gorunen.slice(0, SATIR_SINIRI);
            var html = '';
            cizilecek.forEach(function (s) {
                var hl = haller(s);
                html += '<tr' + (s.yuzde >= 3 ? ' class="aky-yuksek"' : '') + '><td>' + s.sira + '</td><td>' + kacis(s.kelime) +
                    (hl.length ? '<div class="aky-haller">' + hl.map(function (h) { return kacis(h[0]) + ' ' + h[1]; }).join(' · ') + '</div>' : '') +
                    '</td><td class="aky-sayisal">' + s.adet + '</td><td class="aky-sayisal">' +
                    s.yuzde.toLocaleString('tr-TR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + '</td></tr>';
            });
            if (!html) {
                html = '<tr><td colspan="4" class="aky-bos">' + (sonuc.toplam ? 'Eşleşen kayıt yok.' : 'Henüz metin yok.') + '</td></tr>';
            }
            kutu.querySelector('tbody').innerHTML = html;
            var dugme = kutu.querySelector('.aky-tumu');
            dugme.hidden = cizilecek.length >= gorunen.length;
            dugme.textContent = 'Tümünü göster (' + gorunen.length.toLocaleString('tr-TR') + ' satır)';
        }

        function hepsiniCiz() {
            kok.querySelector('.aky-ozet').innerHTML =
                'Toplam kelime: <strong>' + sonuc.toplam.toLocaleString('tr-TR') + '</strong> · ' +
                (sonuc.kok ? 'Farklı kök' : 'Farklı kelime') + ': <strong>' + Object.keys(sonuc.n1).length.toLocaleString('tr-TR') + '</strong>' +
                ' · Yüzde = adet ÷ toplam kelime. <span class="aky-yuksek-not">%3 ve üzeri vurgulanır.</span>';
            TABLOLAR.forEach(tabloyuCiz);
        }

        function yenidenSay() {
            sonuc = hesapla(sonHtml, durum);
            hepsiniCiz();
        }

        kok.querySelector('.aky-gizle').addEventListener('change', function () {
            durum.gizle = this.checked;
            hepsiniCiz();
        });
        kok.querySelector('.aky-kok-sec').addEventListener('change', function () {
            durum.kok = this.checked;
            yenidenSay();
        });
        kok.querySelector('.aky-sayilar-sec').addEventListener('change', function () {
            durum.sayilar = this.checked;
            yenidenSay();
        });
        kok.querySelectorAll('.aky-tablo').forEach(function (kutu) {
            var ad = kutu.getAttribute('data-tablo');
            var zamanlayici = null;
            kutu.querySelector('.aky-ara').addEventListener('input', function () {
                var deger = this.value;
                clearTimeout(zamanlayici);
                zamanlayici = setTimeout(function () {
                    durum.tablolar[ad].ara = deger;
                    tabloyuCiz(ad);
                }, 150);
            });
            kutu.querySelector('thead').addEventListener('click', function (e) {
                var th = e.target.closest('th');
                if (!th) { return; }
                var t = durum.tablolar[ad];
                var alan = th.getAttribute('data-alan');
                if (t.alan === alan) {
                    t.yon = -t.yon;
                } else {
                    t.alan = alan;
                    t.yon = -1;
                }
                tabloyuCiz(ad);
            });
            kutu.querySelector('.aky-tumu').addEventListener('click', function () {
                durum.tablolar[ad].tumu = true;
                tabloyuCiz(ad);
            });
        });

        hepsiniCiz();
        return {
            metin: function (html) {
                sonHtml = html;
                yenidenSay();
                return sonuc;
            }
        };
    }

    window.AKY = { hesapla: hesapla, duzMetin: duzMetin, arayuzKur: arayuzKur };

    // ── Düzenleme ekranı: editördeki metni say ──
    var kok = document.getElementById('aky-uygulama');
    if (!kok) {
        return;
    }

    var BEKLEME = 1500;   // yazmayı bıraktıktan sonra sayıma kadar geçen süre (ms)
    var YEDEK_KONTROL = 5000; // olay kaçarsa diye seyrek yedek kontrol (ms)

    function blokEditorMu() {
        return document.body.classList.contains('block-editor-page') && window.wp && wp.data && wp.data.select('core/editor');
    }

    /* Editördeki güncel içerik (kaydedilmemiş hâliyle). */
    function icerikAl() {
        try {
            if (blokEditorMu()) {
                return wp.data.select('core/editor').getEditedPostContent() || '';
            }
        } catch (e) { /* blok editörü yok */ }
        if (window.tinymce) {
            var ed = window.tinymce.get('content');
            if (ed && !ed.isHidden()) {
                return ed.getContent();
            }
        }
        var ta = document.getElementById('content');
        return ta ? ta.value : '';
    }

    var tablolar = arayuzKur(kok, { canli: true });
    var kutu = document.getElementById('aky_kutu');
    var bosNot = document.getElementById('aky-bos-not');
    var canliSec = kok.querySelector('.aky-canli-sec');
    var canliDurum = kok.querySelector('.aky-canli-durum');
    var sonIcerik = null;
    var bekleyen = null;
    var degisti = true;

    /* Kutu kapalıysa (başlığından küçültüldüyse) veya sekme arka plandaysa sayma */
    function gorunurMu() {
        return !document.hidden && !(kutu && kutu.classList.contains('closed'));
    }

    function say(zorla) {
        bekleyen = null;
        if (!zorla && (!canliSec.checked || !gorunurMu())) {
            return;
        }
        var icerik = icerikAl();
        degisti = false;
        if (icerik === sonIcerik && !zorla) {
            return;
        }
        sonIcerik = icerik;
        var sonuc = tablolar.metin(icerik);
        canliDurum.textContent = 'Son sayım: ' + new Date().toLocaleTimeString('tr-TR');
        if (bosNot) {
            bosNot.hidden = sonuc.toplam > 0; // editör boşsa "yayındaki hâlini analiz et" önerisi
        }
    }

    /* Yazarken her tuşta yeniden başlar; yazmayı bırakınca BEKLEME sonra sayar. */
    function zamanla() {
        degisti = true;
        clearTimeout(bekleyen);
        bekleyen = setTimeout(say, BEKLEME);
    }

    // Klasik editör: Görsel sekmesi (TinyMCE) ve Metin sekmesi
    var OLAYLAR = 'input keyup paste cut change SetContent Undo Redo ExecCommand';
    function tinymceBagla(ed) {
        if (ed && ed.id === 'content' && !ed._akyBagli) {
            ed._akyBagli = true;
            ed.on(OLAYLAR, zamanla);
        }
    }
    if (window.tinymce) {
        tinymceBagla(window.tinymce.get('content'));
        window.tinymce.on('AddEditor', function (e) { tinymceBagla(e.editor); });
    }
    var ta = document.getElementById('content');
    if (ta) {
        ta.addEventListener('input', zamanla);
    }
    // Görsel/Metin sekmesi değişimi, ortam ekleme vb. için tıklamalar
    document.addEventListener('click', function (e) {
        if (e.target.closest && e.target.closest('#wp-content-wrap, .wp-switch-editor, #insert-media-button')) {
            zamanla();
        }
    });

    // Blok editörü: blok listesi değişince (ucuz karşılaştırma)
    try {
        if (blokEditorMu() && wp.data.subscribe) {
            var sonBloklar = null;
            wp.data.subscribe(function () {
                var b = wp.data.select('core/block-editor') && wp.data.select('core/block-editor').getBlocks();
                if (b !== sonBloklar) {
                    sonBloklar = b;
                    zamanla();
                }
            });
        }
    } catch (e) { /* blok editörü yok */ }

    // Kutu açılınca, sekme öne gelince veya canlı sayım açılınca bekleyen sayımı yap
    document.addEventListener('visibilitychange', function () {
        if (gorunurMu() && degisti) { zamanla(); }
    });
    if (kutu && window.MutationObserver) {
        new MutationObserver(function () {
            if (gorunurMu() && degisti) { zamanla(); }
        }).observe(kutu, { attributes: true, attributeFilter: ['class'] });
    }
    canliSec.addEventListener('change', function () {
        if (this.checked) { zamanla(); }
    });
    kok.querySelector('.aky-simdi').addEventListener('click', function () {
        say(true);
    });

    // Olaylardan biri kaçarsa diye seyrek yedek kontrol (yazarken araya girmez)
    setInterval(function () {
        if (!bekleyen && canliSec.checked && gorunurMu()) {
            say(false);
        }
    }, YEDEK_KONTROL);

    say(true);
})();
