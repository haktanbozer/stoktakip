const { test, expect, sorgu, deger, urunEkle } = require('../yardimci');

test('standart kullanıcı yönetim sayfalarına giremez', async ({ ali: p }) => {
    for (const s of ['admin', 'kategoriler', 'mekan-yonetimi', 'dolap-tipleri', 'bildirim-ayarlari', 'bildirim-gecmisi', 'islem-gecmisi', 'log-goruntule']) {
        await p.goto(s + '.php');
        await expect(p, s).toHaveURL(/hata=yetkisiz/);
    }
});

test('başka şehrin ürününe dokunulamaz', async ({ ali: p }) => {
    const ank = await urunEkle({ name: 'Ankara Ürünü', cabinet_id: 'cab_raf' });
    const ev = await urunEkle({ name: 'Ev Ürünü' });
    await p.goto('envanter.php');
    const dene = (islem, alan) => p.evaluate(([i, a]) => ajaxGonder(i, a), [islem, alan]);
    expect((await dene('hizli_tuket', { id: ank })).success).toBe(false);
    expect((await dene('hizli_transfer', { id: ev, amount: 1, new_cab_id: 'cab_raf' })).success).toBe(false);
    expect(await p.evaluate(() => fetch('ajax.php?islem=get_mekanlar&id=c_ankara').then(r => r.json()))).toEqual([]);
    expect((await p.evaluate(() => fetch('envanter.php?veri=tablo&length=100').then(r => r.text())))).not.toContain('Ankara Ürünü');
    expect((await p.evaluate(() => fetch('ajax.php?islem=rapor_urunler').then(r => r.text())))).not.toContain('Ankara');
    await p.goto('urun-duzenle.php?id=' + ank);
    await expect(p).toHaveURL(/hata=yetki/);
    // Formla silme girişimi
    await p.evaluate(id => fetch('envanter.php', { method: 'POST', body: new URLSearchParams({ sil_urun_id: id, csrf_token: document.querySelector('meta[name=csrf-token]').content }) }), ank);
    expect(await deger('SELECT quantity FROM products WHERE id = ?', [ank])).toBe(5);
});

test('geri al yalnız işlemi yapana ve 10 dakika açık', async ({ ali: p }) => {
    const id = await urunEkle({ name: 'Geri Al Yetki' });
    await p.goto('index.php');
    const geri = t => p.evaluate(i => ajaxGonder('tuketim_geri_al', { tuketim_id: i }), t);
    const { tuketim_id } = await p.evaluate(i => ajaxGonder('hizli_tuket', { id: i }), id);
    await sorgu("UPDATE consumption_history SET user_id = 'baskasi' WHERE id = ?", [tuketim_id]);
    expect((await geri(tuketim_id)).success).toBe(false);
    await sorgu("UPDATE consumption_history SET user_id = 'u_ali', consumed_at = consumed_at - INTERVAL 11 MINUTE WHERE id = ?", [tuketim_id]);
    expect((await geri(tuketim_id)).success).toBe(false);
    await sorgu('UPDATE consumption_history SET consumed_at = consumed_at + INTERVAL 11 MINUTE WHERE id = ?', [tuketim_id]);
    expect((await geri(tuketim_id)).success).toBe(true);
    expect((await geri(tuketim_id)).success).toBe(false); // ikinci kez olmaz
    expect(await deger('SELECT quantity FROM products WHERE id = ?', [id])).toBe(5);
});

test('CSRF anahtarı olmadan değişiklik yapılamaz', async ({ ali: p }) => {
    const id = await urunEkle({ name: 'CSRF' });
    await p.goto('index.php');
    const y = await p.evaluate(i => fetch('ajax.php?islem=hizli_tuket', { method: 'POST', body: new URLSearchParams({ id: i, csrf_token: 'x' }) }).then(r => r.json()), id);
    expect(y.success).toBe(false);
    expect((await p.evaluate(i => fetch('ajax.php?islem=hizli_tuket&id=' + i).then(r => r.json()), id)).success).toBe(false);
    expect(await deger('SELECT quantity FROM products WHERE id = ?', [id])).toBe(5);
});
