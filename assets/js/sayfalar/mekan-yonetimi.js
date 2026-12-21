// mekan-yonetimi.js - Silme onayı ve ad düzenleme

function confirmDelete(event, itemType, warningText = 'Bu işlem geri alınamaz!') {
    event.preventDefault();
    const form = event.target;
    
    Swal.fire({
        title: itemType + ' Silinecek!',
        text: warningText,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#ef4444',
        cancelButtonColor: '#64748b',
        confirmButtonText: 'Evet, Sil',
        cancelButtonText: 'İptal',
        background: document.documentElement.classList.contains('dark') ? '#1e293b' : '#fff',
        color: document.documentElement.classList.contains('dark') ? '#fff' : '#0f172a'
    }).then((result) => {
        if (result.isConfirmed) {
            form.submit();
        }
    });
}

document.querySelectorAll('[data-ad-duzenle]').forEach(btn => {
    btn.addEventListener('click', async () => {
        const koyu = document.documentElement.classList.contains('dark');
        const { value: ad } = await Swal.fire({
            title: btn.dataset.adDuzenle + ' adını düzenle',
            input: 'text', inputValue: btn.dataset.ad,
            inputAttributes: { maxlength: 100, autocomplete: 'off' },
            inputValidator: v => v.trim() ? undefined : 'Ad boş bırakılamaz.',
            showCancelButton: true, confirmButtonText: 'Kaydet', cancelButtonText: 'İptal',
            background: koyu ? '#1e293b' : '#fff', color: koyu ? '#fff' : '#0f172a'
        });
        if (!ad || ad.trim() === btn.dataset.ad) return;
        const form = document.getElementById('adFormu');
        form.elements.hedef_tablo.value = btn.dataset.tablo;
        form.elements.hedef_id.value = btn.dataset.id;
        form.elements.name.value = ad.trim();
        form.submit();
    });
});

document.querySelectorAll('form[data-sil]').forEach(form => {
    form.addEventListener('submit', e => confirmDelete(e, form.dataset.sil, form.dataset.uyari));
});
