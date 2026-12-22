const { test, expect, sorgu, deger, girisYap, smtpSunucusu, ADMIN, ALI, ALI_HASH } = require('../yardimci');

test('hatalı girişler kilitlenir, başka IP\'nin kilidi etkilemez', async ({ page }) => {
    await sorgu('DELETE FROM login_attempts');
    for (const beklenen of ['deneme hakkı: 2', 'deneme hakkı: 1', '3 kez hatalı giriş']) {
        await page.goto('login.php');
        await page.fill('[name=username]', ALI.ad);
        await page.fill('[name=password]', 'yanlis');
        await page.click('button[type=submit]');
        await expect(page.getByText(beklenen)).toBeVisible();
    }
    await expect(page.locator('[name=password]')).toHaveCount(0);
    await sorgu("UPDATE login_attempts SET ip_address = '9.9.9.9'");
    await page.goto('login.php');
    await page.fill('[name=username]', ALI.ad);
    await page.fill('[name=password]', ALI.sifre);
    await page.click('button[type=submit]');
    await expect(page).toHaveURL(/index\.php/);
});

test('beni hatırla: oturum bitince giriş sürer, çıkışta biter', async ({ page, context }) => {
    await sorgu('DELETE FROM login_attempts');
    await page.goto('login.php');
    await page.fill('[name=username]', ALI.ad);
    await page.fill('[name=password]', ALI.sifre);
    await page.check('#remember_me');
    await page.click('button[type=submit]');
    await expect(page).toHaveURL(/index\.php/);
    await context.clearCookies({ name: 'STOK_SESSID' });
    await page.goto('login.php');
    await expect(page).toHaveURL(/index\.php/);
    await page.goto('cikis.php');
    await expect(page).toHaveURL(/login\.php/);
    expect(await deger("SELECT remember_token FROM users WHERE id = 'u_ali'")).toBeNull();
});

test('rolü düşürülen yönetici hemen yetkisini kaybeder', async ({ page }) => {
    await sorgu("INSERT INTO users (id, username, email, password, role) SELECT 'u_gecici', 'gecici', 'g@example.com', password, 'ADMIN' FROM users WHERE username = 'admin'");
    await girisYap(page, { ad: 'gecici', sifre: ADMIN.sifre });
    await page.goto('admin.php');
    await expect(page).toHaveURL(/admin\.php/);
    await sorgu("UPDATE users SET role = 'USER' WHERE id = 'u_gecici'");
    await page.goto('admin.php');
    await expect(page).toHaveURL(/hata=yetkisiz/);
    await sorgu("DELETE FROM users WHERE id = 'u_gecici'");
});

test.describe('şifremi unuttum', () => {
    let smtp;
    test.beforeEach(async () => { await sorgu('DELETE FROM password_resets'); smtp = await smtpSunucusu(1500); });
    test.afterEach(async () => { await smtp.kapat(); });

    async function iste(page, hesap) {
        await page.goto('login.php');
        await page.click('text=Şifremi unuttum');
        await page.fill('[name=hesap]', hesap);
        await page.click('button[type=submit]');
        await expect(page.getByText('Bu bilgilerle bir hesap varsa')).toBeVisible();
    }

    test('bağlantıyla şifre yenilenir, bağlantı bir kez çalışır, açık oturum düşer', async ({ page, browser }) => {
        const diger = await (await browser.newContext()).newPage();
        await girisYap(diger, ALI);
        await iste(page, ALI.eposta);
        await expect.poll(() => smtp.postalar.length).toBe(1);
        expect(smtp.postalar[0]).toContain(ALI.eposta);
        const link = smtp.metin(smtp.postalar[0]).match(/href='([^']*anahtar=[0-9a-f]{64})'/)[1];
        const anahtar = link.split('=').pop();
        expect(await deger('SELECT COUNT(*) FROM password_resets WHERE token_hash = ?', [anahtar])).toBe(0); // düz saklanmaz

        await page.goto(link);
        await page.fill('[name=yeni_sifre]', 'YeniSifre99');
        await page.fill('[name=yeni_sifre_tekrar]', 'farkli12345');
        await page.click('button[type=submit]');
        await expect(page.getByText('uyuşmuyor')).toBeVisible();
        await page.fill('[name=yeni_sifre]', 'YeniSifre99');
        await page.fill('[name=yeni_sifre_tekrar]', 'YeniSifre99');
        await page.click('button[type=submit]');
        await expect(page.getByText('Şifreniz yenilendi')).toBeVisible();

        await diger.goto('index.php');
        await expect(diger).toHaveURL(/login\.php\?msg=sifre_degisti/);
        await page.goto(link);
        await expect(page.getByText('geçersiz, süresi dolmuş')).toBeVisible();
        await girisYap(page, { ad: ALI.ad, sifre: 'YeniSifre99' });
        await sorgu("UPDATE users SET password = ? WHERE id = 'u_ali'", [ALI_HASH]);
        await diger.context().close();
    });

    test('olmayan hesap aynı yanıtı alır, e-posta gitmez; hesap başına saatte 3 istek', async ({ page }) => {
        await iste(page, 'olmayan@example.com');
        for (let i = 0; i < 4; i++) await iste(page, ALI.ad);
        await expect.poll(() => smtp.postalar.length, { timeout: 10_000 }).toBe(3);
        await page.waitForTimeout(2000);
        expect(smtp.postalar.length).toBe(3);
    });

    test('süresi dolan bağlantı çalışmaz', async ({ page }) => {
        await iste(page, ALI.ad);
        await expect.poll(() => smtp.postalar.length).toBe(1);
        const link = smtp.metin(smtp.postalar[0]).match(/href='([^']*anahtar=[0-9a-f]{64})'/)[1];
        await sorgu('UPDATE password_resets SET expires_at = NOW() - INTERVAL 1 MINUTE');
        await page.goto(link);
        await expect(page.locator('[name=yeni_sifre]')).toHaveCount(0);
    });
});
