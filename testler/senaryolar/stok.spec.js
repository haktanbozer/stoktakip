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

test('hızlı tüket (barkod): bitince düğme kapanır', async ({ ali: p }) => {
    await urunEkle({ name: 'Barkodla Tüket', quantity: 1, barcode: '777001' });
    await p.goto('hizli-tuket.php');
    await p.evaluate(() => stokSorgula('777001'));
    const btn = p.locator('.btn-hizli-tuket');
    await btn.click();
    await expect(p.locator('.kalan-miktar')).toHaveText('0 Adet');
    await expect(btn).toBeDisabled();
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
