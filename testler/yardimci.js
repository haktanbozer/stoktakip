const net = require('net');
const mysql = require('mysql2/promise');
const { test: temel, expect } = require('@playwright/test');
const ayar = require('./ayarlar');

let havuz;
async function sorgu(sql, params = []) {
    havuz ??= mysql.createPool({ ...ayar.DB, connectionLimit: 2, decimalNumbers: true, dateStrings: true });
    const [satirlar] = await havuz.query(sql, params);
    return satirlar;
}
async function deger(sql, params) {
    const s = await sorgu(sql, params);
    return s.length ? Object.values(s[0])[0] : null;
}
async function kapat() { if (havuz) await havuz.end(); havuz = undefined; }

let sayac = 0;
// Doğrudan veritabanına ürün ekler; id döner
async function urunEkle(alanlar = {}) {
    const u = {
        id: `t_${Date.now()}_${++sayac}`, cabinet_id: 'cab_fridge', name: 'Test Ürün', category: 'İçecek', sub_category: 'Ayran',
        product_type: 'Ayran', quantity: 5, min_quantity: 1, unit: 'Adet', added_by_user_id: 'u_ali', ...alanlar,
    };
    if (u.product_type_id === undefined && u.sub_category) {
        u.product_type_id = await deger('SELECT id FROM product_types WHERE category = ? AND name = ?', [u.category, u.sub_category]);
    }
    u.category_id ??= await deger('SELECT id FROM categories WHERE name = ?', [u.category]);
    await sorgu('INSERT INTO products SET ?, purchase_date = CURDATE()', [u]);
    return u.id;
}
// Bildirimlerin sonraki sayfada tazelenmesini sağlar (veritabanını doğrudan değiştiren testler için)
const bildirimTazele = () => sorgu("UPDATE app_meta SET deger = '0' WHERE anahtar = 'bildirim_son'");

async function girisYap(sayfa, kisi) {
    await sorgu('DELETE FROM login_attempts');
    await sayfa.goto('login.php');
    await sayfa.fill('[name=username]', kisi.ad);
    await sayfa.fill('[name=password]', kisi.sifre);
    await sayfa.click('button[type=submit]');
    await expect(sayfa).not.toHaveURL(/login\.php/);
}

// Gelen e-postaları toplayan küçük SMTP sunucusu
async function smtpSunucusu(gecikmeMs = 0) {
    const postalar = [];
    const soketler = new Set();
    const sunucu = net.createServer(s => {
        soketler.add(s); s.on('close', () => soketler.delete(s)); s.on('error', () => {});
        let veri = false, tampon = '', govde = '';
        const yaz = t => s.write(t + '\r\n');
        setTimeout(() => yaz('220 test'), gecikmeMs);
        s.on('data', d => {
            tampon += d.toString('utf8');
            let i;
            while ((i = tampon.indexOf('\r\n')) >= 0) {
                const satir = tampon.slice(0, i); tampon = tampon.slice(i + 2);
                if (veri) {
                    if (satir === '.') { veri = false; postalar.push(govde); govde = ''; yaz('250 ok'); } else govde += satir + '\r\n';
                } else if (/^EHLO/i.test(satir)) { yaz('250-test'); yaz('250 AUTH PLAIN'); }
                else if (/^AUTH/i.test(satir)) yaz(satir.split(' ').length > 2 ? '235 ok' : '334 ');
                else if (/^DATA/i.test(satir)) { veri = true; yaz('354 go'); }
                else if (/^QUIT/i.test(satir)) { yaz('221 bye'); s.end(); }
                else if (/^(MAIL|RCPT|RSET|NOOP|HELO)/i.test(satir)) yaz('250 ok');
                else yaz('235 ok');
            }
        });
    });
    await new Promise((ok, hata) => sunucu.once('error', hata).listen(ayar.SMTP_PORT, '127.0.0.1', ok));
    return {
        postalar,
        // Gövdeyi (base64, quoted-printable veya düz) çözer
        metin: p => {
            const [baslik, ...kalan] = p.split('\r\n\r\n'); const g = kalan.join('\r\n\r\n');
            if (/transfer-encoding: base64/i.test(baslik)) return Buffer.from(g, 'base64').toString('utf8');
            if (/transfer-encoding: quoted-printable/i.test(baslik)) return Buffer.from(g.replace(/=\r\n/g, '').replace(/=([0-9A-F]{2})/g, (_, h) => String.fromCharCode(parseInt(h, 16))), 'latin1').toString('utf8');
            return g;
        },
        kapat: () => new Promise(ok => { soketler.forEach(s => s.destroy()); sunucu.close(ok); }),
    };
}

// Her testte: beklenmeyen JS hatası, CSP ihlali veya dış sunucu isteği varsa test kalır
const test = temel.extend({
    veritabani: [async ({}, use) => { await use(); await kapat(); }, { scope: 'worker', auto: true }],
    page: async ({ page }, use) => {
        const sorunlar = [];
        izle(page, sorunlar);
        await use(page);
        expect(sorunlar, 'Tarayıcı konsolunda sorun').toEqual([]);
    },
    admin: async ({ page }, use) => { await girisYap(page, ayar.ADMIN); await use(page); },
    ali: async ({ page }, use) => { await girisYap(page, ayar.ALI); await use(page); },
});
function izle(sayfa, sorunlar) {
    sayfa.on('pageerror', e => sorunlar.push('JS: ' + e.message));
    sayfa.on('console', m => { if (m.type() === 'error') sorunlar.push('Konsol: ' + m.text()); });
    sayfa.on('request', r => { if (/^https?:/.test(r.url()) && !r.url().startsWith(ayar.URL) && !r.url().startsWith('https://world.openfoodfacts.org/')) sorunlar.push('Dış istek: ' + r.url()); });
}

module.exports = { test, expect, sorgu, deger, kapat, urunEkle, bildirimTazele, girisYap, smtpSunucusu, izle, ...ayar };
