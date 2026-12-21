// urun-ekle.js - Tekli ürün ekleme formu ve barkod okuyucu
// Sunucudan gelen veriler sayfadaki SAYFA nesnesindedir.

function toggleSKT() {
    const checkbox = document.getElementById('no_skt');
    const input    = document.getElementById('expiry_date');
    if (checkbox.checked) {
        input.value    = '';
        input.disabled = true;
        input.required = false;
    } else {
        input.disabled = false;
        input.required = true;
    }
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

let targetLocId = SAYFA.konum.location;
let targetRoomId = SAYFA.konum.room;
let targetCabId = SAYFA.konum.cabinet;

document.addEventListener('DOMContentLoaded', () => { 
    const citySelect = document.getElementById('city');
    const locSelect  = document.getElementById('location');
    const roomSelect = document.getElementById('room');
    const cabSelect  = document.getElementById('cabinet');
    const catSelect  = document.getElementById('category');

    // Son kullanılan dolap (bu cihazda, kullanıcı bazında) hatırlanır
    const KONUM_ANAHTARI = 'sonKonum:' + SAYFA.kullanici;
    const AKTIF_SEHIR = SAYFA.aktifSehir;
    let hatirlanan = null;
    if (!targetCabId) {
        try { hatirlanan = JSON.parse(localStorage.getItem(KONUM_ANAHTARI)); } catch (e) { /* bozuk kayıt: yok say */ }
        const sehirUygun = hatirlanan && (!AKTIF_SEHIR || AKTIF_SEHIR === hatirlanan.city)
            && [...citySelect.options].some(o => o.value === hatirlanan.city);
        if (sehirUygun) {
            citySelect.value = hatirlanan.city;
            targetLocId = hatirlanan.location; targetRoomId = hatirlanan.room; targetCabId = hatirlanan.cabinet;
        } else {
            hatirlanan = null;
        }
    }

    if (citySelect && citySelect.value) {
        fetchMekanlar().then(() => {
            // Dolap hâlâ varsa kutuları gizleyip özetini göster
            if (!hatirlanan || cabSelect.value !== hatirlanan.cabinet) return;
            const raf = document.getElementById('shelf_location');
            if ([...raf.options].some(o => o.value === hatirlanan.shelf)) raf.value = hatirlanan.shelf;
            const ad = sel => sel.options[sel.selectedIndex].textContent.trim();
            document.getElementById('konumOzetiMetin').textContent = [citySelect, locSelect, roomSelect, cabSelect].map(ad).join(' › ');
            konumOzetiGoster(true);
        });
    }

    function konumOzetiGoster(ozet) {
        document.getElementById('konumOzeti').classList.toggle('hidden', !ozet);
        document.getElementById('konumSecimi').classList.toggle('hidden', ozet);
        document.getElementById('konumZorunlu').classList.toggle('hidden', ozet);
    }
    document.getElementById('btnKonumDegistir').addEventListener('click', () => konumOzetiGoster(false));

    // Dokunmatik olmayan cihazlarda imleç doğrudan barkoda gelir (el tipi okuyucu için)
    if (window.matchMedia('(pointer: fine)').matches) document.getElementById('barcodeInput').focus();

    if (citySelect)  citySelect.addEventListener('change', fetchMekanlar);
    if (locSelect)   locSelect.addEventListener('change',  fetchOdalar);
    if (roomSelect)  roomSelect.addEventListener('change', fetchDolaplar);
    if (cabSelect)   cabSelect.addEventListener('change',  checkCabinetType);
    if (catSelect)   catSelect.addEventListener('change',  fetchSubCategories);

    // Form Gönderiminde Konum Doğrulaması (Client-side validation)
    const kayitFormu = document.getElementById('kayitFormu');
    if (kayitFormu) {
        kayitFormu.addEventListener('submit', function(e) {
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

            try {
                localStorage.setItem(KONUM_ANAHTARI, JSON.stringify({
                    city: cityEl.value, location: locEl.value, room: roomEl.value, cabinet: cabEl.value,
                    shelf: document.getElementById('shelf_location').value
                }));
            } catch (err) { /* gizli pencere vb.: hatırlamadan devam */ }
        });

        // Kullanıcı seçim yaptıkça kırmızı çerçeveyi otomatik kaldır
        [citySelect, locSelect, roomSelect, cabSelect].forEach(el => {
            if (el) {
                el.addEventListener('change', function() {
                    this.classList.remove('ring-2', 'ring-rose-500', '!border-rose-500');
                });
            }
        });
    }

    // Checkbox olayları (CSP uyumlu)
    const chkSkt = document.getElementById('no_skt');
    if (chkSkt) chkSkt.addEventListener('change', toggleSKT);

    const chkOpened = document.getElementById('is_opened');
    if (chkOpened) chkOpened.addEventListener('change', toggleOpenedDate);

    // Manuel barkod sorgula (CSP uyumlu)
    const btnManuel = document.getElementById('btnManuelBarkodSorgula');
    if (btnManuel) {
        btnManuel.addEventListener('click', function(e) {
            e.preventDefault();
            barkodSorgu(document.getElementById('manuelBarkod').value);
        });
    }

    // Modal kapatma butonu
    const btnKapat = document.getElementById('btnBarkodKapat');
    if (btnKapat) {
        btnKapat.addEventListener('click', function(e) {
            e.preventDefault();
            barkodModalKapat();
        });
    }
});

async function fetchData(action, param = '') { 
    try {
        const qs = (action === 'get_alt_kategoriler')
            ? `name=${encodeURIComponent(param)}`
            : `id=${encodeURIComponent(param)}`;
        
        const res = await fetch(`ajax.php?islem=${encodeURIComponent(action)}&${qs}`);
        if (!res.ok) throw new Error(`HTTP error! status: ${res.status}`);
        return await res.json();
    } catch (error) {
        console.error(`${action} hatası:`, error);
        return [];
    }
}

async function fetchMekanlar() { 
    const cityId = document.getElementById('city').value; 
    const loc    = document.getElementById('location');
    
    loc.innerHTML = '<option>Yükleniyor...</option>'; 
    loc.disabled  = true;
    loc.classList.remove('ring-2', 'ring-rose-500', '!border-rose-500');
    
    const room    = document.getElementById('room');
    const cabinet = document.getElementById('cabinet');
    
    room.innerHTML    = '<option value="">Önce Mekan Seçin</option>'; 
    room.disabled     = true;
    room.classList.add('bg-slate-100', 'dark:bg-slate-900');
    room.classList.remove('bg-white', 'dark:bg-slate-700', 'ring-2', 'ring-rose-500', '!border-rose-500');
    
    cabinet.innerHTML = '<option value="">Önce Oda Seçin</option>'; 
    cabinet.disabled  = true;
    cabinet.classList.add('bg-slate-100', 'dark:bg-slate-900');
    cabinet.classList.remove('bg-white', 'dark:bg-slate-700', 'ring-2', 'ring-rose-500', '!border-rose-500');
    
    document.getElementById('shelf_container').classList.add('hidden');

    if(!cityId) {
        loc.innerHTML = '<option value="">Önce Şehir Seçin</option>';
        return;
    }
    
    const data = await fetchData('get_mekanlar', cityId);
    loc.innerHTML = '<option value="">Seçiniz...</option>'; 
    
    if (data && data.length > 0) {
        data.forEach(i => { const opt = document.createElement('option'); opt.value = i.id; opt.textContent = i.name; loc.appendChild(opt); });
        loc.disabled = false;
        loc.classList.remove('bg-slate-100', 'dark:bg-slate-900', 'dark:text-slate-400');
        loc.classList.add('bg-white', 'dark:bg-slate-700', 'dark:text-white');

        if (targetLocId && data.some(d => String(d.id) === String(targetLocId))) {
            loc.value = targetLocId;
            targetLocId = '';
            await fetchOdalar();
        } else if (data.length === 1) {
            loc.value = data[0].id;
            await fetchOdalar();
        }
    } else {
        loc.innerHTML = '<option value="">Bu şehirde mekan yok</option>';
    }
}

async function fetchOdalar() {
    const locId = document.getElementById('location').value; 
    const room  = document.getElementById('room');
    
    room.innerHTML = '<option>Yükleniyor...</option>'; 
    room.disabled  = true;
    room.classList.remove('ring-2', 'ring-rose-500', '!border-rose-500');
    
    const cabinet = document.getElementById('cabinet');
    cabinet.innerHTML = '<option value="">Önce Oda Seçin</option>'; 
    cabinet.disabled  = true;
    cabinet.classList.add('bg-slate-100', 'dark:bg-slate-900');
    cabinet.classList.remove('bg-white', 'dark:bg-slate-700', 'ring-2', 'ring-rose-500', '!border-rose-500');
    
    document.getElementById('shelf_container').classList.add('hidden');
    
    if(!locId) {
        room.innerHTML = '<option value="">Önce Mekan Seçin</option>';
        return;
    }
    
    const data = await fetchData('get_odalar', locId);
    room.innerHTML = '<option value="">Seçiniz...</option>'; 
    
    if (data && data.length > 0) {
        data.forEach(i => { const opt = document.createElement('option'); opt.value = i.id; opt.textContent = i.name; room.appendChild(opt); });
        room.disabled = false;
        room.classList.remove('bg-slate-100', 'dark:bg-slate-900', 'dark:text-slate-400');
        room.classList.add('bg-white', 'dark:bg-slate-700', 'dark:text-white');

        if (targetRoomId && data.some(d => String(d.id) === String(targetRoomId))) {
            room.value = targetRoomId;
            targetRoomId = '';
            await fetchDolaplar();
        } else if (data.length === 1) {
            room.value = data[0].id;
            await fetchDolaplar();
        }
    } else {
        room.innerHTML = '<option value="">Bu mekanda oda yok</option>';
    }
}

async function fetchDolaplar() {
    const roomId = document.getElementById('room').value; 
    const cab    = document.getElementById('cabinet');
    
    cab.innerHTML = '<option>Yükleniyor...</option>'; 
    cab.disabled  = true;
    cab.classList.remove('ring-2', 'ring-rose-500', '!border-rose-500');
    document.getElementById('shelf_container').classList.add('hidden');
    
    if(!roomId) {
        cab.innerHTML = '<option value="">Önce Oda Seçin</option>';
        return;
    }
    
    const data = await fetchData('get_dolaplar', roomId);
    cab.innerHTML = '<option value="">Seçiniz...</option>'; 
    
    if (data && data.length > 0) {
        data.forEach(i => { const opt = document.createElement('option'); opt.value = i.id; opt.textContent = i.name; cab.appendChild(opt); });
        cab.disabled = false;
        cab.classList.remove('bg-slate-100', 'dark:bg-slate-900', 'dark:text-slate-400');
        cab.classList.add('bg-white', 'dark:bg-slate-700', 'dark:text-white');

        if (targetCabId && data.some(d => String(d.id) === String(targetCabId))) {
            cab.value = targetCabId;
            targetCabId = '';
            await checkCabinetType();
        } else if (data.length === 1) {
            cab.value = data[0].id;
            await checkCabinetType();
        }
    } else {
        cab.innerHTML = '<option value="">Bu odada dolap yok</option>';
    }
}

async function fetchSubCategories() {
    const cat = document.getElementById('category').value; 
    const sub = document.getElementById('sub_category');
    
    sub.innerHTML = '<option>Yükleniyor...</option>'; 
    sub.disabled  = true;
    
    if(!cat) {
        sub.innerHTML = '<option value="">Önce Kategori Seçin</option>';
        return;
    }
    
    const data = await fetchData('get_alt_kategoriler', cat);
    if(data && data.length > 0) { 
        sub.innerHTML = '<option value="">Seçiniz...</option>'; 
        data.forEach(i => { const opt = document.createElement('option'); opt.value = i; opt.textContent = i; sub.appendChild(opt); });
        sub.disabled = false; 
        sub.classList.remove('bg-slate-50', 'dark:bg-slate-900', 'dark:text-slate-400');
        sub.classList.add('bg-white', 'dark:bg-slate-700', 'dark:text-white');
    } else { 
        sub.innerHTML = '<option value="">Alt Kategori Yok</option>'; 
        sub.disabled = true; 
    }

    sub.addEventListener('change', onAltKategoriSecildi, { once: false });
    if (data && data.length === 1) { sub.value = data[0]; onAltKategoriSecildi(); }
}

// ── ALT KATEGORİ KRİTİK EŞİK BAĞLANTISI ─────────────────────────────────

async function onAltKategoriSecildi() {
    const cat = document.getElementById('category').value;
    const sub = document.getElementById('sub_category').value;
    const badge = document.getElementById('altKatKritikBadge');
    const hiddenType = document.getElementById('productTypeHidden');
    const hiddenId = document.getElementById('productTypeId');
    const hiddenMin = document.getElementById('minQuantityInput');
    const birimSel = document.getElementById('birimSelect');
    const urunAdi = document.getElementById('urunAdi');

    if (!sub) {
        if (badge) badge.classList.add('hidden');
        if (hiddenType) hiddenType.value = '';
        if (hiddenId) hiddenId.value = '';
        return;
    }

    if (hiddenType) hiddenType.value = sub;
    if (urunAdi && !urunAdi.value) {
        urunAdi.placeholder = "Örn: " + sub;
    }

    try {
        const res = await fetch(`ajax.php?islem=get_alt_kategori_bilgi&kategori=${encodeURIComponent(cat)}&alt_kategori=${encodeURIComponent(sub)}`);
        const data = await res.json();
        if (data) {
            if (hiddenId) hiddenId.value = data.id || '';
            if (hiddenMin) hiddenMin.value = parseFloat(data.min_threshold ?? 1);
            const esikMiktarEl = document.getElementById('altKatEsikMiktar');
            const esikBirimEl = document.getElementById('altKatEsikBirim');
            if (esikMiktarEl) esikMiktarEl.textContent = parseFloat(data.min_threshold ?? 1);
            if (esikBirimEl) esikBirimEl.textContent = data.default_unit || 'Adet';
            if (badge) badge.classList.remove('hidden');

            // Birim seçimini de otomatik eşitle
            if (data.default_unit && birimSel) {
                birimSel.value = data.default_unit;
            }
        }
    } catch (e) {
        console.error('Alt kategori eşik bilgisi alınamadı:', e);
    }
}

document.addEventListener('DOMContentLoaded', () => {
    // Barkod toggle
    const btnBarkodToggle = document.getElementById('btnBarkodToggle');
    if (btnBarkodToggle) {
        btnBarkodToggle.addEventListener('click', () => {
            const blok = document.getElementById('barkodBlok');
            const ikon = document.getElementById('barkodToggleIkon');
            blok.classList.toggle('hidden');
            ikon.style.transform = blok.classList.contains('hidden') ? '' : 'rotate(180deg)';
        });
    }
});



    async function checkCabinetType() {
    const cabId = document.getElementById('cabinet').value; 
    const con   = document.getElementById('shelf_container'); 
    const sel   = document.getElementById('shelf_location'); 
    const lbl   = document.getElementById('shelf_label');
    
    if(!cabId) { 
        con.classList.add('hidden'); 
        return; 
    }
    
    try {
        const data = await fetchData('get_dolap_detay', cabId);
        if (!data) return;
        
        con.classList.remove('hidden'); 
        sel.innerHTML = '';
        
        if(data.type && data.type.includes('Buzdolabı')) {
            con.classList.remove('hidden');
            lbl.innerText = 'Bölme'; 
            ['Soğutucu','Dondurucu'].forEach(o => { const opt = document.createElement('option'); opt.value = o; opt.textContent = o; sel.appendChild(opt); });
        } else {
            con.classList.add('hidden');
            sel.innerHTML = '<option value="">Genel</option>';
        }
    } catch(error) {
        console.error('checkCabinetType hatası:', error);
    }
}
// ===== BARKOD OKUYUCU =====
let html5QrCode = null;

function barkodModalAc() {
    try {
        const modal = document.getElementById('barkodModal');
        if (modal) modal.classList.remove('hidden');
        
        document.getElementById('barkodSonucMetni').innerHTML = 'Kameralar taranıyor... <br><span class="text-[10px]">(Tarayıcı izin penceresi çıkarsa onaylayın)</span>';

        if (typeof Html5Qrcode === 'undefined') {
            document.getElementById('barkodSonucMetni').textContent = 'Kamera kütüphanesi yüklenemedi. Lütfen sayfayı yenileyin.';
            return;
        }

        Html5Qrcode.getCameras().then(devices => {
            if (devices && devices.length) {
                let cameraId = devices[0].id;
                // Arka kamerayı bulmaya çalış
                for (let i = 0; i < devices.length; i++) {
                    if (devices[i].label.toLowerCase().includes('back') || devices[i].label.toLowerCase().includes('arka')) {
                        cameraId = devices[i].id;
                        break;
                    }
                }
                
                html5QrCode = new Html5Qrcode("barkodReader");
                html5QrCode.start(
                    cameraId,
                    { fps: 10, qrbox: { width: 250, height: 150 } },
                    (decodedText) => {
                        barkodModalKapat();
                        barkodSorgu(decodedText);
                    },
                    () => {}
                ).catch(err => {
                    document.getElementById('barkodSonucMetni').innerHTML = `<span class="text-red-500">Kamera Başlatılamadı: ${escHtml(err)}</span>`;
                });
            } else {
                document.getElementById('barkodSonucMetni').innerHTML = '<span class="text-red-500">Cihazda hiçbir kamera bulunamadı!</span>';
            }
        }).catch(err => {
            const errStr = (err && err.message) ? err.message : String(err);
            document.getElementById('barkodSonucMetni').innerHTML = `
                <span class="text-red-500 font-bold block mb-1">Erişim Reddedildi!</span>
                <span class="text-xs text-slate-500">Tarayıcı veya telefon ayarlarına girip kameraya İZİN VERMENİZ (Allow) gerekiyor.<br><br>Hata: ${escHtml(errStr)}</span>
            `;
            console.warn('Kamera izin hatası:', err);
        });

    } catch (e) {
        alert("Kamera modülü yüklenirken bir hata oluştu: " + e.message);
    }
}

function barkodModalKapat() {
    if (html5QrCode) {
        try {
            html5QrCode.stop().catch(() => {}).finally(() => { html5QrCode = null; });
        } catch(e) {}
    }
    document.getElementById('barkodModal').classList.add('hidden');
}

let sonSorgulananBarkod = '';

async function barkodSorgu(barkod) {
    if (!barkod || barkod.trim() === '') return;
    barkod = barkod.trim();

    const barcodeInput = document.getElementById('barcodeInput');
    if (barcodeInput && barcodeInput.value !== barkod) {
        barcodeInput.value = barkod;
    }

    const durum = document.getElementById('barkodDurumu');
    durum.className = 'text-xs mt-1 text-blue-500 dark:text-blue-400 font-medium';
    durum.textContent = '🔍 Sistemimizde aranıyor...';
    durum.classList.remove('hidden');

    try {
        // 1. Önce Kendi Veritabanımıza Bak
        const localRes = await fetch(`ajax.php?islem=barkod_getir&barkod=${encodeURIComponent(barkod)}`);
        const localData = await localRes.json();
        
        if (!localData.bulunamadi) {
            sonSorgulananBarkod = barkod;
            if (localData.name) document.getElementById('urunAdi').value = localData.name;
            if (localData.brand) document.getElementById('marka').value = localData.brand;
            
            // Birim seçimi
            if (localData.unit) {
                const birimSel = document.getElementById('birimSelect');
                if (birimSel) birimSel.value = localData.unit;
            }
            
            // Kategori seçimi (Eğer varsa)
            if (localData.category) {
                const catSel = document.getElementById('category');
                for (let i = 0; i < catSel.options.length; i++) {
                    if (catSel.options[i].value === localData.category) {
                        catSel.selectedIndex = i;
                        await fetchSubCategories();
                        break;
                    }
                }
                
                // Alt Kategori seçimi ve eşik bağlantısı
                if (localData.sub_category) {
                    const subSel = document.getElementById('sub_category');
                    for (let i = 0; i < subSel.options.length; i++) {
                        if (subSel.options[i].value === localData.sub_category) {
                            subSel.selectedIndex = i;
                            await onAltKategoriSecildi();
                            break;
                        }
                    }
                }
            }
            
            durum.className = 'text-xs mt-1 text-green-600 dark:text-green-400 font-bold';
            durum.textContent = `⚡ (Sistemden Getirildi): ${localData.name} ${localData.brand ? '— ' + localData.brand : ''}`;
            const mB = document.getElementById('manuelBarkod');
            if (mB) mB.value = '';
            return; // Bulunduğu için işlemi bitir
        }

        // 2. Kendi sistemimizde yoksa Open Food Facts'e sor
        durum.textContent = '🔍 Global API (Open Food Facts) aranıyor...';
        const res = await fetch(`https://world.openfoodfacts.org/api/v0/product/${encodeURIComponent(barkod)}.json`);
        const data = await res.json();

        if (data.status === 1 && data.product) {
            sonSorgulananBarkod = barkod;
            const p = data.product;
            const ad = p.product_name_tr || p.product_name || '';
            const marka = p.brands || '';

            if (ad) document.getElementById('urunAdi').value = ad;
            if (marka) document.getElementById('marka').value = marka.split(',')[0].trim();

            durum.className = 'text-xs mt-1 text-emerald-600 dark:text-emerald-400 font-bold';
            durum.textContent = `🌍 (İnternetten Bulundu): ${ad || 'İsim yok'} ${marka ? '— ' + marka : ''}`;
        } else {
            durum.className = 'text-xs mt-1 text-amber-600 dark:text-amber-400 font-bold';
            durum.textContent = '⚠️ Ürün veritabanında ve internette bulunamadı. Lütfen bilgileri manuel giriniz (kaydedildiğinde sistem öğrenecektir).';
        }
    } catch (e) {
        durum.className = 'text-xs mt-1 text-red-500 font-medium';
        durum.textContent = '❌ Bağlantı hatası oluştu. Barkod yine de kaydedildi.';
    }

    const mB2 = document.getElementById('manuelBarkod');
    if (mB2) mB2.value = '';
}

// Barkod Input Dinleyicileri (Elle Giriş, Barkod Okuyucu Tabanca, Enter)
const bInput = document.getElementById('barcodeInput');
if (bInput) {
    bInput.addEventListener('keydown', function(e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            const val = this.value.trim();
            if (val) barkodSorgu(val);
        }
    });

    bInput.addEventListener('change', function() {
        const val = this.value.trim();
        if (val && val !== sonSorgulananBarkod) {
            barkodSorgu(val);
        }
    });
}

// "Sorgula" Butonu
const btnBarkodSorgula = document.getElementById('btnBarkodSorgula');
if (btnBarkodSorgula) {
    btnBarkodSorgula.addEventListener('click', function(e) {
        e.preventDefault();
        const val = document.getElementById('barcodeInput').value.trim();
        if (val) {
            barkodSorgu(val);
        } else {
            document.getElementById('barcodeInput').focus();
        }
    });
}

// Modal dışına tıklayınca kapat
const bModal = document.getElementById('barkodModal');
if (bModal) {
    bModal.addEventListener('click', function(e) {
        if (e.target === this) barkodModalKapat();
    });
}

// Buton ile Modalı Açma (CSP Uyumluluğu İçin)
const btnBarkod = document.getElementById('btnBarkodAc');
if (btnBarkod) {
    btnBarkod.addEventListener('click', function(e) {
        e.preventDefault();
        barkodModalAc();
    });
}
