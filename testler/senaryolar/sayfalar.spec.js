const fs = require('fs');
const { test, expect, sorgu, urunEkle, girisYap, ADMIN, URL: adres } = require('../yardimci');

const SAYFALAR = ['index', 'envanter', 'urun-ekle', 'toplu-ekle', 'hizli-tuket', 'excel-import', 'odalar', 'tuketim-analizi', 'rapor', 'sef', 'profil'];
const YONETIM = ['admin', 'kategoriler', 'mekan-yonetimi', 'dolap-tipleri', 'bildirim-ayarlari', 'bildirim-gecmisi', 'islem-gecmisi'];

test('tüm sayfalar hatasız açılır', async ({ admin: p }) => {
    for (let i = 0; i < 3; i++) await urunEkle({ name: 'Sayfa ' + i, expiry_date: ['2020-01-01', '2035-01-01', null][i] });
    for (const s of [...SAYFALAR, ...YONETIM]) {
        const y = await p.goto(s + '.php', { waitUntil: 'load' });
        expect(y.status(), s).toBe(200);
        expect(await p.content(), s).not.toMatch(/<b>(Warning|Notice|Fatal error|Deprecated)<\/b>/);
    }
});

test('PDF raporları iner', async ({ admin: p }) => {
    for (const [s, dugme] of [['index.php', '#pdfCard'], ['rapor.php', '#btnPdf']]) {
        await p.goto(s);
        const [indirme] = await Promise.all([p.waitForEvent('download'), p.click(dugme)]);
        const pdf = fs.readFileSync(await indirme.path());
        expect(pdf.subarray(0, 4).toString()).toBe('%PDF');
    }
});

test('rapor: aynı ürünün farklı dolaplardaki kayıtları tek çeşit sayılır', async ({ admin: p }) => {
    await sorgu('DELETE FROM products');
    await urunEkle({ name: 'Çeşit A', barcode: '333', quantity: 2 });
    await urunEkle({ name: 'çeşit a', quantity: 1.5, unit: 'Litre', cabinet_id: 'cab_pantry' });
    await urunEkle({ name: 'Çeşit B', quantity: 1 });
    await urunEkle({ name: 'Biten', quantity: 0 });
    await p.goto('rapor.php');
    await expect(p.getByText('Toplam 2 çeşit ürün')).toBeVisible();
    const cins = p.locator('#kategoriListesi details').first();
    await expect(cins.getByText('3 Adet + 1.5 Litre')).toBeHidden();
    await p.click('#btnTumunuAc');
    await expect(cins.getByText('3 Adet + 1.5 Litre')).toBeVisible();
});

test('CSV dışa aktarma formül enjeksiyonunu engeller', async ({ admin: p }) => {
    await urunEkle({ name: '=1+1' });
    await p.goto('envanter.php');
    expect(await p.evaluate(() => fetch('excel-export.php').then(r => r.text()))).toContain("'=1+1");
});

test.describe('PWA', () => {
    test.use({ serviceWorkers: 'allow' });

    test('PWA: servis çalışanı kurulu klasörde kaydolur, bağlantı yokken çevrimdışı sayfası gelir', async ({ page: p, context }) => {
        await girisYap(p, ADMIN);
        await p.goto('index.php');
        const m = await p.evaluate(() => fetch('manifest.json').then(r => r.json()));
        expect(JSON.stringify(m)).not.toContain('/stok-takip/');
        await expect.poll(() => p.evaluate(() => navigator.serviceWorker.ready.then(r => r.active?.state))).toBe('activated');
        expect(await p.evaluate(() => navigator.serviceWorker.ready.then(r => r.scope))).toBe(adres);
        await p.reload();
        await context.setOffline(true);
        await p.goto('envanter.php');
        await expect(p).toHaveTitle(/Çevrimdışı/);
        await context.setOffline(false);
    });
});

test.describe('telefon', () => {
    test.use({ viewport: { width: 360, height: 740 }, isMobile: true, hasTouch: true });

    test('sayfalar ekrana sığar, alt menü çalışır', async ({ ali: p }) => {
        for (const s of SAYFALAR) {
            await p.goto(s + '.php');
            expect(await p.evaluate(() => document.documentElement.scrollWidth), s).toBeLessThanOrEqual(360);
        }
        await p.tap('[data-menu=mobil-menu]');
        await expect(p.locator('#mobil-menu').getByText('Tüketim Analizi')).toBeVisible();
        await expect(p.locator('#mobil-menu a[href="admin.php"]')).toHaveCount(0);
    });

    test('envanter kartları parça parça yüklenir', async ({ ali: p }) => {
        await Promise.all(Array.from({ length: 45 }, (_, i) => urunEkle({ name: `Kart ${i}` })));
        await p.goto('envanter.php?q=Kart');
        const kart = p.locator('#mobilListe > div');
        await expect(kart.nth(19)).toBeVisible();
        await p.evaluate(() => scrollTo(0, document.body.scrollHeight));
        await expect.poll(async () => { await p.evaluate(() => scrollTo(0, document.body.scrollHeight)); return kart.count(); }).toBe(45);
    });
});
