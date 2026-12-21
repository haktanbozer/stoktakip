// app.js - Tüm sayfalarda ortak davranışlar.
// CSP satır içi olaylara (onclick="" vb.) izin vermez; bunun yerine data-* öznitelikleri kullanılır.

// Metni HTML içine güvenle yerleştirmek için
function escHtml(deger) {
    return String(deger ?? '')
        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;').replace(/'/g, '&#039;');
}

// Veri değiştiren işlemleri POST ve CSRF anahtarıyla ajax.php'ye gönderir
async function ajaxGonder(islem, alanlar) {
    const govde = new FormData();
    govde.append('csrf_token', document.querySelector('meta[name="csrf-token"]').content);
    Object.entries(alanlar).forEach(([k, v]) => govde.append(k, v));
    const res = await fetch('ajax.php?islem=' + islem, { method: 'POST', body: govde });
    return res.json();
}

// Tüketimden sonra birkaç saniyelik "Geri al" bildirimi gösterir. geriAlindi(data) ekranı günceller.
async function tuketimBildirimi(tuketim, geriAlindi) {
    const sonuc = await Swal.fire({
        toast: true, position: 'top', icon: 'success',
        titleText: `${parseFloat(tuketim.dusulen)} ${tuketim.birim} düşüldü`,
        showConfirmButton: true, confirmButtonText: '↩ Geri al', confirmButtonColor: '#475569',
        timer: 8000, timerProgressBar: true
    });
    if (!sonuc.isConfirmed) return;
    try {
        const data = await ajaxGonder('tuketim_geri_al', { tuketim_id: tuketim.tuketim_id });
        if (!data.success) { Swal.fire('Geri alınamadı', data.error, 'error'); return; }
        geriAlindi(data);
        Swal.fire({ toast: true, position: 'top', icon: 'info', title: 'Tüketim geri alındı', showConfirmButton: false, timer: 2000 });
    } catch (e) {
        console.error(e);
        Swal.fire('Hata', 'Bağlantı hatası oluştu.', 'error');
    }
}

// Açılır menüler: <button data-menu="id" aria-expanded="false"> ... <div id="id" class="hidden">
function menuleriKapat(haric) {
    document.querySelectorAll('[data-menu][aria-expanded="true"]').forEach(btn => {
        if (btn.dataset.menu === haric) return;
        btn.setAttribute('aria-expanded', 'false');
        document.getElementById(btn.dataset.menu).classList.add('hidden');
    });
}
document.addEventListener('click', function (e) {
    const btn = e.target.closest('[data-menu]');
    if (btn) {
        const ac = btn.getAttribute('aria-expanded') !== 'true';
        menuleriKapat();
        btn.setAttribute('aria-expanded', String(ac));
        document.getElementById(btn.dataset.menu).classList.toggle('hidden', !ac);
        return;
    }
    const acik = document.querySelector('[data-menu][aria-expanded="true"]');
    if (acik && (e.target.closest('[data-menu-kapat]') || !document.getElementById(acik.dataset.menu).contains(e.target))) menuleriKapat();
});
document.addEventListener('keydown', e => { if (e.key === 'Escape') menuleriKapat(); });

// <form data-onay="Emin misiniz?"> : göndermeden önce sorar
document.addEventListener('submit', function (e) {
    const mesaj = e.target.dataset ? e.target.dataset.onay : null;
    if (mesaj && !window.confirm(mesaj)) e.preventDefault();
});

// <select data-otomatik-gonder> : seçim değişince formu gönderir
document.addEventListener('change', function (e) {
    if (e.target.matches('[data-otomatik-gonder]')) e.target.form.submit();
});

// <button data-marka-acik="inputId"> : marka alanını "Açık / Markasız" yapar
document.addEventListener('click', function (e) {
    const btn = e.target.closest('[data-marka-acik]');
    if (btn) document.getElementById(btn.dataset.markaAcik).value = 'Açık / Markasız';
});

// Bir betiği yalnızca gerektiğinde ve bir kez yükler
const yuklenenBetikler = {};
function betikYukle(src) {
    return yuklenenBetikler[src] ??= new Promise((tamam, hata) => {
        const s = document.createElement('script');
        s.src = src;
        s.onload = tamam;
        s.onerror = () => { delete yuklenenBetikler[src]; hata(new Error(src + ' yüklenemedi')); };
        document.head.appendChild(s);
    });
}

// PDF yazı tipi Türkçe harfleri desteklemediği için sade harflere çevirir
function tr(str) {
    if (!str) return "";
    str = String(str);
    str = str.replace(/ç/g,"c").replace(/ğ/g,"g").replace(/ı/g,"i").replace(/ö/g,"o").replace(/ş/g,"s").replace(/ü/g,"u");
    str = str.replace(/Ç/g,"C").replace(/Ğ/g,"G").replace(/İ/g,"I").replace(/Ö/g,"O").replace(/Ş/g,"S").replace(/Ü/g,"U");
    return str.replace(/&amp;/g,"&").replace(/&lt;/g,"<").replace(/&gt;/g,">").replace(/&quot;/g,'"');
}

// PDF kütüphanesini ve ürün listesini indirip rapor fonksiyonunu çalıştırır
let pdfHazirlaniyor = false;
async function pdfRaporu(olustur) {
    if (pdfHazirlaniyor) return;
    pdfHazirlaniyor = true;
    try {
        const [urunler] = await Promise.all([
            fetch('ajax.php?islem=rapor_urunler').then(r => r.json()),
            betikYukle('assets/vendor/jspdf.umd.min.js').then(() => betikYukle('assets/vendor/jspdf.plugin.autotable.min.js'))
        ]);
        if (!Array.isArray(urunler)) throw new Error('Ürün listesi alınamadı');
        olustur(urunler);
    } catch (e) {
        console.error('PDF hatası:', e);
        Swal.fire('Hata', 'PDF raporu oluşturulamadı. Lütfen sayfayı yenileyip tekrar deneyin.', 'error');
    } finally {
        pdfHazirlaniyor = false;
    }
}
