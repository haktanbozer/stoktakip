const { test, expect, sorgu, deger, urunEkle, bildirimTazele, girisYap, smtpSunucusu, ALI, CRON_SECRET } = require('../yardimci');

test('tüket, geri al, transfer', async ({ ali: p }) => {
    const id = await urunEkle({ name: 'Tüketilecek', quantity: 2 });
    await p.goto('envanter.php?q=Tüketilecek');
    await p.locator('#urunTablosu .btn-tuket').click();
    await p.fill('.swal2-input', '2');
    await p.click('.swal2-confirm');
    await expect(p.locator('#qty_desk_' + id)).toHaveText('0 Adet');
    await p.getByRole('button', { name: 'Geri al' }).click();
    await expect(p.locator('#qty_desk_' + id)).toHaveText('2 Adet');
    expect(await deger('SELECT COUNT(*) FROM consumption_history WHERE product_id = ?', [id])).toBe(0);

    await p.locator('#urunTablosu .btn-transfer').click();
    await expect(p.locator('#currentLocationText')).toContainText('Mutfak');
    await p.selectOption('#targetCabinet', 'cab_pantry');
    await p.fill('#transferAmount', '1');
    await p.click('#btnTransferSubmit');
    await expect(p.locator('.swal2-title')).toHaveText('Başarılı');
    expect(await sorgu("SELECT cabinet_id, quantity FROM products WHERE name = 'Tüketilecek' ORDER BY cabinet_id")).toEqual([
        { cabinet_id: 'cab_fridge', quantity: 1 }, { cabinet_id: 'cab_pantry', quantity: 1 },
    ]);
});

test('hızlı tüket: barkodla, isimle, özel miktarla', async ({ ali: p }) => {
    await urunEkle({ name: 'Hızlı Kaşar', brand: 'Marka Q', quantity: 5, barcode: '777001' });
    await urunEkle({ name: 'Ankara Kaşar', cabinet_id: 'cab_raf' });
    await p.goto('hizli-tuket.php');
    await p.fill('#barcodeInput', '777001');
    await p.press('#barcodeInput', 'Enter');
    const kart = p.locator('.urun-karti');
    await kart.locator('.btn-hizli-tuket').click();
    await expect(kart.locator('.kalan-miktar')).toHaveText('4 Adet');
    await p.fill('#nameSearchInput', 'kaşar marka');
    await p.click('#btnIsimAra');
    await expect(kart).toHaveCount(1); // başka şehrin ürünü çıkmaz
    await kart.locator('.btn-ozel-tuket').click();
    await p.fill('.swal2-input', '4');
    await p.getByRole('button', { name: 'Tüket', exact: true }).click();
    await expect(kart.locator('.kalan-miktar')).toHaveText('0 Adet');
    await expect(kart.locator('.btn-hizli-tuket')).toBeDisabled();
    await p.getByRole('button', { name: 'Geri al' }).click();
    await expect(kart.locator('.kalan-miktar')).toHaveText('4 Adet');
    await p.fill('#nameSearchInput', '%');
    await p.click('#btnIsimAra');
    await expect(p.locator('#statusText')).toContainText('bulunamadı');
});

test('biten ürün: listelerden kalkar, uyarısı gelir, yeniden alınca kapanır', async ({ ali: p }) => {
    const ortak = { category: 'İçecek', sub_category: 'Şalgam', product_type: 'Şalgam' };
    const id = await urunEkle({ ...ortak, name: 'Biten Şalgam', quantity: 1, barcode: '777002', expiry_date: '2030-01-01' });
    await p.goto('envanter.php');
    await p.evaluate(i => ajaxGonder('hizli_tuket', { id: i }), id);
    await p.goto('envanter.php?q=Biten+Şalgam');
    await expect(p.locator('#urunTablosu tbody')).toContainText('mevcut değil');
    await p.goto('index.php');
    await p.click('#notifDropdownBtn');
    await expect(p.locator('#notifDropdownMenu > div', { hasText: 'Şalgam' })).toContainText('Stok Tükendi');
    await p.goto('envanter.php');
    await p.getByRole('link', { name: /Tükenenler/ }).click();
    await expect(p.locator('#urunTablosu tbody tr', { hasText: 'Biten Şalgam' })).toContainText('Stokta yok');

    // Barkod hatırlanır, farklı SKT ile yeniden alınır: aynı kayıt canlanır
    await p.goto('urun-ekle.php');
    await p.selectOption('#cabinet', 'cab_pantry');
    await p.fill('#barcodeInput', '777002');
    await p.press('#barcodeInput', 'Enter');
    await expect(p.locator('#productTypeId')).not.toHaveValue('');
    await p.fill('[name=quantity]', '3');
    await p.fill('#expiry_date', '2031-02-02');
    await p.getByRole('button', { name: 'Kaydet', exact: true }).click();
    await expect(p).toHaveURL(/envanter/);
    await p.waitForLoadState(); // bildirimler sayfa çizilirken tazelenir
    expect(await sorgu("SELECT id, quantity, cabinet_id, expiry_date FROM products WHERE name = 'Biten Şalgam'"))
        .toEqual([{ id, quantity: 3, cabinet_id: 'cab_pantry', expiry_date: '2031-02-02' }]);
    expect(await deger("SELECT COUNT(*) FROM notifications WHERE product_name = 'Şalgam'")).toBe(0);
});

test('transferin tamamı: kayıt taşınır, boş satır ve sahte uyarı kalmaz', async ({ ali: p }) => {
    const a = await urunEkle({ name: 'Taşınan', quantity: 2 });
    await p.goto('index.php');
    const tasi = (id, dolap) => p.evaluate(([i, d]) => ajaxGonder('hizli_transfer', { id: i, amount: 2, new_cab_id: d, shelf_location: '' }), [id, dolap]);
    expect((await tasi(a, 'cab_pantry')).success).toBe(true);
    expect(await sorgu("SELECT id, cabinet_id, quantity FROM products WHERE name = 'Taşınan'")).toEqual([{ id: a, cabinet_id: 'cab_pantry', quantity: 2 }]);
    const b = await urunEkle({ name: 'Taşınan', quantity: 5 });
    expect((await tasi(a, 'cab_fridge')).success).toBe(true);
    expect(await sorgu("SELECT id, quantity FROM products WHERE name = 'Taşınan'")).toEqual([{ id: b, quantity: 7 }]);
});

test('azalan stok: cins + şehir toplamı, her ekranda aynı', async ({ admin: p, browser }) => {
    await sorgu('DELETE FROM products');
    const tip = await deger("SELECT id FROM product_types WHERE name = 'Maden Suyu'");
    const ortak = { category: 'İçecek', sub_category: 'Maden Suyu', product_type: 'Maden Suyu', product_type_id: tip, quantity: 1 };
    const a = await urunEkle({ ...ortak, name: 'MS A' });
    await urunEkle({ ...ortak, name: 'MS B', cabinet_id: 'cab_pantry' });
    await urunEkle({ ...ortak, name: 'MS Ankara', cabinet_id: 'cab_raf' });
    await sorgu('UPDATE product_types SET min_threshold = 2 WHERE id = ?', [tip]);
    await bildirimTazele();

    await p.goto('index.php');
    await expect(p.getByText('Azalan / Biten').locator('..')).toContainText('1'); // yalnız Ankara
    await p.click('#notifDropdownBtn');
    await expect(p.locator('#notifDropdownMenu')).toContainText('Ankara · tüm dolapların toplamı');
    await expect(p.locator('#notifDropdownMenu')).toContainText('1 Adet kaldı, eşik 2');
    await p.goto('rapor.php');
    await expect(p.getByText('Azalan/Biten: 1')).toBeVisible();
    await p.goto('kategoriler.php');
    await expect(p.locator('#tip-' + tip)).toContainText('(Kritik: Ankara)');
    await p.goto('envanter.php');
    await p.click('#btnCinsOzetiAc');
    await expect(p.locator('#cinsOzetIcerik tr', { hasText: 'Maden Suyu' })).toContainText('AZALDI');

    // Evdeki toplam 1'e inince ali de görür; Ankara'yı görmez
    await sorgu('UPDATE products SET quantity = 0 WHERE id = ?', [a]);
    await bildirimTazele();
    const ali = await (await browser.newContext()).newPage();
    await girisYap(ali, ALI);
    await ali.click('#notifDropdownBtn');
    await expect(ali.locator('#notifDropdownMenu')).toContainText('Ev / Merkez');
    await expect(ali.locator('#notifDropdownMenu')).not.toContainText('Ankara');
    // Okundu işaretlenen uyarı geri gelmez
    await ali.getByRole('button', { name: 'tümünü temizle' }).click();
    await bildirimTazele();
    await ali.goto('index.php');
    await ali.click('#notifDropdownBtn');
    await expect(ali.getByText('yeni bildirim yok')).toBeVisible();
    await ali.context().close();

    // E-posta da aynı listeyi gönderir (CRON_SECRET kurulumda sabitlenir)
    const smtp = await smtpSunucusu();
    const cron = anahtar => p.request.get('cron-mail.php?tip=alisveris', { headers: { 'X-Cron-Token': anahtar } });
    expect((await cron('stok_cron_2026_key')).status()).toBe(403);
    expect((await cron(CRON_SECRET)).status()).toBe(200);
    expect(smtp.postalar.length).toBe(2); // admin ve ali
    const govde = smtp.postalar.map(smtp.metin);
    expect(govde.filter(g => g.includes('Maden Suyu') && g.includes('Ev / Merkez')).length).toBe(2);
    expect(govde.filter(g => g.includes('Ankara')).length).toBe(1);
    await smtp.kapat();
});

test('silinen ürünün tüketim geçmişi kalır', async ({ ali: p }) => {
    const id = await urunEkle({ name: 'Geçmişi Kalan' });
    await p.goto('envanter.php');
    await p.evaluate(i => ajaxGonder('hizli_tuket', { id: i, adet: 3 }), id);
    await sorgu('DELETE FROM products WHERE id = ?', [id]);
    await p.goto('tuketim-analizi.php');
    await expect(p.locator('tr', { hasText: 'Geçmişi Kalan' })).toContainText('3 Adet');
});
