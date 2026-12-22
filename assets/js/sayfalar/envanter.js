// envanter.js - Envanter tablosu, mobil kartlar, tüketim ve transfer
// Sunucudan gelen veriler sayfadaki SAYFA nesnesindedir.

const DATA_CITIES = SAYFA.sehirler;
const DATA_LOCS   = SAYFA.mekanlar;
const DATA_ROOMS  = SAYFA.odalar;
const DATA_CABS   = SAYFA.dolaplar;

$(document).ready(function() {
    // Ekran genişliğine uygun görünüm ilk ihtiyaç anında yüklenir (ikisi birden değil)
    const genisEkran = window.matchMedia('(min-width: 768px)');
    genisEkran.addEventListener('change', gorunumuYukle);
    gorunumuYukle();

    function gorunumuYukle() {
        if (genisEkran.matches) tabloyuBaslat(); else mobiliBaslat();
    }

    // Kategori değiştiğinde alt kategorileri dinamik getir
    $('#filter_cat').change(async function() {
        const cat = this.value;
        const subEl = $('#filter_sub_cat');
        subEl.html('<option value="">Yükleniyor...</option>');
        
        if (!cat) {
            subEl.html('<option value="">Tümü</option>');
            return;
        }

        try {
            const res = await fetch(`ajax.php?islem=get_alt_kategoriler&name=${encodeURIComponent(cat)}`);
            const data = await res.json();
            subEl.html('<option value="">Tümü</option>');
            if (data && data.length > 0) {
                data.forEach(item => {
                    subEl.append(`<option value="${escHtml(item)}">${escHtml(item)}</option>`);
                });
            }
        } catch(e) {
            console.error('Alt kategori yükleme hatası:', e);
            subEl.html('<option value="">Tümü</option>');
        }
    });

    $('#filter_location').change(function(){ updateFilters(this.value, 'room'); });
    $('#filter_room').change(function(){ updateFilters(this.value, 'cabinet'); });

    $(document).on('click', '.btn-tuket', function() { hizliTuket(this, $(this).data('id')); });
    $(document).on('click', '.btn-transfer', function() {
        const u = $(this).data('json'); 
        transferDialog(u.id, u.quantity, u.unit, u.name, u.city_id, u.location_id, u.room_id, u.cabinet_id);
    });

    $(document).on('submit', '.delete-form', function(e) {
        e.preventDefault();
        const form = this;
        Swal.fire({
            title: 'Silinsin mi?', text: "Ürün silinir, tüketim geçmişi saklanır. Bu işlem geri alınamaz!", icon: 'warning',
            showCancelButton: true, confirmButtonColor: '#ef4444', confirmButtonText: 'Evet, Sil', cancelButtonText: 'İptal',
            background: $('html').hasClass('dark') ? '#1e293b' : '#fff', color: $('html').hasClass('dark') ? '#fff' : '#000'
        }).then((res) => { if(res.isConfirmed) form.submit(); });
    });

    $('#btnTransferCancel').click(closeModal);
    $('#btnTransferSubmit').click(submitTransfer);
    $('#targetCabinet').change(function(){ loadTargetShelves(this.value); });
});

// Sayfadaki filtreleri koruyarak veri adresi üretir
function veriAdresi(ek) {
    const p = new URLSearchParams(window.location.search);
    Object.entries(ek).forEach(([k, v]) => p.set(k, v));
    return 'envanter.php?' + p.toString();
}

let tabloHazir = false;
function tabloyuBaslat() {
    if (tabloHazir) return;
    tabloHazir = true;
    $.fn.dataTable.ext.errMode = 'none';
    $('#urunTablosu')
        .on('error.dt', () => Swal.fire('Hata', 'Ürün listesi alınamadı. Lütfen sayfayı yenileyin.', 'error'))
        .DataTable({
            language: { url: SAYFA.tabloDili },
            serverSide: true,
            processing: true,
            searchDelay: 300,
            ajax: veriAdresi({ veri: 'tablo' }),
            pageLength: 25,
            autoWidth: false,
            // SKT sütununa göre: en yakın tarih en üstte, süresizler en sonda
            order: [[4, 'asc']],
            columnDefs: [
                { targets: '_all', className: 'px-4 py-3' },
                { targets: 2, className: 'px-4 py-3 text-xs' },
                { targets: 5, className: 'px-4 py-3 text-right', orderable: false }
            ],
            createdRow: tr => tr.classList.add('hover:bg-slate-50', 'dark:hover:bg-slate-700/50', 'transition-colors')
        });
}

let mobilHazir = false, mobilAtla = 0, mobilYukleniyor = false;
function mobiliBaslat() {
    if (mobilHazir) return;
    mobilHazir = true;
    const btn = document.getElementById('btnDahaFazla');
    btn.addEventListener('click', kartlariYukle);
    // Listenin sonuna yaklaşınca sonraki parça kendiliğinden gelir
    new IntersectionObserver(g => { if (g[0].isIntersecting) kartlariYukle(); }, { rootMargin: '400px' }).observe(btn);
    kartlariYukle();
}

async function kartlariYukle() {
    if (mobilYukleniyor) return;
    mobilYukleniyor = true;
    const btn = document.getElementById('btnDahaFazla');
    try {
        const res = await fetch(veriAdresi({ veri: 'kart', atla: mobilAtla }));
        const d = await res.json();
        document.getElementById('mobilListe').insertAdjacentHTML('beforeend', d.html);
        document.getElementById('mobilBos').classList.toggle('hidden', !(mobilAtla === 0 && !d.html));
        mobilAtla = d.atla;
        // Gizle/göster, gözlemciyi yeniden tetikler: ekran dolana kadar yükleme sürer
        btn.classList.add('hidden');
        if (d.devam) requestAnimationFrame(() => requestAnimationFrame(() => btn.classList.remove('hidden')));
    } catch (e) {
        console.error('Ürünler yüklenemedi:', e);
        btn.textContent = 'Yüklenemedi, tekrar dene';
        btn.classList.remove('hidden');
    } finally {
        mobilYukleniyor = false;
    }
}

function updateFilters(parentId, targetType) {
    let targetEl = targetType === 'room' ? $('#filter_room') : $('#filter_cabinet');
    let sourceData = targetType === 'room' ? DATA_ROOMS : DATA_CABS;
    let matchKey = targetType === 'room' ? 'location_id' : 'room_id';
    
    targetEl.html('<option value="">Tümü</option>');
    if(targetType === 'room') $('#filter_cabinet').html('<option value="">Tümü</option>');

    if(parentId) {
        let filtered = sourceData.filter(x => x[matchKey] == parentId);
        filtered.forEach(x => targetEl.append(`<option value="${escHtml(x.id)}">${escHtml(x.name)}</option>`));
    } else {
        sourceData.forEach(x => targetEl.append(`<option value="${escHtml(x.id)}">${escHtml(x.name)}</option>`));
    }
}

// Satırdaki ve karttaki miktarı günceller
function miktariYaz(id, data) {
    const miktar = parseFloat(data.yeni_miktar);
    $(`#qty_desk_${id}`).text(`${miktar} ${data.birim}`);
    $(`#qty_mob_${id}`).html(`${miktar} <span class="text-xs font-normal">${escHtml(data.birim)}</span>`);
    document.querySelectorAll('.btn-transfer').forEach(btn => {
        const u = $(btn).data('json');
        if (u.id === id) u.quantity = miktar;
    });
}

async function hizliTuket(btn, id) {
    const { value: adet } = await Swal.fire({
        title: 'Hızlı Tüketim', input: 'number', inputLabel: 'Miktar', inputValue: 1,
        showCancelButton: true, confirmButtonText: 'Düş',
        inputAttributes: { min: 0.01, step: 0.01 },
        background: $('html').hasClass('dark') ? '#1e293b' : '#fff', color: $('html').hasClass('dark') ? '#fff' : '#000'
    });

    if (adet) {
        try {
            const data = await ajaxGonder('hizli_tuket', { id, adet });
            if (data.success) {
                miktariYaz(id, data);
                tuketimBildirimi(data, geri => miktariYaz(id, geri));
            } else {
                Swal.fire('Hata', data.error, 'error');
            }
        } catch(e) { console.error(e); Swal.fire('Hata', 'Bağlantı hatası oluştu.', 'error'); }
    }
}

function transferDialog(pid, qty, unit, pname, city, loc, room, cab) {
    $('#modalProductId').val(pid);
    $('#modalProductName').text(pname);
    $('#transferAmount').val(qty).attr('max', qty);
    $('#maxQtyText').text(`${qty} ${unit}`);
    
    let cName = (DATA_CITIES.find(x=>x.id==city)||{}).name || '-';
    let lName = (DATA_LOCS.find(x=>x.id==loc)||{}).name || '-';
    let rName = (DATA_ROOMS.find(x=>x.id==room)||{}).name || '-';
    $('#currentLocationText').text(`${cName} › ${lName} › ${rName}`);

    fillSelect('targetCity', DATA_CITIES, city);
    updateModalSelects(city, loc, room);

    $('#targetCity').off('change').on('change', function(){ updateModalSelects(this.value, null, null); });
    $('#targetLocation').off('change').on('change', function(){ updateModalSelects($('#targetCity').val(), this.value, null); });
    $('#targetRoom').off('change').on('change', function(){ updateModalSelects($('#targetCity').val(), $('#targetLocation').val(), this.value); });

    $('#targetShelfContainer').addClass('hidden');
    $('#transferModal').removeClass('hidden');
}

function fillSelect(id, data, selectedVal=null) {
    let el = $(`#${id}`);
    el.html('<option value="">Seçiniz...</option>');
    data.forEach(x => {
        el.append(`<option value="${escHtml(x.id)}" ${x.id==selectedVal?'selected':''}>${escHtml(x.name)}</option>`);
    });
}

function updateModalSelects(cityId, locId, roomId) {
    if(!cityId) return;
    let locs = DATA_LOCS.filter(x => x.city_id == cityId);
    fillSelect('targetLocation', locs, locId);

    if(!locId) { $('#targetRoom, #targetCabinet').html(''); return; }
    let rooms = DATA_ROOMS.filter(x => x.location_id == locId);
    fillSelect('targetRoom', rooms, roomId);

    if(!roomId) { $('#targetCabinet').html(''); return; }
    let cabs = DATA_CABS.filter(x => x.room_id == roomId);
    fillSelect('targetCabinet', cabs, null);
}

function closeModal() { $('#transferModal').addClass('hidden'); }

async function submitTransfer() {
    let pid = $('#modalProductId').val();
    let amt = $('#transferAmount').val();
    let newCab = $('#targetCabinet').val();
    let shelf = $('#targetShelf').val();

    if(!newCab) { Swal.fire('Hata', 'Hedef dolap seçilmedi!', 'warning'); return; }

    try {
        const data = await ajaxGonder('hizli_transfer', { id: pid, amount: amt, new_cab_id: newCab, shelf_location: shelf || '' });
        if(data.success) {
            closeModal();
            await Swal.fire('Başarılı', 'Transfer tamamlandı.', 'success');
            window.location.reload();
        } else { Swal.fire('Hata', data.error, 'error'); }
    } catch(e) { console.error(e); Swal.fire('Hata', 'Bağlantı hatası oluştu.', 'error'); }
}

async function loadTargetShelves(cabId) {
    if(!cabId) { $('#targetShelfContainer').addClass('hidden'); return; }
    try {
        let res = await fetch(`ajax.php?islem=get_dolap_detay&id=${cabId}`);
        let data = await res.json();
        let sel = $('#targetShelf').html('');
        if(data.type && data.type.includes('Buzdolabı')) {
            $('#targetShelfContainer').removeClass('hidden');
            ['Soğutucu','Dondurucu'].forEach(x => sel.append(`<option>${x}</option>`));
        } else {
            $('#targetShelfContainer').addClass('hidden');
            sel.append('<option value="">Genel</option>');
        }
    } catch(e){}
}

// Cins Bazlı Stok Özeti Modal Kontrolleri
$('#btnCinsOzetiAc').on('click', async function() {
    $('#cinsOzetModal').removeClass('hidden');
    const icerik = document.getElementById('cinsOzetIcerik');
    try {
        const d = await fetch('envanter.php?veri=cins').then(r => r.json());
        icerik.className = '';
        icerik.innerHTML = d.html;
    } catch (e) {
        icerik.textContent = 'Stok özeti alınamadı. Lütfen tekrar deneyin.';
    }
});
$('#btnCinsModalKapat, .cins-modal-kapat').on('click', function() {
    $('#cinsOzetModal').addClass('hidden');
});

// Ürün ekleme sonrası bilgi
const eklemeSonucu = { birlestirildi: 'Aynı ürün bu dolapta zaten vardı, miktarı artırıldı.', eklendi: 'Ürün envantere eklendi.' }[new URLSearchParams(location.search).get('durum')];
if (eklemeSonucu) {
    Swal.fire({ toast: true, position: 'top', icon: 'success', title: eklemeSonucu, showConfirmButton: false, timer: 4000 });
    history.replaceState(null, '', location.pathname);
}
