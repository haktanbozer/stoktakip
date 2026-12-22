// excel-import.js - CSV yükleme: hedef dolap seçimi

// ===== CASCADE LOKASYON YÜKLEME =====
async function globalMekanYukle() {
    const cityId = document.getElementById('g_city').value;
    const locSel = document.getElementById('g_loc');
    locSel.innerHTML = '<option value="">Yükleniyor...</option>'; locSel.disabled = true;
    document.getElementById('g_room').innerHTML = '<option value="">Önce mekan</option>'; document.getElementById('g_room').disabled = true;
    document.getElementById('g_cab').innerHTML  = '<option value="">Önce oda</option>'; document.getElementById('g_cab').disabled   = true;

    if (!cityId) { locSel.innerHTML = '<option value="">Önce şehir</option>'; return; }

    const data = await fetch(`ajax.php?islem=get_mekanlar&id=${cityId}`).then(r => r.json()).catch(() => []);
    locSel.innerHTML = '<option value="">Seçiniz</option>';
    data.forEach(d => locSel.innerHTML += `<option value="${escHtml(d.id)}">${escHtml(d.name)}</option>`);
    locSel.disabled = false;
}

async function globalOdaYukle() {
    const locId = document.getElementById('g_loc').value;
    const roomSel = document.getElementById('g_room');
    roomSel.innerHTML = '<option value="">Yükleniyor...</option>'; roomSel.disabled  = true;
    document.getElementById('g_cab').innerHTML = '<option value="">Önce oda</option>'; document.getElementById('g_cab').disabled  = true;

    if (!locId) { roomSel.innerHTML = '<option value="">Önce mekan</option>'; return; }

    const data = await fetch(`ajax.php?islem=get_odalar&id=${locId}`).then(r => r.json()).catch(() => []);
    roomSel.innerHTML = '<option value="">Seçiniz</option>';
    data.forEach(d => roomSel.innerHTML += `<option value="${escHtml(d.id)}">${escHtml(d.name)}</option>`);
    roomSel.disabled = false;
}

async function globalDolapYukle() {
    const roomId = document.getElementById('g_room').value;
    const cabSel = document.getElementById('g_cab');
    cabSel.innerHTML = '<option value="">Yükleniyor...</option>'; cabSel.disabled  = true;

    if (!roomId) { cabSel.innerHTML = '<option value="">Önce oda</option>'; return; }

    const data = await fetch(`ajax.php?islem=get_dolaplar&id=${roomId}`).then(r => r.json()).catch(() => []);
    cabSel.innerHTML = '<option value="">Seçiniz</option>';
    data.forEach(d => cabSel.innerHTML += `<option value="${escHtml(d.id)}">${escHtml(d.name)}</option>`);
    cabSel.disabled = false;
}

document.addEventListener('DOMContentLoaded', () => {
    document.getElementById('g_city').addEventListener('change', globalMekanYukle);
    document.getElementById('g_loc').addEventListener('change', globalOdaYukle);
    document.getElementById('g_room').addEventListener('change', globalDolapYukle);
    if (document.getElementById('g_city').value) globalMekanYukle();
});
