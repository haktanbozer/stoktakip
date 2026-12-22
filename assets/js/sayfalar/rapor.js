// rapor.js - Envanter raporu PDF çıktısı
// Sunucudan gelen veriler sayfadaki SAYFA nesnesindedir.

const stats = {
    total: SAYFA.toplam,
    risk: SAYFA.risk,
    age: SAYFA.yas,
    cats: SAYFA.kategoriler
};

function generatePDF(urunler) {
    const { jsPDF } = window.jspdf;
    const doc = new jsPDF();
    const today = new Date().toLocaleDateString('tr-TR');
    const locationName = SAYFA.konum;

    doc.setFontSize(18); 
    doc.setTextColor(41, 128, 185);
    doc.text(tr("StokTakip - Kapsamli Envanter Raporu"), 14, 20);
    
    doc.setFontSize(9); 
    doc.setTextColor(100);
    doc.text(tr("Tarih: ") + today, 14, 27);
    doc.text(tr("Lokasyon: ") + tr(locationName), 14, 32);
    doc.text(`Toplam Urun: ${SAYFA.toplamCesit} cesit (${stats.total} kayit)`, 14, 37);

    let yPos = 46;

    // --- 1. RİSK ANALİZİ GRAFİK ÇUBUĞU ---
    doc.setFontSize(12); 
    doc.setTextColor(0);
    doc.text(tr("1. Son Kullanma Tarihi Risk Analizi"), 14, yPos);
    yPos += 6;

    if (stats.total > 0) {
        const barW      = 180;
        const expiredW  = (stats.risk.expired  / stats.total) * barW;
        const criticalW = (stats.risk.critical / stats.total) * barW;
        const warningW  = (stats.risk.warning  / stats.total) * barW;
        const safeW     = (stats.risk.safe     / stats.total) * barW;

        let currentX = 14;
        const barH   = 5;

        if (expiredW  > 0) { doc.setFillColor(239, 68, 68);  doc.rect(currentX, yPos, expiredW,  barH, 'F'); currentX += expiredW; }
        if (criticalW > 0) { doc.setFillColor(249, 115, 22); doc.rect(currentX, yPos, criticalW, barH, 'F'); currentX += criticalW; }
        if (warningW  > 0) { doc.setFillColor(250, 204, 21); doc.rect(currentX, yPos, warningW,  barH, 'F'); currentX += warningW; }
        if (safeW     > 0) { doc.setFillColor(34, 197, 94);  doc.rect(currentX, yPos, safeW,     barH, 'F'); }
    }

    yPos += 9;
    doc.setFontSize(8.5); 
    doc.setTextColor(80);
    doc.text(tr(`Gecmis: ${stats.risk.expired} | Kritik (<=7 Gun): ${stats.risk.critical} | Yaklasan (<=30 Gun): ${stats.risk.warning} | Guvenli: ${stats.risk.safe}`), 14, yPos);
    
    // --- 2. KATEGORİ DAĞILIMI TABLOSU ---
    yPos += 10;
    doc.setFontSize(12); 
    doc.setTextColor(0);
    doc.text("2. Kategori ve Cins Ozeti", 14, yPos);

    const catRows = [];
    Object.entries(stats.cats).forEach(([ad, k]) => {
        catRows.push([tr(ad), k.cesit + ' cesit', `%${(k.cesit / SAYFA.toplamCesit * 100).toFixed(1)}`]);
        Object.entries(k.subs).forEach(([cins, c]) => {
            const kayit = c.kayit > c.cesit ? ` [${c.kayit} kayit]` : '';
            catRows.push(['    - ' + tr(cins), tr(`${c.cesit} cesit${kayit} (${c.miktar})`), '']);
        });
    });

    doc.autoTable({
        startY: yPos + 4,
        head: [['Kategori / Cins', 'Cesit / Miktar', 'Oran']],
        body: catRows,
        theme: 'striped',
        headStyles: { fillColor: [44, 62, 80], font: 'helvetica' },
        styles: { fontSize: 8, font: 'helvetica' },
        margin: { left: 14, right: 14 }
    });

    // --- 3. TÜM ÜRÜNLER LİSTESİ ---
    let finalY = doc.lastAutoTable.finalY + 12;
    doc.setFontSize(12);
    doc.setTextColor(0);
    doc.text(tr("3. Detayli Envanter Listesi"), 14, finalY);

    const productRows = urunler.map(p => {
        let sktStr   = "-";
        let durumStr = tr("Suresiz");

        if (p.expiry_date) {
            const skt   = new Date(p.expiry_date);
            const bugun = new Date();
            const fark  = Math.ceil((skt - bugun) / 86400000);
            
            const gun = String(skt.getDate()).padStart(2, '0');
            const ay  = String(skt.getMonth() + 1).padStart(2, '0');
            const yil = skt.getFullYear();
            sktStr    = `${gun}.${ay}.${yil}`;
            
            if (fark < 0) {
                durumStr = tr("GECMIS (") + Math.abs(fark) + tr(" gun)");
            } else {
                durumStr = fark + tr(" Gun");
            }
        }

        let paketDurumu = (p.is_opened && p.is_opened == 1) ? tr(" [Acik]") : "";
        let urunAdi = tr(p.name) + paketDurumu;

        return [
            urunAdi, 
            tr(p.brand || '-'), 
            tr(p.category), 
            (p.quantity ?? 0) + ' ' + tr(p.unit), 
            sktStr, 
            durumStr
        ];
    });

    doc.autoTable({
        startY: finalY + 4,
        head: [[tr('Urun'), tr('Marka'), tr('Kategori'), tr('Miktar'), tr('SKT'), tr('Durum')]],
        body: productRows,
        headStyles: { fillColor: [41, 128, 185], font: 'helvetica' },
        alternateRowStyles: { fillColor: [248, 250, 252] },
        styles: { fontSize: 7.5, font: 'helvetica' },
        margin: { left: 14, right: 14 }
    });

    doc.save(`StokTakip_Rapor_${new Date().toISOString().slice(0,10)}.pdf`);
}

document.getElementById('btnPdf').addEventListener('click', () => pdfRaporu(generatePDF));

document.getElementById('btnTumunuAc').addEventListener('click', function () {
    const satirlar = [...document.querySelectorAll('#kategoriListesi details')];
    const ac = satirlar.some(d => !d.open);
    satirlar.forEach(d => { d.open = ac; });
    this.textContent = ac ? 'Tümünü Kapat' : 'Tümünü Aç';
});
