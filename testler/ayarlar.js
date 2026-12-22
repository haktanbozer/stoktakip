// Test veritabanı ortam değişkenlerinden okunur (varsayılanlar CI içindir).
const DB = {
    host: process.env.TEST_DB_HOST || '127.0.0.1',
    port: Number(process.env.TEST_DB_PORT || 3306),
    user: process.env.TEST_DB_USER || 'root',
    password: process.env.TEST_DB_PASS || '',
    database: process.env.TEST_DB_NAME || 'stoktakip_test',
};
// Testler bu veritabanını SİLİP yeniden kurar; yanlışlıkla gerçek veritabanı verilmesin.
if (!/_test$/.test(DB.database)) {
    throw new Error(`TEST_DB_NAME "_test" ile bitmeli (verilen: ${DB.database}). Testler bu veritabanını siler.`);
}

module.exports = {
    DB,
    WEB_PORT: Number(process.env.TEST_WEB_PORT || 8199),
    SMTP_PORT: Number(process.env.TEST_SMTP_PORT || 2526),
    get URL() { return `http://127.0.0.1:${this.WEB_PORT}/`; },
    CRON_SECRET: 'test-cron-anahtari',
    ADMIN: { ad: 'admin', sifre: 'Admin1234', eposta: 'admin@example.com' },
    ALI: { ad: 'ali', sifre: 'Ali12345', eposta: 'ali@example.com' },
    ALI_HASH: '$2y$10$9fGYMJb8pS0rvOCtKqgXguMQ78xayBOjzCTeD9Vt727BF/sYAAJla', // Ali12345
};
