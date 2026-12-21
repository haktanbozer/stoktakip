const { test, expect, sorgu, deger, urunEkle } = require('../yardimci');

test('kullanıcı silme: onay sorulur, ürünleri yöneticiye geçer', async ({ admin: p }) => {
    await sorgu("INSERT INTO users (id, username, email, password, role) VALUES ('u_sil', 'silinecek', 's@example.com', 'x', 'USER')");
    const id = await urunEkle({ name: 'Devredilecek', added_by_user_id: 'u_sil' });
    await p.goto('admin.php');
    const sil = p.locator('tr', { hasText: 'silinecek' }).getByRole('button');
    p.once('dialog', d => d.dismiss());
    await sil.click();
    expect(await deger("SELECT COUNT(*) FROM users WHERE id = 'u_sil'")).toBe(1);
    p.once('dialog', d => d.accept());
    await sil.click();
    await expect(p.getByText('Kullanıcı başarıyla silindi')).toBeVisible();
    expect(await deger('SELECT u.username FROM products p JOIN users u ON p.added_by_user_id = u.id WHERE p.id = ?', [id])).toBe('admin');
});

test('mekan yönetimi: ekle, adını değiştir, dolu dolap silinemez', async ({ admin: p }) => {
    await urunEkle({ name: 'Dolap Dolu', cabinet_id: 'cab_raf' });
    await p.goto('mekan-yonetimi.php');
    await p.click('[data-ad-duzenle][data-id=cab_raf]');
    await p.fill('.swal2-input', 'Çelik Raf');
    await p.click('.swal2-confirm');
    await expect(p.getByText("adı 'Çelik Raf' olarak değiştirildi")).toBeVisible();
    await p.locator('tr', { hasText: 'Çelik Raf' }).locator('[data-sil=Dolap] button').click();
    await p.getByRole('button', { name: 'Evet, Sil' }).click();
    await expect(p.getByText('Bu dolap silinemez!')).toBeVisible();
    await sorgu("UPDATE cabinets SET name = 'Raf' WHERE id = 'cab_raf'");
});

test('eşik değişince uyarı hemen güncellenir', async ({ admin: p }) => {
    const tip = await deger("SELECT id FROM product_types WHERE name = 'Kefir'");
    const id = await urunEkle({ name: 'Kefir X', sub_category: 'Kefir', product_type: 'Kefir', quantity: 2 });
    await p.goto('urun-duzenle.php?id=' + id);
    await p.click('#esikDegistir');
    const satir = p.locator('#tip-' + tip);
    await satir.locator('[name=guncel_esik]').fill('4');
    await satir.getByRole('button', { name: 'Kaydet' }).click();
    await expect(p.getByText('kritik eşiği güncellendi')).toBeVisible();
    await p.click('#notifDropdownBtn');
    await expect(p.locator('#notifDropdownMenu')).toContainText('2 Adet kaldı, eşik 4');
});

test('işlem geçmişi temizlenince arşivlenir', async ({ admin: p }) => {
    await p.goto('islem-gecmisi.php');
    await p.getByRole('button', { name: 'Kayıtları Temizle' }).click();
    await p.getByRole('button', { name: 'Evet, Temizle' }).click();
    await expect(p.getByText('arşivlendi')).toBeVisible();
    expect(await deger('SELECT COUNT(*) FROM audit_logs')).toBe(1);
});

test('kategori adı değişince ürün ve cins bağı korunur', async ({ admin: p }) => {
    const id = await urunEkle({ name: 'Bağlı Ürün' });
    const kat = await deger("SELECT id FROM categories WHERE name = 'İçecek'");
    const adla = async ad => { await p.goto('kategoriler.php?duzenle=' + kat); await p.locator('form:has([name=guncelle]) [name=name]').fill(ad); await p.locator('form:has([name=guncelle]) [type=submit]').click(); };
    await adla('Temizlik');
    await expect(p.getByText('Bu isimde bir kategori zaten mevcut')).toBeVisible();
    await adla('İçecek & Su');
    await expect(p.getByText('İşlem başarıyla kaydedildi')).toBeVisible();
    expect(await sorgu('SELECT p.category, p.category_id, pt.category AS tip FROM products p JOIN product_types pt ON p.product_type_id = pt.id WHERE p.id = ?', [id]))
        .toEqual([{ category: 'İçecek & Su', category_id: kat, tip: 'İçecek & Su' }]);
    await p.goto('urun-duzenle.php?id=' + id);
    await expect(p.locator('#category')).toHaveValue('İçecek & Su');
    await expect(p.locator('#sub_category')).toHaveValue('Ayran');
    await p.goto('kategoriler.php');
    await p.locator('.sil-kat-formu[data-isim="İçecek & Su"]').evaluate(f => f.submit());
    await expect(p.getByText('Bu kategori silinemez!')).toBeVisible();
    await adla('İçecek');
});

test('aynı alt kategori adı iki kategoride ayrı cins olarak kalır', async ({ ali: p }) => {
    await p.goto('index.php');
    const bilgi = k => p.evaluate(k => fetch('ajax.php?islem=get_alt_kategori_bilgi&alt_kategori=Süt&kategori=' + encodeURIComponent(k)).then(r => r.json()), k);
    const icecek = await bilgi('İçecek'), sut = await bilgi('Süt ve Süt Ürünleri'), yeni = await bilgi('Kahvaltılık');
    expect(new Set([icecek.id, sut.id, yeni.id]).size).toBe(3);
    expect((await bilgi('Tanımsız Kategori')).id).not.toBe('');
    expect(await deger('SELECT category FROM product_types WHERE id = ?', [icecek.id])).toBe('İçecek');
});
