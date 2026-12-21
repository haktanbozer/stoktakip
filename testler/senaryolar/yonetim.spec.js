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
