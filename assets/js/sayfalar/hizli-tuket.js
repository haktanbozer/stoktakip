// hizli-tuket.js - Barkod, kamera veya isimle ürün bulup stoktan düşme

let html5QrCode = null;
const el = id => document.getElementById(id);

function durumYaz(metin, renk = 'text-slate-500 dark:text-slate-400') {
    el('statusText').className = `text-center text-sm font-semibold mb-4 min-h-[20px] ${renk}`;
    el('statusText').textContent = metin;
}

// ── STOKTA ARAMA ── kriter: { barkod } veya { q }
async function stokSorgula(kriter) {
    durumYaz(`🔍 "${kriter.barkod || kriter.q}" aranıyor...`, 'text-blue-600 dark:text-blue-400');
    el('resultCard').classList.add('hidden');
    try {
        const res = await fetch('ajax.php?islem=barkodla_stok_bul&' + new URLSearchParams(kriter));
        const urunler = await res.json();
        if (!Array.isArray(urunler)) throw new Error('Beklenmeyen yanıt');
        if (!urunler.length) {
            durumYaz('⚠️ Stokta eşleşen ürün bulunamadı.', 'text-amber-600 dark:text-amber-400');
            return;
        }
        durumYaz(urunler.length === 50 ? 'İlk 50 sonuç gösteriliyor, aramayı daraltabilirsiniz.' : '');
        el('urunAdetSayisi').textContent = urunler.length;
        el('productList').innerHTML = urunler.map(urunKarti).join('');
        el('resultCard').classList.remove('hidden');
    } catch (e) {
        console.error(e);
        durumYaz('Sunucuyla bağlantı kurulamadı.', 'text-red-500');
    }
}

function sktMetni(tarih) {
    if (!tarih) return '<span class="text-xs text-slate-400 italic">SKT Yok</span>';
    const [y, a, g] = tarih.split('-').map(Number);
    const fark = Math.round((new Date(y, a - 1, g) - new Date().setHours(0, 0, 0, 0)) / 86400000);
    const renk = fark < 0 ? 'text-red-600 dark:text-red-400 font-bold' : fark <= 7 ? 'text-orange-600 dark:text-orange-400 font-bold' : 'text-green-600 dark:text-green-400';
    const bilgi = fark < 0 ? `${-fark} gün geçti` : fark === 0 ? 'bugün' : `${fark} gün kaldı`;
    return `<span class="text-xs ${renk}">SKT: ${escHtml(tarih.split('-').reverse().join('.'))} (${bilgi})</span>`;
}

function urunKarti(u) {
    const id = escHtml(u.id);
    const konum = [u.city_name, u.loc_name, u.room_name, u.cab_name].filter(Boolean).join(' › ');
    const acik = u.is_opened == 1;
    return `
        <div id="urun_satir_${id}" data-id="${id}" data-ad="${escHtml(u.name)}" data-birim="${escHtml(u.unit)}" data-mevcut="${parseFloat(u.quantity)}"
            class="urun-karti bg-white dark:bg-slate-800 p-4 rounded-xl border border-slate-200 dark:border-slate-700 shadow-sm flex flex-col sm:flex-row justify-between items-start sm:items-center gap-3 transition ${acik ? 'border-l-4 border-l-amber-500' : ''}">
            <div class="space-y-1.5 flex-1 min-w-0">
                <div class="flex items-center gap-1.5 flex-wrap">
                    ${u.product_type ? `<span class="text-[11px] text-indigo-600 dark:text-indigo-400 bg-indigo-50 dark:bg-indigo-900/30 font-semibold px-2 py-0.5 rounded">🏷️ ${escHtml(u.product_type)}</span>` : ''}
                    <span class="font-bold text-slate-800 dark:text-white text-base">${escHtml(u.name)}</span>
                    ${u.brand ? `<span class="text-xs text-slate-400">(${escHtml(u.brand)})</span>` : ''}
                </div>
                <div class="flex items-center gap-2 flex-wrap">
                    ${acik ? '<span class="bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300 text-[11px] font-bold px-2 py-0.5 rounded border border-amber-300 dark:border-amber-700">⚠️ Açık Paket (Önce Bitir)</span>' : ''}
                    ${sktMetni(u.expiry_date)}
                </div>
                <div class="text-xs text-slate-500 dark:text-slate-400">📍 ${escHtml(konum)}</div>
                <div class="text-xs text-slate-600 dark:text-slate-300">📊 Kalan Stok: <span class="kalan-miktar text-blue-600 dark:text-blue-400 font-black text-sm">${parseFloat(u.quantity)} ${escHtml(u.unit)}</span></div>
            </div>
            <div class="flex items-center gap-2 w-full sm:w-auto shrink-0">
                <button type="button" class="btn-hizli-tuket flex-1 sm:flex-none bg-red-600 hover:bg-red-700 disabled:opacity-50 text-white px-4 py-2.5 rounded-lg text-xs font-bold transition shadow-sm whitespace-nowrap">Tüket (-1)</button>
                <button type="button" class="btn-ozel-tuket bg-slate-100 hover:bg-slate-200 dark:bg-slate-700 dark:hover:bg-slate-600 disabled:opacity-50 text-slate-700 dark:text-white px-2.5 py-2.5 rounded-lg text-xs font-bold transition border border-slate-200 dark:border-slate-600 whitespace-nowrap" title="Farklı miktar tüket">✎ Miktar</button>
            </div>
        </div>`;
}

// ── STOKTAN DÜŞME ──
async function stoktanDus(kart, adet) {
    const dugmeler = kart.querySelectorAll('button');
    dugmeler.forEach(b => { b.disabled = true; }); // Çift dokunmayı önle
    try {
        const sonuc = await ajaxGonder('hizli_tuket', { id: kart.dataset.id, adet });
        if (!sonuc.success) {
            dugmeler.forEach(b => { b.disabled = false; });
            Swal.fire('Hata', sonuc.error || 'İşlem başarısız.', 'error');
            return;
        }
        kartiGuncelle(kart, sonuc);
        tuketimBildirimi(sonuc, geri => kartiGuncelle(kart, geri));
    } catch (e) {
        console.error(e);
        dugmeler.forEach(b => { b.disabled = false; });
        Swal.fire('Hata', 'Bağlantı hatası oluştu.', 'error');
    }
}

// Kalan miktarı yazar; stok bitince düğmeler kapanır
function kartiGuncelle(kart, data) {
    const miktar = parseFloat(data.yeni_miktar);
    kart.dataset.mevcut = miktar;
    kart.querySelector('.kalan-miktar').textContent = `${miktar} ${data.birim}`;
    kart.classList.toggle('opacity-50', miktar <= 0);
    kart.querySelectorAll('button').forEach(b => { b.disabled = miktar <= 0; });
    kart.querySelector('.btn-hizli-tuket').textContent = miktar <= 0 ? '✅ Bitti' : 'Tüket (-1)';
}

async function ozelMiktar(kart) {
    const { ad, birim, mevcut } = kart.dataset;
    const koyu = document.documentElement.classList.contains('dark');
    const { value: adet } = await Swal.fire({
        titleText: ad, input: 'number', inputLabel: `Kaç ${escHtml(birim)} tüketildi? (Mevcut: ${escHtml(mevcut)})`, inputValue: 1,
        inputAttributes: { min: 0.01, max: mevcut, step: 0.01 },
        showCancelButton: true, confirmButtonText: 'Tüket', cancelButtonText: 'İptal', confirmButtonColor: '#dc2626',
        background: koyu ? '#1e293b' : '#fff', color: koyu ? '#fff' : '#0f172a'
    });
    if (parseFloat(adet) > 0) stoktanDus(kart, adet);
}

// ── KAMERA ──
async function kameraAc() {
    el('scannerContainer').classList.remove('hidden');
    el('kameraBtnMetin').textContent = 'Kapat';
    durumYaz('Kamera başlatılıyor...');
    const ayar = { fps: 10, qrbox: { width: 250, height: 160 } };
    const okundu = kod => { kameraKapat(); el('barcodeInput').value = kod; stokSorgula({ barkod: kod }); };
    html5QrCode = new Html5Qrcode('reader');
    try {
        try {
            await html5QrCode.start({ facingMode: 'environment' }, ayar, okundu, () => {});
        } catch (e) {
            // Arka kamera doğrudan açılamazsa listeden seç
            const kameralar = await Html5Qrcode.getCameras();
            if (!kameralar.length) throw new Error('Cihazda kamera bulunamadı.');
            const arka = kameralar.find(k => /back|arka/i.test(k.label)) || kameralar[0];
            await html5QrCode.start(arka.id, ayar, okundu, () => {});
        }
        durumYaz('');
    } catch (e) {
        kameraKapat();
        durumYaz('Kamera açılamadı: ' + (e.message || e), 'text-red-500');
    }
}

function kameraKapat() {
    if (html5QrCode) {
        const k = html5QrCode;
        html5QrCode = null;
        try { k.stop().catch(() => {}); } catch (e) { /* kamera hiç başlamamış */ }
    }
    el('scannerContainer').classList.add('hidden');
    el('kameraBtnMetin').textContent = 'Kamera';
}

// ── OLAYLAR ──
function ara(girdiId, alan) {
    const deger = el(girdiId).value.trim();
    if (deger) stokSorgula({ [alan]: deger }); else el(girdiId).focus();
}
el('btnKameraToggle').addEventListener('click', () => { if (html5QrCode) { kameraKapat(); durumYaz(''); } else kameraAc(); });
el('btnKameraKapat').addEventListener('click', () => { kameraKapat(); durumYaz(''); });
[['barcodeInput', 'btnBarkodSorgula', 'barkod'], ['nameSearchInput', 'btnIsimAra', 'q']].forEach(([girdi, dugme, alan]) => {
    el(dugme).addEventListener('click', () => ara(girdi, alan));
    el(girdi).addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); ara(girdi, alan); } });
});
el('productList').addEventListener('click', e => {
    const kart = e.target.closest('.urun-karti');
    if (e.target.closest('.btn-hizli-tuket')) stoktanDus(kart, 1);
    else if (e.target.closest('.btn-ozel-tuket')) ozelMiktar(kart);
});
