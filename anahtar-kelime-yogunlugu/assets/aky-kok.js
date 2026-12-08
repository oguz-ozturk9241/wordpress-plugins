/**
 * Anahtar Kelime Yoğunluğu — Türkçe kök gruplama
 *
 * window.AKY_KOK.grupla(kelimeler, haric) → { kelime: grupEtiketi }
 *
 * Her kelimeden Türkçe isim çekim ekleri sondan başa doğru, sırayla ve
 * isteğe bağlı olarak ayrılır:
 *   ek-fiil (-dır) → -ki → hal eki → iyelik eki → çoğul eki
 * Bir ek ancak ünlü uyumuna ve kaynaştırma kurallarına uyuyorsa ayrılır
 * (ünlüyle başlayan ek ünsüzle biten köke, y/s/n/m ile başlayan ek ünlüyle
 * biten köke gelir; -ta/-tan/-ça sert ünsüzden sonra gelir). Ünlüyle
 * başlayan ek ayrılınca yumuşama geri alınır (kitab → kitap).
 * Kesme işaretinden sonrası özel ad ekidir (ISO'nun → iso).
 *
 * Böylece her kelimenin olası kökleri çıkarılır; AYNI METİNDE ortak bir
 * kökü (en az 3 harf) paylaşan kelimeler tek grupta birleştirilir. Grup
 * etiketi, üyelerin ortak başlangıcıdır (ör. "işyer…").
 */
(function () {
    'use strict';

    var ARKA = 'aıou', ON = 'eiöü', UNLU = 'aeıioöuü';
    var SERT = 'çfhkpsşt';

    var ASAMALAR = [
        // ek-fiil
        ['dır', 'dir', 'dur', 'dür', 'tır', 'tir', 'tur', 'tür'],
        // -ki (evdeki, bugünkü)
        ['ki'],
        // hal ekleri
        ['nda', 'nde', 'ndan', 'nden', 'da', 'de', 'ta', 'te', 'dan', 'den', 'tan', 'ten',
         'ya', 'ye', 'na', 'ne', 'a', 'e',
         'yı', 'yi', 'yu', 'yü', 'nı', 'ni', 'nu', 'nü', 'ı', 'i', 'u', 'ü',
         'nın', 'nin', 'nun', 'nün', 'ın', 'in', 'un', 'ün',
         'yla', 'yle', 'la', 'le', 'nca', 'nce', 'ca', 'ce', 'ça', 'çe'],
        // iyelik ekleri. Birinci/ikinci tekil (-m, -ım, -n: "benim/senin …")
        // bilerek yok: makale metinlerinde nadirdir ve "kurum → kuru-m",
        // "denetim → deneti-m" gibi yanlış birleştirmelere yol açar.
        ['ımız', 'imiz', 'umuz', 'ümüz', 'mız', 'miz', 'muz', 'müz',
         'ınız', 'iniz', 'unuz', 'ünüz', 'nız', 'niz', 'nuz', 'nüz',
         'ları', 'leri', 'sı', 'si', 'su', 'sü', 'ı', 'i', 'u', 'ü'],
        // çoğul
        ['lar', 'ler']
    ];
    ASAMALAR.forEach(function (liste) { liste.sort(function (a, b) { return b.length - a.length; }); });

    var unluMu = function (h) { return UNLU.indexOf(h) !== -1; };

    function sonUnlu(s) {
        for (var i = s.length - 1; i >= 0; i--) {
            if (unluMu(s[i])) { return s[i]; }
        }
        return '';
    }

    /* Ekin ilk ünlüsü kökün son ünlüsüyle uyumlu mu? (2'li: a/e, 4'lü: ı/i/u/ü) */
    function uyumlu(kok, ek) {
        var su = sonUnlu(ek), ku = sonUnlu(kok);
        if (!su || !ku) { return true; }
        if (su === 'a') { return ARKA.indexOf(ku) !== -1; }
        if (su === 'e') { return ON.indexOf(ku) !== -1; }
        var beklenen = { a: 'ı', ı: 'ı', o: 'u', u: 'u', e: 'i', i: 'i', ö: 'ü', ü: 'ü' }[ku];
        return su === beklenen;
    }

    // Kaynaştırma harfiyle (y, s, n) veya doğrudan ünlüden sonra gelen ekler
    var UNLUDEN_SONRA = {};
    ('nda nde ndan nden nca nce ya ye na ne yı yi yu yü nı ni nu nü nın nin nun nün yla yle ' +
     'mız miz muz müz nız niz nuz nüz sı si su sü').split(' ').forEach(function (e) { UNLUDEN_SONRA[e] = true; });

    /* Kaynaştırma ve sertleşme kuralları */
    function kurala(kok, ek) {
        var son = kok[kok.length - 1], ilk = ek[0];
        if (UNLUDEN_SONRA[ek]) { return unluMu(son); }            // ev-e / oda-ya, iş-i / işyeri-si…
        if (unluMu(ilk)) { return !unluMu(son); }                 // -ı, -a, -ım, -ın… ünsüzden sonra
        if (ilk === 't' || ilk === 'ç') { return SERT.indexOf(son) !== -1; } // kitap-ta, iş-te
        if (ilk === 'd' || ilk === 'c') { return SERT.indexOf(son) === -1; } // ev-de, oda-da
        return true;                                              // -lar, -la, -ki
    }

    function yumusamaGeriAl(kok) {
        var son = kok[kok.length - 1];
        var esle = { b: 'p', c: 'ç', d: 't', 'ğ': 'k' };
        if (esle[son]) { return kok.slice(0, -1) + esle[son]; }
        if (son === 'g' && kok[kok.length - 2] === 'n') { return kok.slice(0, -1) + 'k'; } // rengi → renk
        return kok;
    }

    function gecerliKok(k) {
        return k.length >= 3 && /[aeıioöuü]/.test(k);
    }

    /* Bir kelimenin olası kökleri (kelimenin kendisi dahil). Sonuçlar
       sayfa açık kaldığı sürece saklanır; her sayımda yeniden çözümlenmez. */
    var onbellek = {};
    function adaylar(kelime) {
        if (!onbellek[kelime]) {
            onbellek[kelime] = adaylariBul(kelime);
        }
        return onbellek[kelime];
    }

    function adaylariBul(kelime) {
        var sonuc = {};
        var kesme = kelime.indexOf("'");
        if (kesme > 0) {
            var ozel = kelime.slice(0, kesme);
            sonuc[kelime] = true;
            if (gecerliKok(ozel) || ozel.length >= 2) { sonuc[ozel] = true; }
            return Object.keys(sonuc);
        }
        (function gez(k, asama) {
            sonuc[k] = true;
            for (var a = asama; a < ASAMALAR.length; a++) {
                var liste = ASAMALAR[a];
                for (var i = 0; i < liste.length; i++) {
                    var ek = liste[i];
                    if (k.length - ek.length < 3 || k.slice(-ek.length) !== ek) { continue; }
                    var kok = k.slice(0, -ek.length);
                    if (!uyumlu(kok, ek) || !kurala(kok, ek)) { continue; }
                    if (unluMu(ek[0])) { kok = yumusamaGeriAl(kok); }
                    if (gecerliKok(kok)) { gez(kok, a + 1); }
                }
            }
        })(kelime, 0);
        return Object.keys(sonuc);
    }

    function ortakBaslangic(liste) {
        var p = liste[0];
        for (var i = 1; i < liste.length && p; i++) {
            var j = 0;
            while (j < p.length && j < liste[i].length && p[j] === liste[i][j]) { j++; }
            p = p.slice(0, j);
        }
        return p;
    }

    /* kelimeler: metindeki farklı kelimeler (küçük harf). haric: { kelime: true }
       (bağlaçlar vb. gruplamaya katılmaz). Dönen: { kelime: grup etiketi } */
    function grupla(kelimeler, haric) {
        haric = haric || {};
        var ebeveyn = {};
        var bul = function (x) {
            while (ebeveyn[x] !== x) { ebeveyn[x] = ebeveyn[ebeveyn[x]]; x = ebeveyn[x]; }
            return x;
        };
        var kokteki = {}; // kök → bu köke sahip kelimeler
        var adayListesi = {};
        kelimeler.forEach(function (k) {
            ebeveyn[k] = k;
            if (haric[k]) { return; }
            adayListesi[k] = adaylar(k);
            adayListesi[k].forEach(function (a) {
                if (!gecerliKok(a) && a.indexOf("'") === -1 && a !== k) { return; }
                (kokteki[a] = kokteki[a] || []).push(k);
            });
        });
        Object.keys(kokteki).forEach(function (a) {
            var uyeler = kokteki[a];
            for (var i = 1; i < uyeler.length; i++) {
                var x = bul(uyeler[0]), y = bul(uyeler[i]);
                if (x !== y) { ebeveyn[y] = x; }
            }
        });
        var gruplar = {};
        kelimeler.forEach(function (k) { (gruplar[bul(k)] = gruplar[bul(k)] || []).push(k); });
        var harita = {};
        Object.keys(gruplar).forEach(function (r) {
            var uyeler = gruplar[r];
            var etiket = uyeler[0];
            if (uyeler.length > 1) {
                // Etiket: tüm üyelerin paylaştığı en uzun kök (kitabı + kitap → "kitap");
                // yoksa ortak başlangıç. Kök metinde tek başına geçmiyorsa "…" eklenir.
                var ortak = '';
                (adayListesi[uyeler[0]] || []).forEach(function (a) {
                    if (a.length > ortak.length && gecerliKok(a) && uyeler.every(function (u) { return (adayListesi[u] || []).indexOf(a) !== -1; })) {
                        ortak = a;
                    }
                });
                if (!ortak) {
                    ortak = ortakBaslangic(uyeler).replace(/'$/, '');
                }
                var enKisa = uyeler.slice().sort(function (a, b) { return a.length - b.length; })[0];
                if (uyeler.indexOf(ortak) !== -1) {
                    etiket = ortak;
                } else if (enKisa.indexOf(ortak) === 0 && /^s?[ıiuü]$/.test(enKisa.slice(ortak.length))) {
                    etiket = enKisa; // kök + -i/-si: "işyer" yerine metinde geçen "işyeri"
                } else if (ortak.length >= 3) {
                    etiket = ortak + '…';
                } else {
                    etiket = enKisa;
                }
            }
            uyeler.forEach(function (k) { harita[k] = etiket; });
        });
        return harita;
    }

    window.AKY_KOK = { grupla: grupla, adaylar: adaylar };
})();
