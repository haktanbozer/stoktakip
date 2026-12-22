const { test, expect, sorgu, deger, urunEkle } = require('../yardimci');

async function urunFormu(p, ad) {
    await p.selectOption('#category', 'İçecek');
    await expect(p.locator('#sub_category option', { hasText: 'Ayran' })).toHaveCount(1);
    await p.selectOption('#sub_category', 'Ayran');
    await expect(p.locator('#altKatKritikBadge')).toBeVisible();
    await p.fill('#urunAdi', ad);
    await p.check('#no_skt');
}

test('ürün ekle: dolap hatırlanır, art arda eklenir', async ({ ali: p }) => {
    await p.goto('urun-ekle.php');
    await p.selectOption('#room', { label: 'Mutfak' });
    await p.selectOption('#cabinet', 'cab_fridge');
    await p.selectOption('#shelf_location', 'Dondurucu');
    await urunFormu(p, 'Seri 1');
    await p.click('[name=devam]');
    await expect(p.locator('#sonEklenen')).toContainText('Seri 1 (Buzdolabı)');
    await expect(p.locator('#konumOzetiMetin')).toHaveText('Ev / Merkez › Ana Ev › Mutfak › Buzdolabı');
    await urunFormu(p, 'Seri 2');
    await p.click('[data-marka-acik]');
    await p.getByRole('button', { name: 'Kaydet', exact: true }).click();
    await expect(p).toHaveURL(/envanter\.php/);
    const s = await sorgu("SELECT cabinet_id, shelf_location, quantity, unit, brand, product_type_id IS NOT NULL AS tip FROM products WHERE name LIKE 'Seri _' ORDER BY name");
    expect(s).toEqual([
        { cabinet_id: 'cab_fridge', shelf_location: 'Dondurucu', quantity: 1, unit: 'Adet', brand: '', tip: 1 },
        { cabinet_id: 'cab_fridge', shelf_location: 'Dondurucu', quantity: 1, unit: 'Adet', brand: 'Açık / Markasız', tip: 1 },
    ]);
});

test('barkod: daha önce girilen ürünün bilgileri dolar', async ({ ali: p }) => {
    await urunEkle({ name: 'Barkodlu Ayran', brand: 'Marka X', barcode: '8690001', unit: 'Litre' });
    await p.goto('urun-ekle.php');
    await p.fill('#barcodeInput', '8690001');
    await p.press('#barcodeInput', 'Enter');
    await expect(p.locator('#urunAdi')).toHaveValue('Barkodlu Ayran');
    await expect(p.locator('#marka')).toHaveValue('Marka X');
    await expect(p.locator('#sub_category')).toHaveValue('Ayran');
});

test('ürün düzenle: konum zinciri, kategori ve eşik gösterimi', async ({ admin: p }) => {
    const id = await urunEkle({ name: 'Düzenlenecek', shelf_location: "Raf's <1>" });
    await p.goto('urun-duzenle.php?id=' + id);
    await expect(p.locator('#shelf_location')).toHaveValue("Raf's <1>");
    await expect(p.locator('#urunEsikAlani')).toBeHidden();
    await p.selectOption('#city', 'c_ankara');
    await expect(p.locator('#cabinet')).toHaveValue('cab_raf');
    await p.selectOption('#category', 'Atıştırmalık');
    await expect(p.locator('#sub_category option', { hasText: 'Cips' })).toHaveCount(1);
    await p.selectOption('#sub_category', 'Cips');
    await p.uncheck('#no_skt');
    await p.fill('#expiry_date', '2030-05-05');
    await p.check('#is_opened');
    await expect(p.locator('#opened_at')).not.toHaveValue('');
    await expect(p.locator('#productTypeId')).toHaveValue(await deger("SELECT id FROM product_types WHERE name = 'Cips'"));
    await p.getByRole('button', { name: 'Güncelle' }).click();
    await expect(p).toHaveURL(/envanter\.php/);
    expect((await sorgu('SELECT cabinet_id, category, sub_category, expiry_date, is_opened FROM products WHERE id = ?', [id]))[0])
        .toEqual({ cabinet_id: 'cab_raf', category: 'Atıştırmalık', sub_category: 'Cips', expiry_date: '2030-05-05', is_opened: 1 });
});

test('toplu ekleme', async ({ ali: p }) => {
    await p.goto('toplu-ekle.php');
    await expect(p.locator('#g_cab')).not.toHaveValue('');
    await p.click('[data-satir-ekle="5"]');
    await expect(p.locator('#satirListesi tr')).toHaveCount(8);
    await p.fill('#urun_ad_1', 'Toplu A');
    await p.selectOption('#kat_1', 'Süt ve Süt Ürünleri');
    await p.selectOption('#alt_kat_1', 'Süt');
    await p.fill('#urun_ad_2', 'Toplu B');
    await p.click('#btnBoslariSil');
    await expect(p.locator('#satirListesi tr')).toHaveCount(2);
    await p.click('#btnKaydet');
    await expect(p.getByText('2 ürün başarıyla eklendi')).toBeVisible();
    // "Süt" iki kategoride var: seçilen kategorinin tipine bağlanmalı
    expect(await deger("SELECT pt.category FROM products p JOIN product_types pt ON p.product_type_id = pt.id WHERE p.name = 'Toplu A'")).toBe('Süt ve Süt Ürünleri');
});

test('CSV yükleme: hatalı satır diğerlerini engellemez', async ({ ali: p }) => {
    await p.goto('excel-import.php');
    await p.selectOption('#g_loc', 'loc_default');
    await p.selectOption('#g_room', 'room_kitchen');
    await p.selectOption('#g_cab', 'cab_pantry');
    const csv = '\ufeffBarkod;Ürün Tipi (Cins);Ürün Adı;Marka;Kategori;Alt Kategori;Miktar;Birim;Min Miktar;SKT\n'
        + '1;YeniCins;Csv1;M;İçecek;Süt;2,5;Paket;3;2030-12-31\n2;yenicins;Csv2;M;İçecek;Süt;1;Kutu;1;\n3;;;M;x;y;1;Adet;1;\n4;;Csv4;M;İçecek;Süt;1;Adet;1;bozuk-tarih\n';
    await p.setInputFiles('[name=csv_file]', { name: 'a.csv', mimeType: 'text/csv', buffer: Buffer.from(csv) });
    await p.getByRole('button', { name: /Yükle ve Kaydet/ }).click();
    await expect(p.getByText('2 ürün başarıyla aktarıldı')).toBeVisible();
    expect(await sorgu("SELECT name, quantity, unit, min_quantity FROM products WHERE name LIKE 'Csv_' ORDER BY name")).toEqual([
        { name: 'Csv1', quantity: 2.5, unit: 'Paket', min_quantity: 3 }, { name: 'Csv2', quantity: 1, unit: 'Adet', min_quantity: 3 },
    ]);
});

test('envanter: arama, sıralama, silme onayı ve XSS kaçışı', async ({ admin: p }) => {
    await urunEkle({ name: '<b id="xss">Kalın</b>', unit: '<img src=x>', quantity: 3 });
    const id = await urunEkle({ name: 'Silinecek Ürün' });
    await p.goto('envanter.php');
    const satirlar = p.locator('#urunTablosu tbody tr');
    await p.fill('.dataTables_filter input', 'Kalın');
    await expect(satirlar).toHaveCount(1);
    await expect(satirlar).toContainText('<b id="xss">Kalın</b>');
    await expect(satirlar).toContainText('3 <img src=x>');
    await p.fill('.dataTables_filter input', 'silinecek mutfak');
    await expect(satirlar).toHaveCount(1);
    await expect(satirlar).toContainText('Silinecek Ürün');
    await satirlar.getByText('SİL').click();
    await p.getByRole('button', { name: 'İptal' }).click();
    expect(await deger('SELECT COUNT(*) FROM products WHERE id = ?', [id])).toBe(1);
    await expect(p.locator('.swal2-container')).toHaveCount(0);
    await satirlar.getByText('SİL').click();
    await p.getByRole('button', { name: 'Evet, Sil' }).click();
    await expect(p).toHaveURL(/silindi=1/);
    expect(await deger('SELECT COUNT(*) FROM products WHERE id = ?', [id])).toBe(0);
});

test('aynı ürün eklenince yeni satır açılmaz, miktar artar', async ({ ali: p }) => {
    let ilk = true; // sonrakilerde dolap hatırlanır
    const ekle = async (ad, miktar, ek = async () => {}) => {
        await p.goto('urun-ekle.php');
        if (ilk) await p.selectOption('#cabinet', 'cab_pantry'); else await expect(p.locator('#konumOzeti')).toBeVisible();
        ilk = false;
        await urunFormu(p, ad);
        await p.fill('[name=quantity]', String(miktar));
        await ek();
        await p.click('[name=devam]');
        await expect(p.locator('#sonEklenen')).toContainText(ad);
    };
    await ekle('Birleşen', 2);
    await ekle('Birleşen', 3);
    await expect(p.locator('#sonEklenen')).toContainText('mevcut stok 5 Adet oldu');
    await ekle('Birleşen', 1, async () => { await p.uncheck('#no_skt'); await p.fill('#expiry_date', '2030-01-01'); }); // farklı SKT
    await ekle('Birleşen', 1, () => p.check('#is_opened')); // açık paket
    await ekle('Birleşen', 1, () => p.selectOption('#birimSelect', 'Kg')); // farklı birim
    expect((await sorgu("SELECT quantity FROM products WHERE name = 'Birleşen' ORDER BY quantity DESC")).map(s => s.quantity)).toEqual([5, 1, 1, 1]);
});

test('barkod hafızası: ürün silinse de bilgileri gelir; toplu ve CSV barkodlu ürünü birleştirir', async ({ ali: p }) => {
    const toplu = async () => {
        await p.goto('toplu-ekle.php');
        await expect(p.locator('#g_cab')).not.toHaveValue('');
        await p.fill('#barkod_input_1', '555001');
        await p.press('#barkod_input_1', 'Enter');
        await p.fill('#urun_ad_1', 'Barkodlu Toplu');
        await p.selectOption('#kat_1', 'İçecek');
        await p.selectOption('#alt_kat_1', 'Kefir');
        await p.click('#btnBoslariSil');
        await p.click('#btnKaydet');
        await expect(p.getByText('1 ürün başarıyla eklendi')).toBeVisible();
    };
    await p.route('https://world.openfoodfacts.org/**', r => r.fulfill({ json: { status: 0 } }));
    await toplu();
    await toplu();
    const [u] = await sorgu("SELECT id, quantity, cabinet_id FROM products WHERE barcode = '555001'");
    expect(u.quantity).toBe(2);

    await p.goto('excel-import.php');
    await p.selectOption('#g_loc', 'loc_default');
    await p.selectOption('#g_room', 'room_kitchen');
    await p.selectOption('#g_cab', u.cabinet_id);
    await p.setInputFiles('[name=csv_file]', { name: 'b.csv', mimeType: 'text/csv', buffer: Buffer.from('Barkod;Tip;Ad;Marka;Kategori;Alt;Miktar;Birim;Min;SKT\n555001;Kefir;Barkodlu Toplu;;İçecek;Kefir;4;Adet;1;\n') });
    await p.getByRole('button', { name: /Yükle ve Kaydet/ }).click();
    await expect(p.getByText('1 ürün başarıyla aktarıldı')).toBeVisible();
    expect(await deger("SELECT quantity FROM products WHERE barcode = '555001'")).toBe(6);

    await sorgu("DELETE FROM products WHERE barcode = '555001'");
    const bilgi = await p.evaluate(() => fetch('ajax.php?islem=barkod_getir&barkod=555001').then(r => r.json()));
    expect(bilgi).toMatchObject({ name: 'Barkodlu Toplu', category: 'İçecek', sub_category: 'Kefir' });
});
