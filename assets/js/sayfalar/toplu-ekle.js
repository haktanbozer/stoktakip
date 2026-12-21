// toplu-ekle.js - Toplu ürün ekleme tablosu ve barkod okuyucu
// Sunucudan gelen veriler sayfadaki SAYFA nesnesindedir.

// Veritabanı Haritaları
const KATEGORI_HARITASI = SAYFA.kategoriler;
const TIP_HARITASI      = SAYFA.tipler;
const BIRIMLER          = ['Adet', 'Paket', 'Kg', 'Litre'];

let satirSayaci       = 0;
let currentDolaplar   = []; // Odadaki dolaplar listesi [{id, name}]
let currentGlobalCab  = '';
let currentGlobalCabName = '';

// ── YENİ SATIR EKLEME FONKSİYONU ──
function satirEkle(varsayilanlar = {}) {
    satirSayaci++;
    const n = satirSayaci;

    const ad       = varsayilanlar.ad || '';
    const marka    = varsayilanlar.marka || '';
    const miktar   = varsayilanlar.miktar || 1;
    const birim    = varsayilanlar.birim || 'Adet';
    const skt      = varsayilanlar.skt || '';
    const barkod   = varsayilanlar.barkod || '';
    const kat      = varsayilanlar.kategori || '';
    const altKat   = varsayilanlar.alt_kategori || '';
    const cabId    = varsayilanlar.dolap_id || currentGlobalCab || '';

    // Kategori seçenekleri
    const katKeys = Object.keys(KATEGORI_HARITASI);
    const katOpts = katKeys.map(k => `<option value="${escHtml(k)}" ${k === kat ? 'selected' : ''}>${escHtml(k)}</option>`).join('');

    // Birim seçenekleri
    const birimOpts = BIRIMLER.map(b => `<option value="${b}" ${b === birim ? 'selected' : ''}>${b}</option>`).join('');

    // Dolap seçenekleri
    let dolapOpts = '<option value="">Dolap Seç...</option>';
    if (currentDolaplar.length > 0) {
        dolapOpts = currentDolaplar.map(d => `<option value="${escHtml(d.id)}" ${d.id === cabId ? 'selected' : ''}>${escHtml(d.name)}</option>`).join('');
    } else if (cabId) {
        dolapOpts = `<option value="${escHtml(cabId)}" selected>${escHtml(currentGlobalCabName || 'Seçili Dolap')}</option>`;
    }

    const tr = document.createElement('tr');
    tr.id = `satir_${n}`;
    tr.className = 'hover:bg-slate-50 dark:hover:bg-slate-700/30 transition-colors group';
    tr.innerHTML = `
        <td class="p-3 text-center font-bold text-slate-400">
            ${n}
        </td>

        <td class="p-3 space-y-1.5">
            <select id="kat_${n}" name="category[]" data-satir="${n}" class="kat-select w-full p-1.5 border rounded-lg text-xs bg-white dark:bg-slate-700 dark:border-slate-600 dark:text-white focus:ring-1 focus:ring-blue-500 outline-none transition">
                <option value="">Kategori Seç...</option>
                ${katOpts}
            </select>
            <select id="alt_kat_${n}" name="sub_category[]" data-satir="${n}" class="alt-kat-select w-full p-1.5 border rounded-lg text-xs bg-slate-50 dark:bg-slate-700/60 dark:border-slate-600 dark:text-white focus:ring-1 focus:ring-blue-500 outline-none transition">
                <option value="">Cins / Alt Kategori</option>
            </select>
        </td>

        <td class="p-3 space-y-1.5">
            <input type="text" id="barkod_input_${n}" name="barcode[]" value="${escHtml(barkod)}" placeholder="Barkod girin..." 
                class="w-full p-1.5 border rounded-lg text-xs dark:bg-slate-700 dark:border-slate-600 dark:text-white focus:ring-1 focus:ring-blue-500 outline-none transition"
                data-satir="${n}">
            <div class="flex items-center gap-1.5">
                <button type="button" class="btn-kamera-ac flex-1 py-1 px-2 bg-indigo-50 dark:bg-indigo-900/30 text-indigo-600 dark:text-indigo-400 hover:bg-indigo-100 dark:hover:bg-indigo-900/50 rounded-md transition text-[11px] font-bold flex items-center justify-center gap-1 shadow-sm border border-indigo-200 dark:border-indigo-800" 
                    data-satir="${n}" title="Kamera ile Barkod Tara">
                    <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 7V5a2 2 0 0 1 2-2h2M17 3h2a2 2 0 0 1 2 2v2M21 17v2a2 2 0 0 1-2 2h-2M7 21H5a2 2 0 0 1-2-2v-2"/><line x1="8" y1="12" x2="16" y2="12"/><line x1="12" y1="8" x2="12" y2="16"/></svg>
                    <span>Kamera</span>
                </button>
                <button type="button" class="btn-barkod-sorgula flex-1 py-1 px-2 bg-blue-50 dark:bg-blue-900/30 text-blue-600 dark:text-blue-400 hover:bg-blue-100 dark:hover:bg-blue-900/50 rounded-md transition text-[11px] font-bold flex items-center justify-center gap-1 shadow-sm border border-blue-200 dark:border-blue-800" 
                    data-satir="${n}" title="Barkodu Sorgula">
                    <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
                    <span>Sorgula</span>
                </button>
            </div>
            <div id="barkod_msg_${n}" class="text-[10px] font-bold hidden truncate"></div>
        </td>

        <td class="p-3">
            <div class="flex items-center gap-1">
                <input type="text" id="marka_${n}" name="brand[]" value="${escHtml(marka)}" placeholder="Marka..."
                    class="w-full p-1.5 border rounded-lg text-xs dark:bg-slate-700 dark:border-slate-600 dark:text-slate-300 focus:ring-1 focus:ring-blue-500 outline-none transition">
                <button type="button" data-marka-acik="marka_${n}"
                    class="text-[10px] bg-slate-100 hover:bg-slate-200 dark:bg-slate-700 dark:hover:bg-slate-600 text-slate-600 dark:text-slate-300 px-1.5 py-1.5 rounded border dark:border-slate-600 transition whitespace-nowrap" title="Açık / Markasız Yap">
                    Açık
                </button>
            </div>
        </td>

        <td class="p-3">
            <input type="text" id="urun_ad_${n}" name="urunler[]" value="${escHtml(ad)}" placeholder="Ürün adı (Örn: Kaşar 400g) *" required
                class="w-full p-1.5 border rounded-lg text-xs font-semibold dark:bg-slate-700 dark:border-slate-600 dark:text-white focus:ring-1 focus:ring-blue-500 outline-none transition">
        </td>

        <td class="p-3 space-y-1.5">
            <input type="number" name="quantity[]" value="${miktar}" min="0.01" step="0.01" required
                class="w-full p-1.5 border rounded-lg text-xs text-center font-bold dark:bg-slate-700 dark:border-slate-600 dark:text-white focus:ring-1 focus:ring-blue-500 outline-none transition">
            <select id="birim_${n}" name="unit[]" class="w-full p-1.5 border rounded-lg text-xs bg-white dark:bg-slate-700 dark:border-slate-600 dark:text-white">
                ${birimOpts}
            </select>
        </td>

        <td class="p-3 space-y-1.5">
            <input type="date" id="skt_${n}" name="expiry_date[]" value="${skt}"
                class="w-full p-1.5 border border-red-200 dark:border-red-900/40 rounded-lg text-xs dark:bg-slate-700 dark:text-white focus:ring-1 focus:ring-red-400 outline-none transition min-w-[130px]">
            <input type="hidden" id="is_suresiz_${n}" name="is_suresiz[]" value="0">
            <label class="flex items-center gap-1.5 text-[11px] text-slate-500 dark:text-slate-400 font-semibold cursor-pointer">
                <input type="checkbox" id="no_skt_${n}" data-satir="${n}" class="no-skt-checkbox rounded text-blue-600 w-3.5 h-3.5">
                <span>Süresiz / SKT Yok</span>
            </label>
        </td>

        <td class="p-3">
            <select id="cab_${n}" name="cabinet_id[]" required class="w-full p-1.5 border rounded-lg text-xs bg-white dark:bg-slate-700 dark:border-slate-600 dark:text-white">
                ${dolapOpts}
            </select>
        </td>

        <td class="p-3 text-center">
            <button type="button" class="btn-satir-sil text-slate-400 hover:text-red-500 hover:bg-red-50 dark:hover:bg-red-900/30 p-1.5 rounded-lg transition" data-id="${n}" title="Satırı Sil">
                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>
            </button>
        </td>
    `;

    document.getElementById('satirListesi').appendChild(tr);

    // Kategori varsa alt kategorileri doldur
    if (kat) {
        kategoriDegisti(n, altKat);
    }

    satirSayisiniGuncelle();
}

// ── ÇOKLU SATIR EKLEME ──
function topluSatirEkle(adet = 5) {
    for (let i = 0; i < adet; i++) {
        satirEkle();
    }
}

// ── BOŞ SATIRLARI TEMİZLE ──
function bosSatirlariTemizle() {
    const satirlar = document.querySelectorAll('#satirListesi tr');
    let silinen = 0;
    satirlar.forEach(tr => {
        const input = tr.querySelector('[name="urunler[]"]');
        if (input && !input.value.trim() && satirlar.length - silinen > 1) {
            tr.remove();
            silinen++;
        }
    });
    satirSayisiniGuncelle();
}

function satirSayisiniGuncelle() {
    const sayi = document.querySelectorAll('#satirListesi tr').length;
    const badge = document.getElementById('toplamSatirSayisi');
    if (badge) badge.textContent = sayi + ' satır';
}

function satirSil(n) {
    const el = document.getElementById(`satir_${n}`);
    if (el) {
        const total = document.querySelectorAll('#satirListesi tr').length;
        if (total > 1) {
            el.remove();
        } else {
            // Tek satır kaldıysa içeriğini temizle
            el.querySelectorAll('input').forEach(i => i.value = '');
        }
        satirSayisiniGuncelle();
    }
}

// ── KATEGORİ DEĞİŞİNCE ALT KATEGORİLERİ DOLDUR ──
function kategoriDegisti(n, seciliAltKat = '') {
    const katSelect = document.getElementById(`kat_${n}`);
    const altKatSelect = document.getElementById(`alt_kat_${n}`);
    if (!katSelect || !altKatSelect) return;

    const kat = katSelect.value;
    altKatSelect.innerHTML = '<option value="">Cins / Alt Kategori</option>';

    if (kat && KATEGORI_HARITASI[kat]) {
        KATEGORI_HARITASI[kat].forEach(sub => {
            const opt = document.createElement('option');
            opt.value = sub;
            opt.textContent = sub;
            if (seciliAltKat && seciliAltKat.toLowerCase() === sub.toLowerCase()) {
                opt.selected = true;
            }
            altKatSelect.appendChild(opt);
        });
    }

    if (seciliAltKat) {
        altKategoriDegisti(n);
    }
}

// ── CİNS / ALT KATEGORİ DEĞİŞİNCE BİRİMİ OTOMATİK SEÇ ──
function altKategoriDegisti(n) {
    const altKatSelect = document.getElementById(`alt_kat_${n}`);
    const birimSelect   = document.getElementById(`birim_${n}`);
    const urunAdInput   = document.getElementById(`urun_ad_${n}`);
    if (!altKatSelect) return;

    const sub = altKatSelect.value.trim();
    if (urunAdInput && !urunAdInput.value && sub) {
        urunAdInput.placeholder = "Örn: " + sub;
    }

    if (!birimSelect) return;

    if (sub && TIP_HARITASI[sub]) {
        birimSelect.value = TIP_HARITASI[sub].default_unit || 'Adet';
    } else if (sub) {
        // Akıllı varsayım
        if (/(Makarna|Bisküvi|Cips|Çikolata|Gofret|Kraker|Tablet|Mendil|Bez|Poşet|Streç|Folyo|Kağıt|Pil|Bant|Yufka|Lavaş)/i.test(sub)) {
            birimSelect.value = 'Paket';
        } else if (/(Et|Kıyma|Kuşbaşı|Biftek|Tavuk|Hindi|Somon|Levrek|Peynir|Kaşar|Pirinç|Bulgur|Mercimek|Nohut|Fasulye|Un|Şeker|Tuz|Patates|Soğan|Meyve|Sebze)/i.test(sub)) {
            birimSelect.value = 'Kg';
        } else if (/(Damacana|Teneke Yağ|Ayçiçek|Zeytinyağı|Mısır Özü)/i.test(sub)) {
            birimSelect.value = 'Litre';
        } else {
            birimSelect.value = 'Adet';
        }
    }
}

// ── SÜRESİZ ÜRÜN TOGGLE ──
function suresizToggle(n) {
    const cb = document.getElementById(`no_skt_${n}`);
    const sktInput = document.getElementById(`skt_${n}`);
    const hiddenSuresiz = document.getElementById(`is_suresiz_${n}`);
    if (!cb || !sktInput) return;

    if (cb.checked) {
        sktInput.value = '';
        sktInput.readOnly = true;
        sktInput.classList.add('opacity-40', 'bg-slate-100', 'dark:bg-slate-900', 'cursor-not-allowed');
        if (hiddenSuresiz) hiddenSuresiz.value = '1';
    } else {
        sktInput.readOnly = false;
        sktInput.classList.remove('opacity-40', 'bg-slate-100', 'dark:bg-slate-900', 'cursor-not-allowed');
        if (hiddenSuresiz) hiddenSuresiz.value = '0';
    }
}

// ── BARKOD SORGULA (AKILLI ÜRÜN BULMA & OPEN FOOD FACTS) ──
async function barkodSorgula(n) {
    const barkodInput = document.getElementById(`barkod_input_${n}`);
    if (!barkodInput) return;
    const val = barkodInput.value.trim();
    if (!val || val.length < 3) return;

    const msgDiv = document.getElementById(`barkod_msg_${n}`);
    if (msgDiv) {
        msgDiv.className = 'text-[10px] text-blue-600 dark:text-blue-400 font-bold block mt-1';
        msgDiv.textContent = '🔍 Sistemde aranıyor...';
        msgDiv.classList.remove('hidden');
    }

    try {
        // 1. Önce Kendi Veritabanımıza Bak
        const localRes = await fetch(`ajax.php?islem=barkod_getir&barkod=${encodeURIComponent(val)}`);
        const localData = await localRes.json();

        if (localData && !localData.bulunamadi && localData.name) {
            const adInput = document.getElementById(`urun_ad_${n}`);
            const markaInput = document.getElementById(`marka_${n}`);
            const katSelect = document.getElementById(`kat_${n}`);
            const birimSelect = document.getElementById(`birim_${n}`);

            if (adInput) adInput.value = localData.name;
            if (markaInput && localData.brand) markaInput.value = localData.brand;
            if (birimSelect && localData.unit) birimSelect.value = localData.unit;

            if (katSelect && localData.category) {
                katSelect.value = localData.category;
                kategoriDegisti(n, localData.sub_category || localData.product_type || '');
            }

            if (msgDiv) {
                msgDiv.className = 'text-[10px] text-emerald-600 dark:text-emerald-400 font-bold block mt-1';
                msgDiv.textContent = `⚡ Sistemden: ${localData.name} ${localData.brand ? '— ' + localData.brand : ''}`;
                setTimeout(() => { if (msgDiv.textContent.includes('Sistemden')) msgDiv.classList.add('hidden'); }, 3500);
            }
            return;
        }

        // 2. Kendi sistemimizde yoksa Open Food Facts'e sor
        if (msgDiv) {
            msgDiv.className = 'text-[10px] text-indigo-600 dark:text-indigo-400 font-bold block mt-1';
            msgDiv.textContent = '🌍 Global veri (Open Food Facts) aranıyor...';
        }

        const res = await fetch(`https://world.openfoodfacts.org/api/v0/product/${encodeURIComponent(val)}.json`);
        const data = await res.json();

        if (data && data.status === 1 && data.product) {
            const p = data.product;
            const ad = p.product_name_tr || p.product_name || '';
            const marka = p.brands ? p.brands.split(',')[0].trim() : '';

            const adInput = document.getElementById(`urun_ad_${n}`);
            const markaInput = document.getElementById(`marka_${n}`);

            if (ad && adInput && !adInput.value) adInput.value = ad;
            if (marka && markaInput && !markaInput.value) markaInput.value = marka;

            if (msgDiv) {
                msgDiv.className = 'text-[10px] text-emerald-600 dark:text-emerald-400 font-bold block mt-1';
                msgDiv.textContent = `🌍 İnternetten: ${ad || marka}`;
                setTimeout(() => { if (msgDiv.textContent.includes('İnternetten')) msgDiv.classList.add('hidden'); }, 3500);
            }
        } else {
            if (msgDiv) {
                msgDiv.className = 'text-[10px] text-amber-600 dark:text-amber-400 font-bold block mt-1';
                msgDiv.textContent = '⚠️ Sistemde ve internette bulunamadı (manuel girin)';
                setTimeout(() => { if (msgDiv.textContent.includes('bulunamadı')) msgDiv.classList.add('hidden'); }, 3500);
            }
        }
    } catch (e) {
        if (msgDiv) {
            msgDiv.className = 'text-[10px] text-red-500 font-medium block mt-1';
            msgDiv.textContent = '❌ Bağlantı hatası oluştu';
            setTimeout(() => msgDiv.classList.add('hidden'), 2500);
        }
    }
}

// ── GLOBAL KONUM CASCADE ──
async function globalMekanYukle() {
    const cityId = document.getElementById('g_city').value;
    const locSel = document.getElementById('g_loc');
    locSel.innerHTML = '<option value="">Yükleniyor...</option>';
    locSel.disabled = true;
    document.getElementById('g_room').innerHTML = '<option value="">Önce mekan</option>';
    document.getElementById('g_room').disabled = true;
    document.getElementById('g_cab').innerHTML  = '<option value="">Önce oda</option>';
    document.getElementById('g_cab').disabled   = true;

    if (!cityId) { locSel.innerHTML = '<option value="">Önce şehir</option>'; return; }

    const data = await fetch(`ajax.php?islem=get_mekanlar&id=${cityId}`).then(r => r.json()).catch(() => []);
    locSel.innerHTML = '<option value="">Seçiniz...</option>';
    data.forEach(d => {
        const opt = document.createElement('option');
        opt.value = d.id;
        opt.textContent = d.name;
        locSel.appendChild(opt);
    });
    locSel.disabled = false;
    if (data.length === 1) { locSel.value = data[0].id; globalOdaYukle(); }
}

async function globalOdaYukle() {
    const locId = document.getElementById('g_loc').value;
    const roomSel = document.getElementById('g_room');
    roomSel.innerHTML = '<option value="">Yükleniyor...</option>';
    roomSel.disabled  = true;
    document.getElementById('g_cab').innerHTML = '<option value="">Önce oda</option>';
    document.getElementById('g_cab').disabled  = true;

    if (!locId) { roomSel.innerHTML = '<option value="">Önce mekan</option>'; return; }

    const data = await fetch(`ajax.php?islem=get_odalar&id=${locId}`).then(r => r.json()).catch(() => []);
    roomSel.innerHTML = '<option value="">Seçiniz...</option>';
    data.forEach(d => {
        const opt = document.createElement('option');
        opt.value = d.id;
        opt.textContent = d.name;
        roomSel.appendChild(opt);
    });
    roomSel.disabled = false;
    if (data.length === 1) { roomSel.value = data[0].id; globalDolapYukle(); }
}

async function globalDolapYukle() {
    const roomId = document.getElementById('g_room').value;
    const cabSel = document.getElementById('g_cab');
    cabSel.innerHTML = '<option value="">Yükleniyor...</option>';
    cabSel.disabled  = true;

    if (!roomId) { cabSel.innerHTML = '<option value="">Önce oda</option>'; return; }

    const data = await fetch(`ajax.php?islem=get_dolaplar&id=${roomId}`).then(r => r.json()).catch(() => []);
    currentDolaplar = data || [];

    cabSel.innerHTML = '<option value="">Dolap Seçiniz...</option>';
    currentDolaplar.forEach(d => {
        const opt = document.createElement('option');
        opt.value = d.id;
        opt.textContent = d.name;
        cabSel.appendChild(opt);
    });
    cabSel.disabled = false;

    // Satırlardaki dolap listelerini de güncelle
    satirDolaplariniGuncelle();

    if (currentDolaplar.length > 0) {
        cabSel.value = currentDolaplar[0].id;
        globalDolapSecildi();
    }
}

function globalDolapSecildi() {
    const cabSel = document.getElementById('g_cab');
    currentGlobalCab = cabSel.value;
    currentGlobalCabName = cabSel.options[cabSel.selectedIndex]?.text || '';
    const badge = document.getElementById('aktifDolapDurumu');
    if (badge) {
        badge.textContent = currentGlobalCabName ? `📍 ${currentGlobalCabName}` : 'Dolap Seçilmedi';
        badge.className = currentGlobalCabName 
            ? 'text-xs px-2.5 py-1 rounded bg-blue-100 dark:bg-blue-900/40 text-blue-700 dark:text-blue-300 font-bold'
            : 'text-xs px-2.5 py-1 rounded bg-slate-100 dark:bg-slate-700 text-slate-600 dark:text-slate-300 font-semibold';
    }
}

function satirDolaplariniGuncelle() {
    if (!currentDolaplar.length) return;
    document.querySelectorAll('[id^="cab_"]').forEach(sel => {
        const val = sel.value;
        sel.innerHTML = currentDolaplar.map(d => `<option value="${escHtml(d.id)}" ${d.id === (val || currentGlobalCab) ? 'selected' : ''}>${escHtml(d.name)}</option>`).join('');
    });
}

function hepsineUygula() {
    const cabId = document.getElementById('g_cab').value;
    if (!cabId) { 
        alert('Lütfen önce yukarıdaki konumdan bir dolap seçin!'); 
        return; 
    }

    currentGlobalCab = cabId;
    currentGlobalCabName = document.getElementById('g_cab').options[document.getElementById('g_cab').selectedIndex]?.text || '';

    document.querySelectorAll('[id^="cab_"]').forEach(el => {
        el.value = cabId;
    });

    const btn = document.getElementById('btnHepsineUygula');
    btn.textContent = `✅ "${currentGlobalCabName}" Tüm Satırlara Uygulandı`;
    btn.classList.replace('bg-blue-600', 'bg-green-600');
    setTimeout(() => {
        btn.textContent = '↓ Seçilen Dolabı Tüm Satırlara Uygula';
        btn.classList.replace('bg-green-600', 'bg-blue-600');
    }, 2000);
}

// ── EVENT DELEGATION VE BAŞLANGIÇ ──
document.addEventListener('DOMContentLoaded', () => {
    // İlk 3 satırı başlat
    satirEkle();
    satirEkle();
    satirEkle();

    // Satır Ekle Butonları
    const btnSatirEkle = document.getElementById('btnSatirEkle');
    if (btnSatirEkle) btnSatirEkle.addEventListener('click', () => satirEkle());

    document.querySelectorAll('[data-satir-ekle]').forEach(btn => {
        btn.addEventListener('click', () => topluSatirEkle(Number(btn.dataset.satirEkle)));
    });
    document.getElementById('btnBoslariSil').addEventListener('click', bosSatirlariTemizle);
    document.getElementById('btnBarkodKapat').addEventListener('click', barkodModalKapat);

    const btnHepsine = document.getElementById('btnHepsineUygula');
    if (btnHepsine) btnHepsine.addEventListener('click', hepsineUygula);

    // Cascade Selectler
    const gCity = document.getElementById('g_city');
    const gLoc  = document.getElementById('g_loc');
    const gRoom = document.getElementById('g_room');
    const gCab  = document.getElementById('g_cab');

    if (gCity) gCity.addEventListener('change', globalMekanYukle);
    if (gLoc)  gLoc.addEventListener('change', globalOdaYukle);
    if (gRoom) gRoom.addEventListener('change', globalDolapYukle);
    if (gCab)  gCab.addEventListener('change', globalDolapSecildi);

    // Tablo İçi Olay Delegasyonu (Delegated Events)
    const satirListesi = document.getElementById('satirListesi');
    
    satirListesi.addEventListener('click', function(e) {
        const btnSil = e.target.closest('.btn-satir-sil');
        if (btnSil) {
            satirSil(btnSil.getAttribute('data-id'));
            return;
        }

        const btnKamera = e.target.closest('.btn-kamera-ac');
        if (btnKamera) {
            satirKameraAc(btnKamera.getAttribute('data-satir'));
            return;
        }

        const btnSorgula = e.target.closest('.btn-barkod-sorgula');
        if (btnSorgula) {
            const satir = btnSorgula.getAttribute('data-satir');
            if (satir) barkodSorgula(satir);
            return;
        }
    });

    satirListesi.addEventListener('keydown', function(e) {
        if (e.key === 'Enter' && e.target && e.target.id && e.target.id.startsWith('barkod_input_')) {
            e.preventDefault();
            const satir = e.target.getAttribute('data-satir');
            if (satir) barkodSorgula(satir);
        }
    });

    satirListesi.addEventListener('change', function(e) {
        const target = e.target;
        const satir = target.getAttribute('data-satir');
        if (!satir) return;

        if (target.classList.contains('kat-select')) {
            kategoriDegisti(satir);
        } else if (target.classList.contains('alt-kat-select')) {
            altKategoriDegisti(satir);
        } else if (target.classList.contains('no-skt-checkbox')) {
            suresizToggle(satir);
        } else if (target.id && target.id.startsWith('barkod_input_')) {
            barkodSorgula(satir);
        }
    });

    // Barkod Modal Dışına ve Escape Tuşuna Tıklama ile Kapatma
    const bModal = document.getElementById('barkodModal');
    if (bModal) {
        bModal.addEventListener('click', function(e) {
            if (e.target === this) barkodModalKapat();
        });
    }
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') barkodModalKapat();
    });

    // Otomatik konum cascade başlat
    if (gCity && gCity.value) {
        globalMekanYukle();
    }
});

// Form gönderilirken en az 1 satırın dolu olduğunu doğrula
document.getElementById('topluForm').addEventListener('submit', function(e) {
    const satirlar = document.querySelectorAll('[name="urunler[]"]');
    let dolu = 0;
    satirlar.forEach(s => { if (s.value.trim()) dolu++; });
    if (dolu === 0) {
        e.preventDefault();
        alert('Lütfen en az bir ürün adı girin!');
    }
});

// ── BARKOD KAMERA FONKSİYONLARI ──
let html5QrCode = null;
let currentBarkodRow = null;

function satirKameraAc(n) {
    currentBarkodRow = n;
    const modal = document.getElementById('barkodModal');
    if (modal) modal.classList.remove('hidden');
    
    document.getElementById('barkodSonucMetni').innerHTML = 'Kameralar taranıyor... <br><span class="text-[10px]">(Tarayıcı izin penceresi çıkarsa onaylayın)</span>';
    
    if (typeof Html5Qrcode === 'undefined') {
        document.getElementById('barkodSonucMetni').textContent = 'Kamera kütüphanesi yüklenemedi.';
        return;
    }

    if (html5QrCode) {
        try { html5QrCode.stop().catch(() => {}); } catch(e) {}
    }

    html5QrCode = new Html5Qrcode("barkodReader");
    const scanConfig = { fps: 10, qrbox: { width: 250, height: 150 } };
    const onScanSuccess = (decodedText) => {
        barkodModalKapat();
        const input = document.getElementById('barkod_input_' + currentBarkodRow);
        if (input) {
            input.value = decodedText;
            barkodSorgula(currentBarkodRow);
        }
    };

    // 1. Mobilde doğrudan arka kamerayı (environment) açmayı dene
    html5QrCode.start({ facingMode: "environment" }, scanConfig, onScanSuccess, () => {})
        .catch(() => {
            // 2. Olmazsa cihaz kameralarını listeleyip arka veya ilk kamerayı seç
            return Html5Qrcode.getCameras().then(devices => {
                if (devices && devices.length) {
                    let cameraId = devices[0].id;
                    for (let i = 0; i < devices.length; i++) {
                        const lbl = (devices[i].label || '').toLowerCase();
                        if (lbl.includes('back') || lbl.includes('arka')) {
                            cameraId = devices[i].id;
                            break;
                        }
                    }
                    return html5QrCode.start(cameraId, scanConfig, onScanSuccess, () => {});
                }
                throw new Error('Kamera bulunamadı!');
            });
        })
        .catch(err => {
            const sp = document.createElement('span');
            sp.className = 'text-red-500 font-bold';
            sp.textContent = 'Kamera Başlatılamadı: ' + String(err.message || err);
            document.getElementById('barkodSonucMetni').replaceChildren(sp);
        });
}

function barkodModalKapat() {
    if (html5QrCode) {
        try { html5QrCode.stop().then(() => { html5QrCode.clear(); }).catch(e => {}); } catch(e) {}
    }
    const modal = document.getElementById('barkodModal');
    if (modal) modal.classList.add('hidden');
}
