// Uygulamayı geçici klasöre kopyalar, PHP sunucusunu açar ve kurulum sihirbazını çalıştırır.
const fs = require('fs'), os = require('os'), path = require('path');
const { spawn } = require('child_process');
const mysql = require('mysql2/promise');
const { chromium, expect } = require('@playwright/test');
const ayar = require('./ayarlar');

const KOK = path.resolve(__dirname, '..');
const HARIC = new Set(['.git', '.github', '.env', 'installed.lock', 'logs', 'sessions', 'testler', 'araclar', 'node_modules']);

module.exports = async () => {
    const klasor = fs.mkdtempSync(path.join(os.tmpdir(), 'stoktakip-test-'));
    for (const ad of fs.readdirSync(KOK)) {
        if (!HARIC.has(ad)) fs.cpSync(path.join(KOK, ad), path.join(klasor, ad), { recursive: true });
    }

    const { database, ...sunucu } = ayar.DB;
    const db = await mysql.createConnection({ ...sunucu, multipleStatements: true });
    await db.query(`DROP DATABASE IF EXISTS \`${database}\`; CREATE DATABASE \`${database}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci`);
    await db.end();

    const php = spawn('php', ['-d', 'display_errors=0', '-d', 'error_reporting=-1', '-S', `127.0.0.1:${ayar.WEB_PORT}`, '-t', klasor], {
        env: { ...process.env, PHP_CLI_SERVER_WORKERS: '4' }, stdio: 'ignore', detached: true,
    });
    const kapat = () => {
        try { process.kill(-php.pid); } catch { /* zaten kapanmış */ }
        const log = path.join(klasor, 'logs');
        const kotu = fs.existsSync(log) ? fs.readdirSync(log).filter(f => f.startsWith('app_'))
            .flatMap(f => fs.readFileSync(path.join(log, f), 'utf8').split('\n'))
            .filter(s => /\[(ERROR|CRITICAL|FATAL|WARNING)\]|deprecated/i.test(s) && !/\/PHPMailer\//.test(s)) : [];
        fs.rmSync(klasor, { recursive: true, force: true });
        if (kotu.length) throw new Error('Uygulama logunda hata var:\n' + kotu.slice(0, 20).join('\n'));
    };

    try {
        for (let i = 0; ; i++) {
            try { await fetch(ayar.URL); break; } catch (e) {
                if (i > 50) throw new Error('PHP sunucusu açılmadı: ' + e.message);
                await new Promise(r => setTimeout(r, 200));
            }
        }

        const tarayici = await chromium.launch({ args: ['--no-proxy-server'] });
        const s = await tarayici.newPage();
        await s.goto(ayar.URL);
        await expect(s).toHaveURL(/install\.php/);
        const alanlar = {
            app_url: ayar.URL, db_host: `${ayar.DB.host};port=${ayar.DB.port}`, db_name: database, db_user: ayar.DB.user, db_pass: ayar.DB.password,
            admin_user: ayar.ADMIN.ad, admin_email: ayar.ADMIN.eposta, admin_pass: ayar.ADMIN.sifre,
            cron_secret: ayar.CRON_SECRET,
            smtp_host: '127.0.0.1', smtp_port: String(ayar.SMTP_PORT), smtp_user: 'test', smtp_pass: 'test', mail_from_address: 'test@example.com',
        };
        for (const [ad, deger] of Object.entries(alanlar)) await s.fill(`[name=${ad}]`, deger);
        await s.selectOption('[name=smtp_secure]', 'none');
        await s.click('[name=kurulum_yap]');
        await expect(s.getByText('Kurulum Başarıyla Tamamlandı!')).toBeVisible({ timeout: 30_000 });
        await s.goto(ayar.URL + 'install.php');
        await expect(s.getByText('Sistem Zaten Kurulu!')).toBeVisible();
        await tarayici.close();

        // Standart kullanıcı ve ikinci şehir
        const { sorgu, kapat: dbKapat } = require('./yardimci');
        await sorgu("INSERT INTO users (id, username, email, password, role) VALUES ('u_ali', ?, ?, ?, 'USER')",
            [ayar.ALI.ad, ayar.ALI.eposta, ayar.ALI_HASH]);
        await sorgu("INSERT INTO user_city_assignments (user_id, city_id) VALUES ('u_ali', 'city_default')");
        await sorgu("INSERT INTO cities (id, name) VALUES ('c_ankara', 'Ankara')");
        await sorgu("INSERT INTO locations (id, city_id, name, type) VALUES ('l_ofis', 'c_ankara', 'Ofis', 'Ev')");
        await sorgu("INSERT INTO rooms (id, location_id, name) VALUES ('r_depo', 'l_ofis', 'Depo')");
        await sorgu("INSERT INTO cabinets (id, room_id, name, type) VALUES ('cab_raf', 'r_depo', 'Raf', 'Metal Dolap')");
        await dbKapat();
    } catch (e) {
        try { kapat(); } catch (l) { e.message += '\n' + l.message; }
        throw e;
    }
    return kapat;
};
