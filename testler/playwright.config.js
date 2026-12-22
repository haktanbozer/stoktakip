const { defineConfig } = require('@playwright/test');
const ayar = require('./ayarlar');

module.exports = defineConfig({
    testDir: './senaryolar',
    globalSetup: require.resolve('./kurulum.js'),
    workers: 1,            // Senaryolar aynı veritabanını paylaşır
    timeout: 30_000,
    expect: { timeout: 7_000 },
    forbidOnly: !!process.env.CI,
    reporter: process.env.CI ? [['list'], ['github']] : 'list',
    use: {
        baseURL: ayar.URL,
        viewport: { width: 1280, height: 850 },
        locale: 'tr-TR',
        serviceWorkers: 'block', // İstekler testlerde taklit edilebilsin; PWA testi kendisi açar
        screenshot: 'only-on-failure',
        launchOptions: { args: ['--no-proxy-server'] },
    },
});
