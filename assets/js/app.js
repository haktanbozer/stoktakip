// app.js - Tüm sayfalarda ortak davranışlar.
// CSP satır içi olaylara (onclick="" vb.) izin vermez; bunun yerine data-* öznitelikleri kullanılır.

// Metni HTML içine güvenle yerleştirmek için
function escHtml(deger) {
    return String(deger ?? '')
        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;').replace(/'/g, '&#039;');
}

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
