// urun-duzenle.js - Ürün düzenleme formu
// Sunucudan gelen veriler sayfadaki SAYFA nesnesindedir.

document.addEventListener('DOMContentLoaded', () => { 
    const olaylar = {
        city: fetchMekanlar, location: fetchOdalar, room: fetchDolaplar, cabinet: () => checkCabinetType(),
        category: fetchSubCategories, sub_category: onAltKategoriSecildi, no_skt: toggleSKT, is_opened: toggleOpenedDate
    };
    Object.entries(olaylar).forEach(([id, fn]) => document.getElementById(id).addEventListener('change', () => fn()));

    const currentShelf = SAYFA.raf;
    if(document.getElementById('cabinet').value) {
        checkCabinetType(currentShelf);
    }
});

function toggleSKT() { 
    const c = document.getElementById('no_skt'); 
    const i = document.getElementById('expiry_date'); 
    if(c.checked){ i.value = ''; i.disabled = true; } else { i.disabled = false; } 
}

function toggleOpenedDate() {
    const c = document.getElementById('is_opened');
    const box = document.getElementById('opened_date_container');
    const input = document.getElementById('opened_at');
    if (c.checked) {
        box.classList.remove('hidden');
        if (!input.value) {
            input.value = new Date().toISOString().split('T')[0];
        }
    } else {
        box.classList.add('hidden');
        input.value = '';
    }
}

async function fetchData(action, param = '') { 
    const p = action === 'get_alt_kategoriler' ? `name=${encodeURIComponent(param)}` : `id=${encodeURIComponent(param)}`; 
    try {
        const res = await fetch(`ajax.php?islem=${action}&${p}`); 
        return await res.json(); 
    } catch(e) {
        console.error("Veri çekme hatası:", e);
        return [];
    }
}

async function fetchMekanlar() { 
    const c = document.getElementById('city').value; 
    const l = document.getElementById('location'); 
    l.innerHTML = '<option>Yükleniyor...</option>'; 
    l.classList.remove('ring-2', 'ring-rose-500', '!border-rose-500');
    
    const r = document.getElementById('room');
    const cb = document.getElementById('cabinet');
    r.innerHTML = '<option value="">Önce Mekan Seçiniz</option>';
    r.classList.remove('ring-2', 'ring-rose-500', '!border-rose-500');
    cb.innerHTML = '<option value="">Önce Oda Seçiniz</option>';
    cb.classList.remove('ring-2', 'ring-rose-500', '!border-rose-500');
    
    const d = await fetchData('get_mekanlar', c); 
    l.innerHTML = '<option value="">Seçiniz...</option>'; 
    d.forEach(i => { const opt = document.createElement('option'); opt.value = i.id; opt.textContent = i.name; l.appendChild(opt); }); 
    if (d && d.length === 1) {
        l.value = d[0].id;
        await fetchOdalar();
    }
}

async function fetchOdalar() { 
    const c = document.getElementById('location').value; 
    const r = document.getElementById('room'); 
    r.classList.remove('ring-2', 'ring-rose-500', '!border-rose-500');
    
    if(!c) {
        r.innerHTML = '<option value="">Önce Mekan Seçiniz</option>';
        return;
    }

    r.innerHTML = '<option>Yükleniyor...</option>'; 
    const cb = document.getElementById('cabinet');
    cb.innerHTML = '<option value="">Önce Oda Seçiniz</option>';
    cb.classList.remove('ring-2', 'ring-rose-500', '!border-rose-500');
    
    const d = await fetchData('get_odalar', c); 
    r.innerHTML = '<option value="">Seçiniz...</option>'; 
    d.forEach(i => { const opt = document.createElement('option'); opt.value = i.id; opt.textContent = i.name; r.appendChild(opt); }); 
    if (d && d.length === 1) {
        r.value = d[0].id;
        await fetchDolaplar();
    }
}

async function fetchDolaplar() { 
    const c = document.getElementById('room').value; 
    const cb = document.getElementById('cabinet'); 
    cb.classList.remove('ring-2', 'ring-rose-500', '!border-rose-500');
    
    if(!c) {
        cb.innerHTML = '<option value="">Önce Oda Seçiniz</option>';
        return;
    }

    cb.innerHTML = '<option>Yükleniyor...</option>'; 
    const d = await fetchData('get_dolaplar', c); 
    cb.innerHTML = '<option value="">Seçiniz...</option>'; 
    d.forEach(i => { const opt = document.createElement('option'); opt.value = i.id; opt.textContent = i.name; cb.appendChild(opt); }); 
    if (d && d.length === 1) {
        cb.value = d[0].id;
        await checkCabinetType();
    }
}

async function fetchSubCategories() { 
    const c = document.getElementById('category').value; 
    const s = document.getElementById('sub_category'); 
    s.innerHTML = '<option>Yükleniyor...</option>'; 
    const d = await fetchData('get_alt_kategoriler', c); 
    s.innerHTML = '<option value="">Seçiniz...</option>'; 
    d.forEach(i => { const opt = document.createElement('option'); opt.value = i; opt.textContent = i; s.appendChild(opt); }); 
    onAltKategoriSecildi();
}

// ── ALT KATEGORİ KRİTİK EŞİK BAĞLANTISI ─────────────────────────────────
// Eşik cinsten geliyorsa ürüne özel kutu gizlenir; "Değiştir" bağlantısı cinsin satırına gider
function esikAlaniniGuncelle(tipId) {
    document.getElementById('urunEsikAlani').classList.toggle('hidden', !!tipId);
    const link = document.getElementById('esikDegistir');
    if (link) link.href = 'kategoriler.php' + (tipId ? '#tip-' + encodeURIComponent(tipId) : '');
}

async function onAltKategoriSecildi() {
    const cat = document.getElementById('category').value;
    const sub = document.getElementById('sub_category').value;
    const badge = document.getElementById('altKatKritikBadge');
    const hiddenType = document.getElementById('productTypeHidden');
    const hiddenId = document.getElementById('productTypeId');
    const hiddenMin = document.getElementById('minQuantityInput');
    const birimSel = document.getElementById('birimSelect');

    if (!sub) {
        if (badge) badge.classList.add('hidden');
        if (hiddenType) hiddenType.value = '';
        if (hiddenId) hiddenId.value = '';
        esikAlaniniGuncelle('');
        return;
    }

    if (hiddenType) hiddenType.value = sub;

    try {
        const res = await fetch(`ajax.php?islem=get_alt_kategori_bilgi&kategori=${encodeURIComponent(cat)}&alt_kategori=${encodeURIComponent(sub)}`);
        const data = await res.json();
        if (data) {
            if (hiddenId) hiddenId.value = data.id || '';
            esikAlaniniGuncelle(data.id);
            if (hiddenMin && data.id) hiddenMin.value = parseFloat(data.min_threshold ?? 1);
            const esikMiktarEl = document.getElementById('altKatEsikMiktar');
            const esikBirimEl = document.getElementById('altKatEsikBirim');
            if (esikMiktarEl) esikMiktarEl.textContent = parseFloat(data.min_threshold ?? 1);
            if (esikBirimEl) esikBirimEl.textContent = data.default_unit || 'Adet';
            if (badge) badge.classList.toggle('hidden', !data.id);

            if (data.default_unit && birimSel && !birimSel.value) {
                birimSel.value = data.default_unit;
            }
        }
    } catch (e) {
        console.error('Alt kategori eşik bilgisi alınamadı:', e);
    }
}

document.addEventListener('DOMContentLoaded', () => {
    // Sayfa açıldığında mevcut alt kategorinin eşiğini yükle
    onAltKategoriSecildi();

    // Form Gönderiminde Konum Doğrulaması (Client-side validation)
    const duzenleFormu = document.getElementById('duzenleFormu');
    if (duzenleFormu) {
        duzenleFormu.addEventListener('submit', function(e) {
            const cityEl = document.getElementById('city');
            const locEl  = document.getElementById('location');
            const roomEl = document.getElementById('room');
            const cabEl  = document.getElementById('cabinet');

            // Hata stillerini temizle
            [cityEl, locEl, roomEl, cabEl].forEach(el => {
                if (el) el.classList.remove('ring-2', 'ring-rose-500', '!border-rose-500');
            });

            let missingEl = null;
            let missingName = '';

            if (!cityEl || !cityEl.value) {
                missingEl = cityEl;
                missingName = 'Şehir';
            } else if (!locEl || !locEl.value || locEl.disabled) {
                missingEl = locEl;
                missingName = 'Mekan (Ev/Depo)';
            } else if (!roomEl || !roomEl.value || roomEl.disabled) {
                missingEl = roomEl;
                missingName = 'Oda';
            } else if (!cabEl || !cabEl.value || cabEl.disabled) {
                missingEl = cabEl;
                missingName = 'Dolap';
            }

            if (missingEl) {
                e.preventDefault();
                e.stopPropagation();

                // Hatalı alanı görsel olarak belirginleştir
                missingEl.classList.add('ring-2', 'ring-rose-500', '!border-rose-500');

                // Konum kartına yumuşak kaydır
                const konumKarti = document.getElementById('konumKarti');
                if (konumKarti) {
                    konumKarti.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }

                if (!missingEl.disabled) {
                    missingEl.focus();
                }

                if (typeof Swal !== 'undefined') {
                    Swal.fire({
                        icon: 'warning',
                        title: 'Konum Bilgisi Eksik!',
                        html: `Ürünü kaydetmeden önce lütfen <b>${missingName}</b> seçimini yapın.<br><span class="text-xs text-slate-500 dark:text-slate-400 mt-2 block">Stok ve son kullanma tarihi takibinin doğru çalışabilmesi için konum adımları (Şehir, Mekan, Oda, Dolap) zorunludur.</span>`,
                        confirmButtonColor: '#4f46e5',
                        confirmButtonText: 'Tamam, Seçeceğim'
                    });
                } else {
                    alert(`Lütfen geçerli bir ${missingName} seçin.`);
                }
                return false;
            }
        });

        // Seçim yapıldığında kırmızı çerçeveyi temizle
        const cityEl = document.getElementById('city');
        const locEl  = document.getElementById('location');
        const roomEl = document.getElementById('room');
        const cabEl  = document.getElementById('cabinet');
        [cityEl, locEl, roomEl, cabEl].forEach(el => {
            if (el) {
                el.addEventListener('change', function() {
                    this.classList.remove('ring-2', 'ring-rose-500', '!border-rose-500');
                });
            }
        });
    }
});

async function checkCabinetType(cur = null) {
    const cid = document.getElementById('cabinet').value; 
    const container = document.getElementById('shelf_container');
    const sel = document.getElementById('shelf_location'); 
    
    if(!cid) {
        container.classList.add('hidden');
        return;
    }
    
    const data = await fetchData('get_dolap_detay', cid);
    
    container.classList.remove('hidden'); 
    sel.innerHTML = '';
    
    if(cur) sel.innerHTML = `<option value="${escHtml(cur)}" selected>${escHtml(cur)}</option><option disabled>---</option>`;
    
    if(data.type && data.type.includes('Buzdolabı')) { 
        container.classList.remove('hidden');
        ['Soğutucu','Dondurucu'].forEach(o => {
            if(o != cur) { const opt = document.createElement('option'); opt.value = o; opt.textContent = o; sel.appendChild(opt); }
        }); 
    } else { 
        container.classList.add('hidden');
        if('Genel' != cur && '' != cur && null != cur) { 
            const opt = document.createElement('option'); opt.value = cur; opt.textContent = cur; sel.appendChild(opt); 
        } else {
            sel.innerHTML = '<option value="">Genel</option>';
        }
    }
}
